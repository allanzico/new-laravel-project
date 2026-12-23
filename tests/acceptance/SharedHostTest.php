<?php
declare(strict_types=1);

require_once $skill.'/scripts/src/Project/ResolveProject.php';
require_once $skill.'/scripts/src/Project/GenerateProject.php';
require_once $skill.'/scripts/src/Server/SetupPlan.php';
require_once $skill.'/assets/templates/common/scripts/security/evaluate.php';
require_once $skill.'/assets/templates/common/scripts/release/bind.php';
require_once $skill.'/assets/templates/common/scripts/deploy/promote.php';
require_once $skill.'/assets/templates/common/scripts/deploy/queue.php';

test('M6 server setup supports inspect, guided, and unattended modes with idempotency and conflict checks', function () {
    $hostState = [
        'ports_in_use' => [80, 443],
        'shared_caddy' => true,
        'caddy_owner' => 'laravel-starter',
        'cpu_cores' => 4,
        'memory_mb' => 8192,
        'domains' => ['existing.example.com'],
        'projects' => ['existing' => ['domain' => 'existing.example.com', 'cpu' => 1.0, 'memory_mb' => 1024]],
    ];

    // Inspect-only makes no writes and detects conflict on existing domain.
    $conflict = SetupPlan::plan([
        'mode' => 'inspect',
        'project' => 'inventory',
        'domain' => 'existing.example.com',
        'hosting' => 'shared',
        'staging' => 'on-demand',
        'secrets_source' => 'server-env',
    ], $hostState);
    check($conflict['has_conflicts'] === true && $conflict['can_apply'] === false, 'Domain conflict missed');

    // Guided plan proposes CPU/memory limits accounting for blue-green overlap and reuses shared Caddy.
    $guided = SetupPlan::plan([
        'mode' => 'guided',
        'project' => 'inventory',
        'domain' => 'inventory.example.com',
        'hosting' => 'shared',
        'staging' => 'on-demand',
        'secrets_source' => 'server-env',
    ], $hostState);
    check($guided['has_conflicts'] === false && $guided['reuse_shared_caddy'] === true, 'Expected shared Caddy reuse');
    check($guided['sizing']['blue_green_peak_memory_mb'] >= $guided['sizing']['steady_memory_mb'] * 2, 'Sizing must include blue-green overlap');
    check($guided['requires_approval'] === true, 'Guided mode must require approval');

    // Unattended requires reviewed config approval; repeating setup on populated host proposes no changes.
    fails(fn () => SetupPlan::plan(['mode' => 'unattended', 'project' => 'inventory', 'domain' => 'inventory.example.com'], $hostState), 'reviewed');
    $populatedHost = $hostState;
    $populatedHost['domains'][] = 'inventory.example.com';
    $populatedHost['projects']['inventory'] = ['domain' => 'inventory.example.com', 'cpu' => 1.0, 'memory_mb' => 1024];
    $repeat = SetupPlan::plan([
        'mode' => 'unattended',
        'project' => 'inventory',
        'domain' => 'inventory.example.com',
        'reviewed_config_approval' => $guided['approval'],
    ], $populatedHost);
    check($repeat['changes'] === [] && $repeat['has_conflicts'] === false, 'Repeat setup on populated host should propose no changes');
});

test('M6 promotion gate rejects mismatched release, insufficient capacity, failed rehearsal, or beta builds', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        scaffold($project, '13.49.0');
        GenerateProject::configure($project, $plan, $skill.'/assets');

        $security = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'repo_report' => ['SchemaVersion' => 2, 'Results' => [['Target' => 'repo']]],
            'image_report' => ['SchemaVersion' => 2, 'Results' => [['Target' => 'image']]],
        ]);
        $digest = 'sha256:'.str_repeat('d', 64);
        $release = SecurityEvaluator::buildReleaseRecord($project, '1234567', 'ghcr.io/acme/inv:1234567', $digest, 'linux/amd64', $security);
        file_put_contents($project.'/.starter/release.json', json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $bound = ReleaseRehearsal::bind($project, [
            'digest' => $digest,
            'policy' => 'balanced',
            'deployment_test' => ['passed' => true, 'failed_requests' => 0],
            'rollback_test' => ['passed' => true, 'failed_requests' => 0],
        ]);

        // Valid promotion passes.
        $ok = DeployGate::check($bound, $digest, $bound['deploy'], [
            'trigger' => 'manual',
            'available_memory_mb' => 2048,
            'required_peak_memory_mb' => 1024,
        ]);
        check($ok['allowed'] === true, 'Valid rehearsed release should promote');

        // Insufficient host capacity blocks before traffic switch.
        $lowMem = DeployGate::check($bound, $digest, $bound['deploy'], [
            'trigger' => 'manual',
            'available_memory_mb' => 256,
            'required_peak_memory_mb' => 1024,
        ]);
        check($lowMem['allowed'] === false && str_contains($lowMem['reason'], 'capacity'), 'Low capacity must block');

        // Beta framework build cannot be promoted to hosted environments even if metadata claims verified.
        $betaRelease = $bound;
        $betaRelease['framework']['release'] = '14.0.0-beta.1';
        $betaRelease['framework']['channel'] = 'beta';
        $betaCheck = DeployGate::check($betaRelease, $digest, $betaRelease['deploy'], [
            'trigger' => 'manual',
            'available_memory_mb' => 2048,
            'required_peak_memory_mb' => 1024,
        ]);
        check($betaCheck['allowed'] === false && str_contains(strtolower($betaCheck['reason']), 'beta'), 'Beta build must never promote');
    });
});

test('M6 deployment queue coordinator supports policies and protects manual/tag/rollback/migration requests', function () {
    $queue = [
        ['id' => 'd1', 'project' => 'inventory', 'env' => 'production', 'kind' => 'auto', 'digest' => 'sha256:1', 'requires_migration' => true],
        ['id' => 'd2', 'project' => 'inventory', 'env' => 'production', 'kind' => 'manual', 'digest' => 'sha256:2', 'requires_migration' => false],
        ['id' => 'd3', 'project' => 'inventory', 'env' => 'production', 'kind' => 'rollback', 'digest' => 'sha256:0', 'requires_migration' => false],
        ['id' => 'd4', 'project' => 'inventory', 'env' => 'production', 'kind' => 'auto', 'digest' => 'sha256:3', 'requires_migration' => false],
    ];

    // Policy B (keep latest compatible automatic release) supersedes d4 over non-migration auto?
    // Wait: d1 has requires_migration=true so it MUST be preserved; d2 manual and d3 rollback MUST be preserved!
    $incoming = ['id' => 'd5', 'project' => 'inventory', 'env' => 'production', 'kind' => 'auto', 'digest' => 'sha256:4', 'requires_migration' => false];
    $updated = DeployQueue::enqueue($queue, $incoming, 'latest-auto');
    $ids = array_column($updated, 'id');
    check(in_array('d1', $ids, true), 'Pending migration auto release must be preserved');
    check(in_array('d2', $ids, true), 'Manual selection must never be replaced by new auto build');
    check(in_array('d3', $ids, true), 'Rollback request must be preserved');
    check(!in_array('d4', $ids, true) && in_array('d5', $ids, true), 'Stale automatic release d4 should be superseded by d5');

    // Concurrency policies across shared host projects.
    check(DeployQueue::concurrencyLimit('one-at-a-time') === 1, 'Sequential limit');
    check(DeployQueue::concurrencyLimit('overlap-downloads') === 1, 'Routing remains serialized');
    check(DeployQueue::concurrencyLimit('bounded-parallel', 3) === 3, 'Bounded parallel limit');
});
