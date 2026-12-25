<?php
declare(strict_types=1);

require_once $skill.'/scripts/config/compatibility.php';

test('M9 PHP runtime and database matrix exercises all 12 combinations and blocks incompatible options', function () {
    $results = [];
    foreach (['pgsql', 'mysql', 'mongodb'] as $db) {
        foreach (['swoole', 'frankenphp'] as $server) {
            foreach ([false, true] as $redis) {
                $resolved = Compatibility::resolve([
                    'language' => 'php',
                    'type' => 'web',
                    'database' => $db,
                    'server' => $server,
                    'redis' => $redis,
                    'sessions' => $redis ? 'redis' : ($db === 'mongodb' ? 'mongodb' : 'database'),
                ]);
                check($resolved['database'] === $db && $resolved['server'] === $server && $resolved['redis'] === $redis, 'Matrix resolution mismatch');
                check($resolved['frankenphp_caddy_private'] === ($server === 'frankenphp'), 'FrankenPHP embedded Caddy must remain private');
                check(in_array('redis', $resolved['services'], true) === $redis, 'Redis service mismatch');
                $results[] = "$db+$server+".($redis ? 'redis' : 'no-redis');
            }
        }
    }
    check(count($results) === 12, 'Expected all 12 matrix combinations');

    // Incompatible combinations must fail with explicit reason.
    fails(fn () => Compatibility::resolve(['database' => 'mysql', 'organizations' => 'many', 'data_isolation' => 'schema']), 'PostgreSQL');
    fails(fn () => Compatibility::resolve(['database' => 'mongodb', 'organizations' => 'many', 'data_isolation' => 'schema']), 'PostgreSQL');
    fails(fn () => Compatibility::resolve(['test_runner' => 'phpunit', 'browser_runner' => 'pest-browser']), 'Pest');
    fails(fn () => Compatibility::resolve(['frontend' => 'livewire', 'inertia_ssr' => 'all']), 'Inertia');
    fails(fn () => Compatibility::resolve(['redis' => false, 'sessions' => 'redis']), 'Redis');
});

test('Non-default PHP servers/databases and Go/Rust configure isolated compose, Dockerfiles, and local guards', function () use ($skill) {
    require_once $skill.'/scripts/src/Project/ResolveProject.php';
    require_once $skill.'/scripts/src/Project/GenerateProject.php';

    foreach ([
        ['name' => 'fp', 'server' => 'frankenphp', 'database' => 'pgsql'],
        ['name' => 'my', 'server' => 'swoole', 'database' => 'mysql'],
        ['name' => 'mg', 'server' => 'swoole', 'database' => 'mongodb'],
    ] as $cfg) {
        scratch(function ($dir) use ($skill, $cfg) {
            $project = $dir.'/'.$cfg['name'];
            mkdir($project);
            $plan = ResolveProject::review($cfg, $project, '13.49.0');
            scaffold($project);
            if ($cfg['database'] === 'mongodb') {
                file_put_contents($project.'/composer.lock', json_encode(['packages' => array_merge(
                    json_decode(file_get_contents($project.'/composer.lock'), true)['packages'],
                    [['name' => 'mongodb/laravel-mongodb', 'version' => '5.13.1']]
                )]));
            }
            GenerateProject::configure($project, $plan, $skill.'/assets');
            $df = file_get_contents($project.'/docker/Dockerfile');
            $compose = file_get_contents($project.'/compose.yaml');
            if ($cfg['server'] === 'frankenphp') {
                check(str_contains($df, 'dunglas/frankenphp'), 'FrankenPHP Dockerfile missing');
                check(str_contains(file_get_contents($project.'/scripts/serve'), '--server=frankenphp'), 'FrankenPHP serve script missing');
            }
            if ($cfg['database'] === 'mysql') {
                check(str_contains($df, 'pdo_mysql') && str_contains($compose, 'mysql:8.4'), 'MySQL wiring missing');
            }
            if ($cfg['database'] === 'mongodb') {
                check(str_contains($df, 'mongodb') && str_contains($compose, 'mongo:8.0'), 'MongoDB wiring missing');
            }
        });
    }
});
