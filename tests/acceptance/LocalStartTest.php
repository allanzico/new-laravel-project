<?php
declare(strict_types=1);

require_once $skill.'/scripts/src/Project/ResolveProject.php';

function scratch(callable $run): void
{
    $dir = sys_get_temp_dir().'/starter-'.bin2hex(random_bytes(6));
    mkdir($dir, 0700);
    try { $run($dir); }
    finally {
        $items = new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($items, RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
            else unlink($item->getPathname());
        }
        rmdir($dir);
    }
}

test('Installed package can validate plain requests from an unrelated directory', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $launch = $skill.'/scripts/launch';
        check(is_executable($launch), 'Missing installed launcher');
        check(is_file($skill.'/references/setup.md'), 'Missing setup notes');
        $command = 'cd '.escapeshellarg($dir).' && '.escapeshellarg($launch).' validate . ';
        exec($command.escapeshellarg('{"name":"inventory","database":"sqlite"}').' 2>&1', $out, $status);
        check($status !== 0 && str_contains(implode(' ',$out),'database'),'Unvalidated alternative');
        exec($command.escapeshellarg('{"name":"inventory"}').' 2>&1', $lines, $code);
        check($code === 0, implode(' ', $lines));
        check(scandir($dir) === ['.', '..'], 'Validation mutated workspace');
    });
});

function scaffold(string $dir, string $release = '13.49.0'): void
{
    file_put_contents($dir.'/composer.lock', json_encode(['packages'=>[
        ['name'=>'laravel/framework','version'=>'v'.$release],
        ['name'=>'laravel/octane','version'=>'v2.17.1'],
        ['name'=>'league/flysystem-aws-s3-v3','version'=>'3.0.0'],
        ['name'=>'laravel/fortify','version'=>'1.45.0'],['name'=>'inertiajs/inertia-laravel','version'=>'3.0.0'],
        ['name'=>'laravel/sanctum','version'=>'4.5.0'],['name'=>'dedoc/scramble','version'=>'0.13.55'],
        ['name'=>'pestphp/pest','version'=>'4.0.0'],['name'=>'larastan/larastan','version'=>'3.0.0'],
    ]]));
    file_put_contents($dir.'/.gitignore', "/.env\n");
}

test('Reject incompatible package locks before configuring a project', function () use ($skill) {
    check(is_file($skill.'/scripts/src/Project/GenerateProject.php'),'Generator missing');
    require_once $skill.'/scripts/src/Project/GenerateProject.php';
    scratch(function ($dir) use ($skill) {
        $plan = ResolveProject::review(['name'=>'inventory'], $dir, '13.49.0');
        scaffold($dir,'13.48.0');
        fails(fn()=>GenerateProject::configure($dir, $plan, $skill.'/assets'), 'lock');
        check(!file_exists($dir.'/.env'),'Secrets written too soon');
    });
});

test('Two generated projects have independent secrets, service names and cookies, plus verifiable records', function () use ($skill) {
    $values = [];
    foreach (['inventory', 'reports'] as $name) {
        scratch(function ($dir) use ($skill,$name,&$values) {
            $plan = ResolveProject::review(['name'=>$name], $dir, '13.49.0');
            scaffold($dir);
            GenerateProject::configure($dir, $plan, $skill.'/assets');
            $env = parse_ini_file($dir.'/.env',false, INI_SCANNER_RAW);
            foreach (['APP_KEY','DB_PASSWORD','AWS_SECRET_ACCESS_KEY','SESSION_COOKIE','COMPOSE_PROJECT_NAME','DB_DATABASE'] as $key) {
                check(!empty($env[$key]) && ($values[$key] ?? null) !== $env[$key], "Shared $key");
                $values[$key] = $env[$key];
            }
            $raw = file_get_contents($dir.'/boilerplate.json');
            $record = json_decode($raw,true, flags:JSON_THROW_ON_ERROR);
            check($record['framework']['release']==='13.49.0' && $record['packages']['laravel/octane']==='v2.17.1','Missing release');
            check($record['groups'] === $plan['groups'] && !str_contains($raw, $dir),'Review mismatch');
            foreach (['APP_KEY','DB_PASSWORD','AWS_SECRET_ACCESS_KEY'] as $key) {
                foreach ([$raw,file_get_contents($dir.'/.env.example')] as $public) {
                    check(!str_contains($public, $env[$key]), "Exposed $key");
                }
            }
            foreach (['compose.yaml','Makefile','docker/Caddyfile','docker/Dockerfile','scripts/dev'] as $file) {
                check(($record['managed'][$file]??'') === hash_file('sha256', $dir.'/'.$file), "Wrong identity for $file");
            }
            fails(fn()=>ResolveProject::review(['name'=>$name], $dir,'13.49.0'), 'empty');
            check(file_get_contents($dir.'/boilerplate.json')===$raw,'Second attempt changed project');
        });
    }
});

test('Doctor reports a conflicting HTTPS port before starting local services', function () use ($skill) {
    $doctor = $skill.'/scripts/doctor';
    check(is_file($doctor),'Doctor missing');
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = explode(':',stream_socket_get_name($socket, false))[1];
    exec('sh '.escapeshellarg($doctor).' port '.$port.' 2>&1', $out, $status);
    fclose($socket);
    check($status !== 0 && str_contains(implode(' ', $out), (string)$port), 'Port conflict missed');
});

test('Migration is limited to this project’s local PostgreSQL connection', function () use ($skill) {
    $path = $skill.'/assets/templates/common/scripts/check-local.php';
    check(is_file($path), 'No pre-migration check');
    $guard = require $path;
    $id = 'ls123456789abc';
    $connection = ['driver'=>'pgsql','host'=>'postgres','database'=>$id,'port'=>'5432','username'=>$id];
    $guard('local','pgsql',$connection,$id);
    foreach (['url'=>'postgres://other.test','write'=>['host'=>'remote.test'],'port'=>5000,
              'database'=>'other','host'=>'remote.test','username'=>'root','driver'=>'mysql'] as $field=>$bad) {
        fails(fn()=>$guard('local','pgsql',[$field=>$bad]+$connection,$id),'PostgreSQL');
    }
    fails(fn()=>$guard('production','pgsql',$connection,$id),'PostgreSQL');
    fails(fn()=>$guard('local','sqlite',$connection,$id),'PostgreSQL');
    $script = file_get_contents(dirname($path).'/serve');
    check(!str_contains($script, '--force'), 'Forced migrations');
});
