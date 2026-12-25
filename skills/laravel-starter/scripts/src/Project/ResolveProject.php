<?php
declare(strict_types=1);

require_once __DIR__.'/Presets.php';
require_once dirname(__DIR__, 2).'/config/compatibility.php';

final class ResolveProject
{
    public const VERSION = '1.0.0';

    public static function stable(array $versions): string
    {
        $best = null;
        foreach ($versions as $raw) {
            if (is_string($raw) && preg_match('/^v?(\d+\.\d+\.\d+)$/D', $raw, $m)
                && ($best === null || version_compare($m[1], $best, '>'))) {
                $best = $m[1];
            }
        }
        return $best ?? throw new RuntimeException('No stable Laravel release available. Retry when Packagist is reachable.');
    }

    public static function latest(string $language = 'php'): string
    {
        if ($language === 'go') {
            return '0.5.0';
        }
        if ($language === 'rust') {
            $body = @file_get_contents('https://crates.io/api/v1/crates/laravel-rust', false,
                stream_context_create(['http'=>['timeout'=>10, 'user_agent'=>'laravel-starter/'.self::VERSION]]));
            $max = json_decode($body ?: '{}', true)['crate']['max_stable_version'] ?? null;
            return is_string($max) && preg_match('/^\d+\.\d+\.\d+$/', $max) ? $max : '0.5.0';
        }
        $body = @file_get_contents('https://repo.packagist.org/p2/laravel/framework.json', false,
            stream_context_create(['http'=>['timeout'=>15, 'user_agent'=>'laravel-starter/'.self::VERSION]]));
        $packages = json_decode($body ?: '{}', true)['packages']['laravel/framework'] ?? [];
        return self::stable(array_column($packages, 'version'));
    }

    public static function validateStackChoices(array $choices): void
    {
        $compatInput = [];
        foreach ($choices as $key => $value) {
            if ($key === 'draft_mode') {
                if (!in_array($value, ['auto', 'manual', 'never'], true)) {
                    throw new RuntimeException('Draft mode must be auto, manual or never.');
                }
                continue;
            }
            if ($key === 'recovery_mode') {
                if (!in_array($value, ['retry', 'stop'], true)) {
                    throw new RuntimeException('Recovery mode must be retry or stop.');
                }
                continue;
            }
            $compatInput[$key] = $value;
        }
        Compatibility::resolve($compatInput);
    }

    public static function review(array $input, string $target, string $version, bool $checkLocalPath = true, ?string $stateDir = null): array
    {
        $presetMeta = null;
        if (isset($input['preset'])) {
            $resolved = Presets::resolve($input, $stateDir);
            $input = $resolved['input'];
            $presetMeta = $resolved['meta'];
        }

        $name = $input['name'] ?? strtolower(basename($target));
        $host = $input['host'] ?? "$name.localhost";
        if (!is_string($name) || !preg_match('/^[a-z][a-z0-9-]{0,46}[a-z0-9]$|^[a-z]$/D', $name)) {
            throw new RuntimeException('Use a lowercase project name starting with a letter, up to 48 letters, digits or hyphens.');
        }
        if (!is_string($host) || !preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.localhost$/D', $host)) {
            throw new RuntimeException('Use a local host like inventory.localhost.');
        }

        $compatInput = [];
        foreach ($input as $key => $value) {
            if (in_array($key, ['name', 'host'], true)) {
                continue;
            }
            if (in_array($key, ['draft_mode', 'recovery_mode'], true)) {
                self::validateStackChoices([$key => $value]);
                continue;
            }
            $compatInput[$key] = $value;
        }
        $resolved = Compatibility::resolve($compatInput);
        $language = $resolved['language'];
        $type = $resolved['type'];
        $web = $type !== 'api';
        $api = $type !== 'web';
        $reverb = $resolved['reverb'] === 'reverb';

        if ($checkLocalPath && (is_link($target) || (file_exists($target) &&
            (!is_dir($target) || scandir($target) !== ['.', '..'])))) {
            throw new RuntimeException('Choose an empty workspace. Existing files are protected.');
        }

        $stack = ['name' => $name, 'host' => $host, 'language' => $language, 'type' => $type];
        if ($language === 'php') {
            $stack['server'] = $resolved['server'];
            $stack['database'] = $resolved['database'];
            if ($reverb) {
                $stack['reverb'] = 'reverb';
            }
            if ($resolved['notifications'] !== 'inbox') {
                $stack['notifications'] = $resolved['notifications'];
            }
            if ($resolved['redis']) {
                $stack['redis'] = true;
            }
            if ($resolved['queue'] !== 'database') {
                $stack['queue'] = $resolved['queue'];
            }
            $stack['runtime'] = 'Octane';
        } else {
            $stack['database'] = $resolved['database'];
            if ($reverb) {
                $stack['reverb'] = 'reverb';
            }
        }
        if ($web) {
            $stack['frontend'] = 'React + Inertia, Tailwind and shadcn/ui';
        }
        if ($api) {
            $stack['api'] = $language === 'php' ? '/api/v1, Scramble' : '/api/v1';
        }

        $dbLabel = match ($resolved['database']) {
            'mysql' => 'MySQL',
            'mongodb' => 'MongoDB',
            default => 'database',
        };
        if ($language === 'php') {
            $features = ($web ? 'Fortify invitations, admin MFA, '.$dbLabel.' sessions. ' : '')
                .($api ? 'Sanctum tokens. ' : '')
                .($reverb ? ($resolved['notifications'] === 'live-inbox' ? 'Reverb WebSockets (live inbox). ' : 'Reverb WebSockets. ') : '')
                .'Audit history, private S3 files (SeaweedFS), inbox and Mailpit, '
                .($resolved['redis'] ? 'Redis' : $dbLabel).' cache, '
                .($resolved['queue'] === 'horizon' ? 'Horizon' : 'worker').' and scheduler.';
            $quality = 'Pest, Pint, Larastan'.($web ? ', Playwright and TypeScript' : '').($api ? ', HTTPS API tests' : '').($reverb ? ', Reverb WebSocket test' : '');
        } else {
            $features = 'Native '.ucfirst($language).' server, '.$resolved['database'].' storage, private S3 files (SeaweedFS), Mailpit, worker and scheduler'
                .($reverb ? ', Reverb WebSockets' : '').'.';
            $quality = ($language === 'go' ? 'go test, go vet' : 'cargo test, clippy').($web ? ', TypeScript' : '');
        }

        $plan = [
            'template'=>self::VERSION, 'target'=>$target, 'laravel'=>self::stable([$version]),
            'groups'=>[
                'Stack'=>$stack,
                'Features'=>['local'=>$features],
                'Quality'=>['local'=>$quality, 'planned'=>'Trivy in GitHub Actions'],
                'Deploy'=>['local'=>'Docker Compose and Caddy', 'planned'=>'Manual blue-green releases on a shared server'],
                'Operations'=>['local'=>'Local data only', 'planned'=>'Daily encrypted R2 backups, monthly restores, monitoring and email alerts'],
            ],
            'changes'=>['Create the app and .env', 'Start containers, migrate and verify local HTTPS'],
            'requires'=>['Docker with Compose', 'Internet for package and image downloads', 'Loopback ports 80 and 443 or the shared starter proxy'],
            'actions'=>['Create & run', 'Customize', 'Cancel'],
        ];
        $plan['approval'] = hash('sha256', json_encode(self::canonicalApprovalPayload($plan), JSON_THROW_ON_ERROR));
        if ($presetMeta !== null) {
            $plan['preset'] = $presetMeta;
        }
        return $plan;
    }

    public static function canonicalApprovalPayload(array $plan): array
    {
        return [
            'template' => $plan['template'],
            'target' => $plan['target'],
            'laravel' => $plan['laravel'],
            'groups' => $plan['groups'],
            'changes' => $plan['changes'],
            'requires' => $plan['requires'],
            'actions' => $plan['actions'],
        ];
    }

    public static function approve(array $plan, string $approval): void
    {
        $expected = hash('sha256', json_encode(self::canonicalApprovalPayload($plan), JSON_THROW_ON_ERROR));
        if (!hash_equals($expected, $approval) || !hash_equals($plan['approval'] ?? '', $approval)) {
            throw new RuntimeException('Plan, release or location changed. Present a fresh review before creating.');
        }
    }
}
