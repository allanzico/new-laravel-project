<?php
declare(strict_types=1);

final class RestoreVerifier
{
    public const SCHEDULES = ['quarterly', 'monthly', 'weekly'];
    public const TARGETS = ['production-vps', 'temp-vps', 'recovery-server'];
    public const CONTENTION_POLICIES = ['skip-alert', 'retry-hourly-24h', 'alternate-host'];

    /**
     * Validate an isolated restore manifest against available S3/R2 object keys and sample records.
     * Any missing referenced upload fails the restore and triggers an alert while preserving the last verified copy.
     */
    public static function verify(array $manifest, array $availableObjectKeys, array $restoredTables): array
    {
        $missingUploads = [];
        foreach ($manifest['files'] ?? [] as $file) {
            $path = (string) ($file['path'] ?? '');
            if ($path !== '' && !in_array($path, $availableObjectKeys, true)) {
                $missingUploads[] = $path;
            }
        }

        $errors = [];
        if (($restoredTables['users'] ?? 0) < ($manifest['users'] ?? 0)) {
            $errors[] = 'Restored user count is lower than backup manifest.';
        }
        if ($missingUploads !== []) {
            $errors[] = 'Missing referenced upload object(s): '.implode(', ', $missingUploads);
        }

        $passed = $errors === [];
        return [
            'passed' => $passed,
            'missing_uploads' => $missingUploads,
            'errors' => $errors,
            'alert_required' => !$passed,
            'keep_last_verified_copy' => !$passed,
            'outbound_jobs_disabled' => true,
            'public_routes_disabled' => true,
        ];
    }

    public static function scheduleContention(array $state, string $policy, string $now, ?string $alternateHost = null): array
    {
        if (!in_array($policy, self::CONTENTION_POLICIES, true)) {
            throw new RuntimeException("Unsupported contention policy '$policy'.");
        }
        $hostBusy = !empty($state['active_restore_on_host']);
        if (!$hostBusy) {
            return ['action' => 'run', 'host' => 'production-vps', 'alert' => false];
        }

        if ($policy === 'skip-alert') {
            return ['action' => 'skip', 'alert' => true, 'reason' => 'Host busy with active restore test; skipped per policy.'];
        }
        if ($policy === 'alternate-host') {
            if ($alternateHost === null || $alternateHost === '') {
                return ['action' => 'skip', 'alert' => true, 'reason' => 'No approved alternate recovery server configured.'];
            }
            return ['action' => 'run', 'host' => $alternateHost, 'alert' => false];
        }

        // retry-hourly-24h
        $firstBlockedAt = isset($state['first_blocked_at']) ? strtotime((string) $state['first_blocked_at']) : false;
        $nowTs = strtotime($now);
        if ($firstBlockedAt !== false && $nowTs !== false && ($nowTs - $firstBlockedAt) >= 86400) {
            return ['action' => 'overdue-alert', 'alert' => true, 'reason' => 'Restore test remained blocked for 24 hours.'];
        }
        return ['action' => 'retry-later', 'retry_after_seconds' => 3600, 'alert' => false];
    }
}
