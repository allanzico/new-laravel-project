<?php
declare(strict_types=1);

require_once $skill.'/scripts/src/Project/ResolveProject.php';
require_once $skill.'/scripts/src/Project/GenerateProject.php';
require_once $skill.'/assets/templates/common/ops/monitoring/config.php';
require_once $skill.'/assets/templates/common/scripts/alerts/notify.php';

test('M7 monitoring supports independent HetrixTools, Netdata, Nightwatch, local logs, and unsupported rejections', function () {
    $all = OperationsConfig::monitoringPlan(['uptime' => 'hetrixtools', 'metrics' => 'netdata', 'apm' => 'nightwatch', 'logs' => 'local']);
    check($all['valid'] === true && $all['host_agent_reused'] === true && $all['logs']['format'] === 'json', 'Default monitoring failed');

    $none = OperationsConfig::monitoringPlan(['uptime' => 'off', 'metrics' => 'off', 'apm' => 'off', 'logs' => 'loki']);
    check($none['valid'] === true && $none['host_agent_reused'] === false, 'All-off monitoring should be valid');

    $bad = OperationsConfig::monitoringPlan(['uptime' => 'datadog-unsupported']);
    check($bad['valid'] === false && $bad['unsupported'] !== [], 'Unsupported monitor must be surfaced');
});

test('M7 alert router deduplicates, routes by severity, and delivers outage/recovery when app is down', function () {
    $channels = [
        'email' => ['enabled' => true, 'min_severity' => 'warning'],
        'slack' => ['enabled' => true, 'min_severity' => 'critical'],
        'telegram' => ['enabled' => false, 'min_severity' => 'warning'],
    ];

    // Warning fires email only; slack requires critical.
    $warn = AlertRouter::dispatch(['key' => 'disk', 'status' => 'firing', 'severity' => 'warning', 'message' => 'Disk 80%'], $channels, []);
    check(array_column($warn['dispatched'], 'channel') === ['email'], 'Expected warning on email only');

    // Critical outage fires on both email and slack with release correlation.
    $crit = AlertRouter::dispatch([
        'key' => 'app-down',
        'status' => 'firing',
        'severity' => 'critical',
        'message' => 'Container stopped',
        'release_digest' => 'sha256:abc',
    ], $channels, $warn['state']);
    check(array_column($crit['dispatched'], 'channel') === ['email', 'slack'], 'Expected critical on email and slack');
    check($crit['dispatched'][0]['release_digest'] === 'sha256:abc', 'Missing release digest correlation');

    // Duplicate firing alert is deduplicated.
    $dup = AlertRouter::dispatch(['key' => 'app-down', 'status' => 'firing', 'severity' => 'critical'], $channels, $crit['state']);
    check($dup['deduplicated'] === true && $dup['dispatched'] === [], 'Duplicate alert was not suppressed');

    // Single recovery notification emitted on resolve.
    $rec = AlertRouter::dispatch(['key' => 'app-down', 'status' => 'resolved', 'severity' => 'critical', 'message' => 'Recovered'], $channels, $dup['state']);
    check($rec['deduplicated'] === false && count($rec['dispatched']) === 2 && $rec['dispatched'][0]['status'] === 'resolved', 'Missing recovery notification');

    // Rescan cadence checks overdue without taking site offline.
    $overdue = OperationsConfig::rescanDue('6h', '2026-12-23T00:00:00Z', '2026-12-23T08:00:00Z');
    check($overdue['overdue'] === true && $overdue['site_available'] === true, 'Overdue 6h rescan should alert while site stays available');
});
