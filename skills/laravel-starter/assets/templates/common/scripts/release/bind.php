<?php
declare(strict_types=1);

final class ReleaseRehearsal
{
    public static function resolvePreview(string $dir, ?string $commit = null, string $hostPlatform = ''): array
    {
        $root = rtrim($dir, '/');
        $record = json_decode((string) @file_get_contents($root.'/boilerplate.json'), true);
        if (!is_array($record)) {
            throw new RuntimeException('Missing boilerplate.json in project directory.');
        }

        $env = @parse_ini_file($root.'/.env', false, INI_SCANNER_RAW);
        $r2Configured = is_array($env)
            && !empty($env['R2_ENDPOINT'])
            && !empty($env['R2_BUCKET'])
            && !empty($env['R2_ACCESS_KEY_ID'])
            && !empty($env['R2_SECRET_ACCESS_KEY']);

        $storageNotice = $r2Configured
            ? 'Using isolated non-production R2 configuration.'
            : 'Using local SeaweedFS S3 substitute; R2 provider behavior requires separate non-production bucket credentials.';

        if ($commit === null || $commit === '') {
            $id = is_array($env) ? (string) ($env['COMPOSE_PROJECT_NAME'] ?? 'starter') : 'starter';
            return [
                'mode' => 'local',
                'uses_recorded_digest' => false,
                'image' => $id.'-release:local',
                'digest' => null,
                'platform' => $hostPlatform !== '' ? $hostPlatform : self::detectHostPlatform(),
                'platform_match' => true,
                'isolated' => [
                    'mail' => 'mailpit',
                    'storage' => $r2Configured ? 'r2' : 'seaweedfs',
                    'storage_notice' => $storageNotice,
                ],
            ];
        }

        $releasePath = $root.'/.starter/release.json';
        if (!is_file($releasePath)) {
            throw new RuntimeException('No .starter/release.json found. Run make security before previewing a recorded release.');
        }
        $release = json_decode((string) file_get_contents($releasePath), true, flags: JSON_THROW_ON_ERROR);
        $recordedCommit = (string) ($release['commit'] ?? '');
        if ($recordedCommit === '' || ($recordedCommit !== $commit && !str_starts_with($recordedCommit, $commit))) {
            throw new RuntimeException("Release commit '$commit' does not match recorded release '$recordedCommit'.");
        }

        $expectedPlatform = $hostPlatform !== '' ? $hostPlatform : self::detectHostPlatform();
        $releasePlatform = (string) ($release['platform'] ?? '');
        if ($releasePlatform !== '' && $expectedPlatform !== '' && $releasePlatform !== $expectedPlatform) {
            throw new RuntimeException(
                "Platform mismatch: recorded release targets '$releasePlatform', host is '$expectedPlatform'."
            );
        }

        return [
            'mode' => 'release',
            'uses_recorded_digest' => true,
            'commit' => $recordedCommit,
            'image' => (string) ($release['image'] ?? ''),
            'digest' => (string) ($release['digest'] ?? ''),
            'platform' => $releasePlatform,
            'platform_match' => true,
            'isolated' => [
                'mail' => 'mailpit',
                'storage' => $r2Configured ? 'r2' : 'seaweedfs',
                'storage_notice' => $storageNotice,
            ],
        ];
    }

    public static function bind(string $dir, array $evidence): array
    {
        $root = rtrim($dir, '/');
        $releasePath = $root.'/.starter/release.json';
        if (!is_file($releasePath)) {
            throw new RuntimeException('Missing .starter/release.json. Run make security first.');
        }
        $release = json_decode((string) file_get_contents($releasePath), true, flags: JSON_THROW_ON_ERROR);
        $digest = (string) ($evidence['digest'] ?? ($release['digest'] ?? ''));
        if ($digest !== ($release['digest'] ?? '')) {
            throw new RuntimeException("Rehearsal digest '$digest' does not match recorded release '{$release['digest']}'.");
        }

        $deployOk = (bool) ($evidence['deployment_test']['passed'] ?? false)
            && (int) ($evidence['deployment_test']['failed_requests'] ?? 1) === 0;
        $rollbackOk = !isset($evidence['rollback_test'])
            || ((bool) ($evidence['rollback_test']['passed'] ?? false)
                && (int) ($evidence['rollback_test']['failed_requests'] ?? 1) === 0);

        $passed = $deployOk && $rollbackOk;
        $release['rehearsal'] = [
            'status' => $passed ? 'passed' : 'failed',
            'policy' => (string) ($evidence['policy'] ?? 'balanced'),
            'digest' => $digest,
            'deploy' => $release['deploy'] ?? [],
            'deployment_test' => $evidence['deployment_test'] ?? [],
            'rollback_test' => $evidence['rollback_test'] ?? [],
            'verified_at' => gmdate('c'),
        ];

        file_put_contents($releasePath, json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        return $release;
    }

    public static function canPromote(array $release, string $targetDigest, array $targetDeploy, string $policy = 'balanced'): array
    {
        if (!($release['eligible_for_promotion'] ?? false)) {
            return ['allowed' => false, 'reason' => 'Release did not pass security and framework checks.'];
        }
        if (($release['digest'] ?? '') !== $targetDigest) {
            return ['allowed' => false, 'reason' => 'Release digest mismatch.'];
        }
        if (($release['deploy'] ?? []) != $targetDeploy) {
            return ['allowed' => false, 'reason' => 'Deployment configuration changed since release build.'];
        }
        if ($policy === 'on-demand') {
            return ['allowed' => true, 'reason' => 'On-demand rehearsal policy allows promotion of verified build.'];
        }

        $rehearsal = $release['rehearsal'] ?? [];
        if (($rehearsal['status'] ?? 'pending') !== 'passed') {
            return ['allowed' => false, 'reason' => "Rehearsal status is '".($rehearsal['status'] ?? 'pending')."', expected 'passed'."];
        }
        if (($rehearsal['digest'] ?? '') !== $targetDigest) {
            return ['allowed' => false, 'reason' => 'Rehearsal evidence belongs to a different image digest.'];
        }
        if (($rehearsal['deploy'] ?? []) != $targetDeploy) {
            return ['allowed' => false, 'reason' => 'Rehearsal deployment configuration does not match target.'];
        }
        return ['allowed' => true, 'reason' => 'Verified image and rehearsal match target digest and configuration.'];
    }

    private static function detectHostPlatform(): string
    {
        $arch = php_uname('m');
        $norm = match ($arch) {
            'arm64', 'aarch64' => 'arm64',
            'x86_64', 'amd64' => 'amd64',
            default => $arch,
        };
        return 'linux/'.$norm;
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $cmd = $argv[1] ?? '';
        switch ($cmd) {
            case 'preview-plan':
                $dir = $argv[2] ?? getcwd();
                $commit = ($argv[3] ?? '') !== '' ? $argv[3] : null;
                $platform = $argv[4] ?? '';
                echo json_encode(ReleaseRehearsal::resolvePreview($dir, $commit, $platform), JSON_UNESCAPED_SLASHES)."\n";
                break;

            case 'bind':
                $dir = $argv[2] ?? getcwd();
                $evidence = json_decode((string) file_get_contents($argv[3] ?? 'php://stdin'), true, flags: JSON_THROW_ON_ERROR);
                echo json_encode(ReleaseRehearsal::bind($dir, $evidence), JSON_UNESCAPED_SLASHES)."\n";
                break;

            default:
                throw new RuntimeException('Use preview-plan or bind.');
        }
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage()."\n");
        exit(1);
    }
}
