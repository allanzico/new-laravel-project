<?php
declare(strict_types=1);

require __DIR__.'/src/Project/ResolveProject.php';
require __DIR__.'/src/Project/GenerateProject.php';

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
    $stack = array_intersect_key($plan['groups']['Stack'], array_flip(['name','host','language','type','server','database']));
    $review = ResolveProject::review($stack, $plan['target'], $plan['laravel'], false);
    ResolveProject::approve($review, $plan['approval']);
    // The installer can try an optional migration. No database is reachable until local startup.
    putenv('DB_HOST=127.0.0.1');
    putenv('DB_PORT=1');
    fwrite(STDERR,"Installing Laravel. PostgreSQL migrations run at local startup.\n");
    $web = $stack['type'] !== 'api';
    $api = $stack['type'] !== 'web';
    $new = ['laravel','new','app','--php','--database=pgsql','--no-node','--no-boost','--phpunit'];
    if ($web) $new[] = '--react';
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
    unset($manifest['require-dev']['phpunit/phpunit']);
    $manifest['require-dev']['pestphp/pest'] = '^4.0';
    $manifest['require-dev']['pestphp/pest-plugin-laravel'] = '^4.0';
    $manifest['require-dev']['larastan/larastan'] = '^3.0';
    $manifest['config']['allow-plugins']['pestphp/pest-plugin'] = true;
    unset($manifest['scripts']['setup'], $manifest['scripts']['dev']);
    file_put_contents('composer.json', json_encode($manifest, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
    run(['composer','update','--no-interaction','--no-progress']);
    run(['composer','check-platform-reqs']);
    run(['php','artisan','octane:install','--server=swoole','--no-interaction']);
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
        run(['npm','run','build']);
    }
    GenerateProject::seal(getcwd());
} catch (Throwable $e) {
    fwrite(STDERR,$e->getMessage()."\n");
    exit(1);
}
