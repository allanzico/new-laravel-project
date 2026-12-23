<?php
declare(strict_types=1);

require_once $skill.'/assets/templates/common/scripts/backup/retention.php';
require_once $skill.'/assets/templates/common/scripts/restore/verify.php';

test('M8 backup retention protects balanced buckets, object locks, and last verified copy on failure', function () {
    $snapshots = [
        ['id' => 's-failed', 'created_at' => '2026-12-23T02:00:00Z', 'verified' => false],
        ['id' => 's-latest-good', 'created_at' => '2026-12-22T02:00:00Z', 'verified' => true],
        ['id' => 's-locked', 'created_at' => '2025-01-01T02:00:00Z', 'verified' => true, 'locked_until' => '2027-06-01T00:00:00Z'],
        ['id' => 's-old-unprotected', 'created_at' => '2024-01-01T02:00:00Z', 'verified' => true],
    ];

    $normal = BackupRetention::evaluate($snapshots, 'minimal', '2026-12-23T12:00:00Z');
    check(in_array('s-latest-good', $normal['keep'], true), 'Latest verified copy must be retained');
    check(in_array('s-locked', $normal['keep'], true), 'Object-locked backup must be protected');
    check(in_array('s-failed', $normal['prune'], true), 'Unverified snapshot should not be kept as good');

    $onFailure = BackupRetention::evaluate($snapshots, 'minimal', '2026-12-23T12:00:00Z', [], true);
    check(in_array('s-old-unprotected', $onFailure['keep'], true), 'Failed latest backup must preserve existing verified copies');
});

test('M8 restore fails and alerts when a referenced upload is missing, and handles host contention', function () {
    $manifest = [
        'users' => 2,
        'files' => [
            ['id' => 1, 'path' => 'uploads/a.pdf'],
            ['id' => 2, 'path' => 'uploads/missing.pdf'],
        ],
    ];

    $failed = RestoreVerifier::verify($manifest, ['uploads/a.pdf'], ['users' => 2]);
    check($failed['passed'] === false && $failed['alert_required'] === true, 'Missing upload must fail restore and alert');
    check($failed['keep_last_verified_copy'] === true && $failed['missing_uploads'] === ['uploads/missing.pdf'], 'Must retain last verified copy and name missing upload');

    $ok = RestoreVerifier::verify($manifest, ['uploads/a.pdf', 'uploads/missing.pdf'], ['users' => 2]);
    check($ok['passed'] === true && $ok['outbound_jobs_disabled'] === true && $ok['public_routes_disabled'] === true, 'Complete restore should pass in isolation');

    // Contention policies: hourly retries up to 24h, then overdue alert; skip+alert; alternate host.
    $retry = RestoreVerifier::scheduleContention(['active_restore_on_host' => true, 'first_blocked_at' => '2026-12-23T10:00:00Z'], 'retry-hourly-24h', '2026-12-23T15:00:00Z');
    check($retry['action'] === 'retry-later' && $retry['retry_after_seconds'] === 3600, 'Expected hourly retry');

    $overdue = RestoreVerifier::scheduleContention(['active_restore_on_host' => true, 'first_blocked_at' => '2026-12-22T10:00:00Z'], 'retry-hourly-24h', '2026-12-23T11:00:00Z');
    check($overdue['action'] === 'overdue-alert' && $overdue['alert'] === true, 'Expected 24h overdue alert');

    $skip = RestoreVerifier::scheduleContention(['active_restore_on_host' => true], 'skip-alert', '2026-12-23T11:00:00Z');
    check($skip['action'] === 'skip' && $skip['alert'] === true, 'Skip policy must alert');

    $alt = RestoreVerifier::scheduleContention(['active_restore_on_host' => true], 'alternate-host', '2026-12-23T11:00:00Z', 'recovery-1.internal');
    check($alt['action'] === 'run' && $alt['host'] === 'recovery-1.internal', 'Alternate host should execute');
});
