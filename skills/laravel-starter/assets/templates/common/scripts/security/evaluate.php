<?php
declare(strict_types=1);

final class SecurityEvaluator
{
    private const SEVERITY_RANK = [
        'UNKNOWN' => 0,
        'LOW' => 1,
        'MEDIUM' => 2,
        'HIGH' => 3,
        'CRITICAL' => 4,
    ];

    /**
     * Evaluate security scan completeness, vulnerability thresholds, secrets, expired exceptions,
     * and framework lock verification without discarding lower-severity findings.
     *
     * @param array{
     *   project_dir:string,
     *   threshold?:string,
     *   repo_report?:?array,
     *   image_report?:?array,
     *   repo_only?:bool,
     *   exceptions?:list<array<string,mixed>>,
     *   image_env?:list<string>,
     *   now?:string
     * } $input
     */
    public static function evaluate(array $input): array
    {
        $dir = rtrim((string) $input['project_dir'], '/');
        $threshold = strtolower((string) ($input['threshold'] ?? 'high'));
        $minRank = match ($threshold) {
            'critical' => 4,
            'high' => 3,
            'medium' => 2,
            default => throw new RuntimeException("Unsupported Trivy threshold '$threshold'."),
        };

        $nowTs = strtotime((string) ($input['now'] ?? gmdate('c')));
        if ($nowTs === false) {
            throw new RuntimeException('Invalid evaluation timestamp.');
        }

        $record = json_decode((string) @file_get_contents($dir.'/boilerplate.json'), true);
        $lock = json_decode((string) @file_get_contents($dir.'/composer.lock'), true);
        $lockedPackages = is_array($lock)
            ? array_column(array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []), 'version', 'name')
            : [];

        $expectedRelease = (string) ($record['framework']['release'] ?? '');
        $lockedRelease = ltrim((string) ($lockedPackages['laravel/framework'] ?? ''), 'v');
        $frameworkVerified = $expectedRelease !== ''
            && $lockedRelease === $expectedRelease
            && (bool) preg_match('/^\d+\.\d+\.\d+$/', $lockedRelease);

        $exceptions = $input['exceptions'] ?? self::loadExceptions($dir);
        $activeWaivers = [];
        $expiredExceptions = [];
        foreach ($exceptions as $exc) {
            if (!is_array($exc) || !isset($exc['id'], $exc['expires_at'])) {
                continue;
            }
            $expTs = strtotime((string) $exc['expires_at']);
            if ($expTs === false || $expTs <= $nowTs) {
                $expiredExceptions[] = $exc;
            } else {
                $activeWaivers[(string) $exc['id']] = $exc;
            }
        }

        $repoOnly = (bool) ($input['repo_only'] ?? false);
        $repoReport = $input['repo_report'] ?? null;
        $imageReport = $input['image_report'] ?? null;
        $scanComplete = self::isReportComplete($repoReport) && ($repoOnly || self::isReportComplete($imageReport));

        $blockingFindings = [];
        $preservedFindings = [];
        $suppressedFindings = [];
        $secretFindings = [];

        foreach (['repo' => $repoReport, 'image' => $imageReport] as $source => $report) {
            if (!is_array($report) || !is_array($report['Results'] ?? null)) {
                continue;
            }
            foreach ($report['Results'] as $result) {
                if (!is_array($result)) {
                    continue;
                }
                foreach ($result['Secrets'] ?? [] as $secret) {
                    if (is_array($secret)) {
                        $secretFindings[] = [
                            'source' => $source,
                            'rule' => (string) ($secret['RuleID'] ?? 'secret'),
                            'severity' => strtoupper((string) ($secret['Severity'] ?? 'HIGH')),
                            'target' => (string) ($result['Target'] ?? ''),
                        ];
                    }
                }
                foreach ($result['Vulnerabilities'] ?? [] as $vuln) {
                    if (!is_array($vuln)) {
                        continue;
                    }
                    $id = (string) ($vuln['VulnerabilityID'] ?? '');
                    $sev = strtoupper((string) ($vuln['Severity'] ?? 'UNKNOWN'));
                    $rank = self::SEVERITY_RANK[$sev] ?? 0;
                    $item = [
                        'source' => $source,
                        'id' => $id,
                        'severity' => $sev,
                        'package' => (string) ($vuln['PkgName'] ?? ''),
                        'title' => (string) ($vuln['Title'] ?? ''),
                    ];
                    if ($id !== '' && isset($activeWaivers[$id])) {
                        $suppressedFindings[] = $item + ['waiver' => $activeWaivers[$id]['reason'] ?? 'active exception'];
                        continue;
                    }
                    if ($rank >= $minRank) {
                        $blockingFindings[] = $item;
                    } else {
                        $preservedFindings[] = $item;
                    }
                }
            }
        }

        foreach (self::scanOutputSecrets($dir, $input['image_env'] ?? []) as $leak) {
            $secretFindings[] = $leak;
        }

        $blockReasons = [];
        if (!$frameworkVerified) {
            $blockReasons[] = "Unverified or mismatched Laravel framework version (expected '$expectedRelease', locked '$lockedRelease').";
        }
        if (!$scanComplete) {
            $blockReasons[] = 'Incomplete or failed security scan.';
        }
        if ($expiredExceptions !== []) {
            $blockReasons[] = 'Expired security exception(s): '.implode(', ', array_column($expiredExceptions, 'id'));
        }
        if ($secretFindings !== []) {
            $blockReasons[] = 'Detected secret(s) in repository, release image or built frontend assets.';
        }
        if ($blockingFindings !== []) {
            $blockReasons[] = sprintf('Blocked by %d vulnerability finding(s) at threshold %s.', count($blockingFindings), $threshold);
        }

        $blocked = $blockReasons !== [];

        return [
            'threshold' => $threshold,
            'blocked' => $blocked,
            'eligible_for_promotion' => !$blocked,
            'framework_verified' => $frameworkVerified,
            'framework_release' => $lockedRelease,
            'scan_complete' => $scanComplete,
            'blocking_findings' => $blockingFindings,
            'preserved_findings' => $preservedFindings,
            'suppressed_findings' => $suppressedFindings,
            'expired_exceptions' => $expiredExceptions,
            'secret_findings' => $secretFindings,
            'block_reasons' => $blockReasons,
        ];
    }

    public static function buildReleaseRecord(
        string $dir,
        string $commit,
        string $image,
        string $digest,
        string $platform,
        array $security,
        array $checks = []
    ): array {
        $record = json_decode((string) file_get_contents(rtrim($dir, '/').'/boilerplate.json'), true, flags: JSON_THROW_ON_ERROR);
        $stack = $record['groups']['Stack'] ?? [];

        return [
            'schema' => 1,
            'commit' => $commit,
            'image' => $image,
            'digest' => $digest,
            'platform' => $platform,
            'template' => (string) ($record['template'] ?? '0.4.0'),
            'framework' => [
                'language' => (string) ($record['framework']['language'] ?? 'php'),
                'release' => (string) ($record['framework']['release'] ?? ''),
                'verified' => (bool) ($security['framework_verified'] ?? false),
            ],
            'deploy' => [
                'type' => (string) ($stack['type'] ?? 'web'),
                'server' => (string) ($stack['server'] ?? 'swoole'),
                'database' => (string) ($stack['database'] ?? 'pgsql'),
                'host' => (string) ($stack['host'] ?? ''),
            ],
            'checks' => [
                'quality' => (bool) ($checks['quality'] ?? true),
                'tests' => (bool) ($checks['tests'] ?? true),
                'security' => !(bool) ($security['blocked'] ?? true),
                'secrets_clean' => ($security['secret_findings'] ?? []) === [],
            ],
            'security' => [
                'threshold' => $security['threshold'],
                'blocked' => $security['blocked'],
                'blocking_findings' => $security['blocking_findings'],
                'preserved_findings' => $security['preserved_findings'],
                'expired_exceptions' => $security['expired_exceptions'],
                'scan_complete' => $security['scan_complete'],
                'secret_findings' => $security['secret_findings'],
            ],
            'eligible_for_promotion' => (bool) ($security['eligible_for_promotion'] ?? false),
            'rehearsal' => [
                'status' => 'pending',
                'policy' => 'balanced',
            ],
            'created_at' => gmdate('c'),
        ];
    }

    private static function isReportComplete(mixed $report): bool
    {
        if (!is_array($report) || !isset($report['Results']) || !is_array($report['Results'])) {
            return false;
        }
        if (!empty($report['incomplete']) || !empty($report['Error'])) {
            return false;
        }
        return true;
    }

    private static function loadExceptions(string $dir): array
    {
        $path = $dir.'/scripts/security/exceptions.json';
        if (!is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? $data : [];
    }

    /** @return list<array<string,string>> */
    private static function scanOutputSecrets(string $dir, array $imageEnv): array
    {
        $findings = [];
        $secrets = [];
        if (is_file($dir.'/.env')) {
            $env = @parse_ini_file($dir.'/.env', false, INI_SCANNER_RAW);
            if (is_array($env)) {
                foreach (['APP_KEY', 'DB_PASSWORD', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY'] as $k) {
                    $v = $env[$k] ?? '';
                    if (is_string($v) && strlen($v) >= 8) {
                        $secrets[$k] = $v;
                    }
                }
            }
        }

        foreach ($imageEnv as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            foreach ($secrets as $key => $val) {
                if (str_contains($entry, $val)) {
                    $findings[] = ['source' => 'image_env', 'rule' => 'leaked-env-secret', 'severity' => 'CRITICAL', 'target' => $key];
                }
            }
        }

        $buildDir = $dir.'/public/build';
        if (is_dir($buildDir) && $secrets !== []) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($buildDir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $body = (string) file_get_contents($file->getPathname());
                foreach ($secrets as $key => $val) {
                    if (str_contains($body, $val)) {
                        $findings[] = ['source' => 'frontend_build', 'rule' => 'leaked-frontend-secret', 'severity' => 'CRITICAL', 'target' => $key];
                    }
                }
            }
        }

        return $findings;
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $opts = getopt('', ['project:', 'threshold::', 'repo-report:', 'image-report::', 'repo-only', 'commit::', 'image::', 'digest::', 'platform::', 'image-env-file::', 'out-release::', 'out-report::']);
        $projectDir = (string) ($opts['project'] ?? getcwd());
        $repoOnly = isset($opts['repo-only']);
        $repoReport = is_file((string) ($opts['repo-report'] ?? ''))
            ? json_decode((string) file_get_contents((string) $opts['repo-report']), true)
            : null;
        $imageReport = (!$repoOnly && is_file((string) ($opts['image-report'] ?? '')))
            ? json_decode((string) file_get_contents((string) $opts['image-report']), true)
            : null;
        $imageEnv = [];
        if (isset($opts['image-env-file']) && is_file((string) $opts['image-env-file'])) {
            $imageEnv = file((string) $opts['image-env-file'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        }

        $security = SecurityEvaluator::evaluate([
            'project_dir' => $projectDir,
            'threshold' => (string) ($opts['threshold'] ?? getenv('STARTER_TRIVY_THRESHOLD') ?: 'high'),
            'repo_report' => $repoReport,
            'image_report' => $imageReport,
            'repo_only' => $repoOnly,
            'image_env' => $imageEnv,
        ]);

        if (isset($opts['out-report'])) {
            @mkdir(dirname((string) $opts['out-report']), 0755, true);
            file_put_contents((string) $opts['out-report'], json_encode($security, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        }
        if (!$repoOnly && isset($opts['out-release'])) {
            $release = SecurityEvaluator::buildReleaseRecord(
                $projectDir,
                (string) ($opts['commit'] ?? 'uncommitted'),
                (string) ($opts['image'] ?? 'local-release'),
                (string) ($opts['digest'] ?? 'sha256:'.str_repeat('0', 64)),
                (string) ($opts['platform'] ?? 'linux/amd64'),
                $security
            );
            @mkdir(dirname((string) $opts['out-release']), 0755, true);
            file_put_contents((string) $opts['out-release'], json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        }

        echo json_encode($security, JSON_UNESCAPED_SLASHES)."\n";
        exit($security['blocked'] ? 1 : 0);
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage()."\n");
        exit(1);
    }
}
