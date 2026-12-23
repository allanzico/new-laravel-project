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
