<?php
declare(strict_types=1);

require_once __DIR__.'/Presets.php';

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

    public static function latest(): string
    {
        $body = @file_get_contents('https://repo.packagist.org/p2/laravel/framework.json', false,
            stream_context_create(['http'=>['timeout'=>15, 'user_agent'=>'laravel-starter/'.self::VERSION]]));
        $packages = json_decode($body ?: '{}', true)['packages']['laravel/framework'] ?? [];
        return self::stable(array_column($packages, 'version'));
    }

    public static function validateStackChoices(array $choices): void
    {
        $type = $choices['type'] ?? 'web';
        if (!in_array($type, ['web', 'api', 'combined'], true)) {
            throw new RuntimeException('Choose project type web, api or combined.');
        }
        $allowed = ['language' => 'php', 'type' => $type, 'server' => 'swoole', 'database' => 'pgsql'];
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
            if (!isset($allowed[$key]) || $allowed[$key] !== $value) {
                throw new RuntimeException("Unsupported setting '$key'. Review the available PHP defaults.");
            }
        }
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
        $type = $input['type'] ?? 'web';
        if (!in_array($type, ['web', 'api', 'combined'], true)) {
            throw new RuntimeException('Choose project type web, api or combined.');
        }
        $web = $type !== 'api';
        $api = $type !== 'web';
        $stack = ['name'=>$name, 'host'=>$host, 'language'=>'php', 'type'=>$type, 'server'=>'swoole', 'database'=>'pgsql'];
        $metaInputKeys = ['draft_mode', 'recovery_mode'];
        foreach ($input as $key=>$value) {
            if (in_array($key, $metaInputKeys, true)) {
                self::validateStackChoices([$key => $value]);
                continue;
            }
            if (!isset($stack[$key]) || $stack[$key] !== $value) {
                throw new RuntimeException("Unsupported setting '$key'. Review the available PHP defaults.");
            }
        }
        if ($checkLocalPath && (is_link($target) || (file_exists($target) &&
            (!is_dir($target) || scandir($target) !== ['.', '..'])))) {
            throw new RuntimeException('Choose an empty workspace. Existing files are protected.');
        }
        $plan = [
            'template'=>self::VERSION, 'target'=>$target, 'laravel'=>self::stable([$version]),
            'groups'=>[
                'Stack'=>$stack + ['runtime'=>'Octane'] + ($web ? ['frontend'=>'React + Inertia, Tailwind and shadcn/ui'] : [])
                    + ($api ? ['api'=>'/api/v1, Scramble'] : []),
                'Features'=>['local'=>($web ? 'Fortify invitations, admin MFA, database sessions. ' : '')
                    .($api ? 'Sanctum tokens. ' : '').'Audit history, private S3 files (SeaweedFS), inbox and Mailpit, database cache, worker and scheduler.'],
                'Quality'=>['local'=>'Pest, Pint, Larastan'.($web ? ', Playwright and TypeScript' : '').($api ? ', HTTPS API tests' : ''),
                    'planned'=>'Trivy in GitHub Actions'],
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
