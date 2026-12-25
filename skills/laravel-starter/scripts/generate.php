<?php
declare(strict_types=1);

require __DIR__.'/src/Project/ResolveProject.php';
require __DIR__.'/src/Project/GenerateProject.php';
require __DIR__.'/src/Project/Language.php';

function run(array $cmd, bool $quiet = false): void
{
    $diagnostics = $quiet ? tmpfile() : STDERR;
    $process = proc_open($cmd, [0=>['file','/dev/null','r'],1=>$diagnostics,2=>$diagnostics], $pipes);
    if (!is_resource($process) || proc_close($process) !== 0) {
        if ($quiet) {
            rewind($diagnostics);
            stream_copy_to_stream($diagnostics, STDERR);
        }
        throw new RuntimeException("Failed to run $cmd[0]. Project was not published.");
    }
}

try {
    $plan = json_decode(stream_get_contents(STDIN), true, flags:JSON_THROW_ON_ERROR);
    $stackInput = array_intersect_key(
        $plan['groups']['Stack'],
        array_flip(['name','host','language','type','server','database','reverb','notifications','redis','queue','sessions'])
    );
    $review = ResolveProject::review($stackInput, $plan['target'], $plan['laravel'], false);
    ResolveProject::approve($review, $plan['approval']);
    $stack = $review['groups']['Stack'];
    $language = (string) ($stack['language'] ?? 'php');
    $type = (string) ($stack['type'] ?? 'web');
    $web = $type !== 'api';
    $api = $type !== 'web';
    $reverb = ($stack['reverb'] ?? 'off') === 'reverb';
    $server = (string) ($stack['server'] ?? 'swoole');
    $database = (string) ($stack['database'] ?? 'pgsql');
    $redis = !empty($stack['redis']);
    $queue = (string) ($stack['queue'] ?? 'database');

    if ($language !== 'php') {
        fwrite(STDERR, "Installing Laravel ($language).\n");
        $new = ['laravel', ...Language::cliFlags($language, 'app', $stack)];
        run($new, true);
        if (!chdir('app')) {
            throw new RuntimeException('The installer did not produce an application.');
        }
        if ($language === 'go' && is_file('go.mod')) {
            $gomod = preg_replace('/^replace\s+go\.laravel\.com\s+=>\s+.*$\n?/m', '', (string) file_get_contents('go.mod'));
            if (is_string($gomod)) {
                file_put_contents('go.mod', $gomod);
            }
            if (is_file('app')) {
                unlink('app');
            }
            run(['go', 'mod', 'tidy']);
        }
        if ($language === 'rust' && is_dir('target')) {
            run(['rm', '-rf', 'target']);
        }
        if ($web && is_file('package.json')) {
            if (!is_dir('node_modules')) {
                run(['npm', 'install', '--ignore-scripts', '--no-audit', '--no-fund']);
            }
            run(['npm', 'run', 'build']);
        }
        GenerateProject::configure(getcwd(), $review, dirname(__DIR__).'/assets');
        GenerateProject::seal(getcwd());
        exit(0);
    }

    // The installer can try an optional migration. No database is reachable until local startup.
    putenv('DB_HOST=127.0.0.1');
    putenv('DB_PORT=1');
    fwrite(STDERR,"Installing Laravel. Database migrations run at local startup.\n");
    $new = ['laravel', ...Language::cliFlags('php', 'app', $stack)];
    run($new, true);
    if (!chdir('app')) throw new RuntimeException('The installer did not produce an application.');
    $manifest = json_decode(file_get_contents('composer.json'),true,flags:JSON_THROW_ON_ERROR);
    $manifest['require']['laravel/framework'] = $review['laravel'];
    $manifest['require']['laravel/octane'] = '^2.0';
    $manifest['require']['league/flysystem-aws-s3-v3'] = '^3.0';
    if ($api) {
        $manifest['require']['laravel/sanctum'] = '^4.0';
        $manifest['require']['dedoc/scramble'] = '^0.13';
    }
    if ($reverb) {
        $manifest['require']['laravel/reverb'] = '^1.0';
    }
    if ($database === 'mongodb') {
        $manifest['require']['mongodb/laravel-mongodb'] = '^5.0';
    }
    if ($redis || $queue === 'horizon') {
        $manifest['require']['predis/predis'] = '^2.0';
    }
    if ($queue === 'horizon') {
        $manifest['require']['laravel/horizon'] = '^5.0';
    }
    unset($manifest['require-dev']['phpunit/phpunit']);
    $manifest['require-dev']['pestphp/pest'] = '^4.0';
    $manifest['require-dev']['pestphp/pest-plugin-laravel'] = '^4.0';
    $manifest['require-dev']['larastan/larastan'] = '^3.0';
    $manifest['config']['allow-plugins']['pestphp/pest-plugin'] = true;
    unset($manifest['scripts']['setup'], $manifest['scripts']['dev']);
    file_put_contents('composer.json', json_encode($manifest, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
    $ignoreMongo = $database === 'mongodb' ? ['--ignore-platform-req=ext-mongodb'] : [];
    run(['composer','update','--no-interaction','--no-progress', ...$ignoreMongo]);
    if ($database !== 'mongodb') {
        run(['composer','check-platform-reqs']);
    }
    run(['php','artisan','octane:install','--server='.$server,'--no-interaction']);
    if ($reverb) {
        run(['php','artisan','install:broadcasting','--reverb','--without-node','--no-interaction']);
    }
    GenerateProject::prepareSkeleton(getcwd(), $web, $api);
    GenerateProject::configure(getcwd(), $review, dirname(__DIR__).'/assets');
    $paths = ['app','routes','database','tests','bootstrap/app.php'];
    // Re-check the actual output, independent of the installer's Pint cache.
    run(['vendor/bin/pint','--quiet','--no-cache',...$paths]);
    run(['vendor/bin/pint','--quiet','--no-cache',...$paths]);
    run(['vendor/bin/pint','--test','--no-cache',...$paths]);
    if ($web) {
        run(['php','artisan','wayfinder:generate','--with-form']);
        run(['npm','install','--ignore-scripts','--no-audit','--no-fund','--save-dev','--save-exact','@playwright/test@1.58.2']);
        if ($reverb) {
            run(['npm','install','--ignore-scripts','--no-audit','--no-fund','--save-dev','laravel-echo','pusher-js','@laravel/echo-react']);
        }
        run(['npm','run','build']);
    }
    GenerateProject::seal(getcwd());
} catch (Throwable $e) {
    fwrite(STDERR,$e->getMessage()."\n");
    exit(1);
}
