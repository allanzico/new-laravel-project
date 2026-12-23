<?php
declare(strict_types=1);

require_once $skill.'/scripts/config/compatibility.php';

test('M9 feature changes couple Horizon+Redis, Reverb+live-inbox, and validate alternative engineering choices', function () {
    // Horizon automatically brings Redis along as one change when Redis wasn't disabled.
    $horizon = Compatibility::resolve(['queue' => 'horizon']);
    check($horizon['redis'] === true && in_array('horizon', $horizon['services'], true) && in_array('redis', $horizon['services'], true), 'Horizon must enable Redis together');

    // Explicit redis=false conflicts with Horizon.
    fails(fn () => Compatibility::resolve(['redis' => false, 'queue' => 'horizon']), 'Redis');

    // Live inbox enables Reverb; explicit reverb=off conflicts.
    $liveInbox = Compatibility::resolve(['notifications' => 'live-inbox']);
    check($liveInbox['reverb'] === 'reverb' && in_array('reverb', $liveInbox['services'], true), 'Live inbox must enable Reverb');
    fails(fn () => Compatibility::resolve(['reverb' => 'off', 'notifications' => 'live-inbox']), 'Reverb');

    // Alternative frontends, quality levels, local domains and reload modes.
    $alt = Compatibility::resolve([
        'type' => 'combined',
        'frontend' => 'vue',
        'inertia_ssr' => 'public',
        'test_runner' => 'pest',
        'browser_runner' => 'pest-browser',
        'phpstan_level' => '10',
        'local_domain' => '.test',
        'reload_mode' => 'frontend',
        'scheduler' => 'host',
        'queue' => 'none',
    ]);
    check($alt['frontend'] === 'vue' && $alt['phpstan_level'] === '10' && $alt['local_domain'] === '.test', 'Alternative choices mismatch');
    check(!in_array('worker', $alt['services'], true) && !in_array('scheduler', $alt['services'], true), 'Disabled worker/scheduler should omit containers');
    fails(fn () => Compatibility::resolve(['type' => 'api', 'reload_mode' => 'frontend']), 'API-only');
});
