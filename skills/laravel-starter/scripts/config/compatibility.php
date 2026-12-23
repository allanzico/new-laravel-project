<?php
declare(strict_types=1);

final class Compatibility
{
    public const LANGUAGES = ['php', 'go', 'rust'];
    public const PHP_SERVERS = ['swoole', 'frankenphp'];
    public const DATABASES = ['pgsql', 'mysql', 'mongodb'];
    public const TYPES = ['web', 'api', 'combined'];

    public static function resolve(array $choices): array
    {
        $language = (string) ($choices['language'] ?? 'php');
        if (!in_array($language, self::LANGUAGES, true)) {
            throw new RuntimeException("Unsupported language '$language'. Choose php, go or rust.");
        }

        $type = (string) ($choices['type'] ?? 'web');
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException('Choose project type web, api or combined.');
        }

        $web = $type !== 'api';
        $api = $type !== 'web';
        $database = (string) ($choices['database'] ?? 'pgsql');
        if (!in_array($database, self::DATABASES, true)) {
            throw new RuntimeException("Unsupported database '$database'. Choose pgsql, mysql or mongodb.");
        }
        if ($language !== 'php' && $database === 'mongodb') {
            throw new RuntimeException("Database 'mongodb' is currently supported for Laravel PHP only.");
        }

        $server = $choices['server'] ?? ($language === 'php' ? 'swoole' : null);
        if ($language === 'php') {
            if (!in_array($server, self::PHP_SERVERS, true)) {
                throw new RuntimeException("Unsupported PHP server '$server'. Choose swoole or frankenphp.");
            }
        } elseif ($server !== null && $server !== '') {
            throw new RuntimeException("Octane server '$server' applies only to Laravel PHP.");
        }

        $redis = (bool) ($choices['redis'] ?? false);
        $queue = (string) ($choices['queue'] ?? 'database');
        if ($queue === 'horizon') {
            if ($language !== 'php') {
                throw new RuntimeException('Laravel Horizon requires Laravel PHP.');
            }
            if (array_key_exists('redis', $choices) && $choices['redis'] === false) {
                throw new RuntimeException('Laravel Horizon requires Redis; enable Redis or choose a database worker.');
            }
            $redis = true;
        }
        if (!in_array($queue, ['database', 'redis', 'horizon', 'none'], true)) {
            throw new RuntimeException("Unsupported queue mode '$queue'.");
        }
        if ($queue === 'redis' && !$redis) {
            throw new RuntimeException('Redis queue requires Redis to be enabled.');
        }

        $sessions = (string) ($choices['sessions'] ?? ($web ? 'database' : 'array'));
        if ($sessions === 'redis' && !$redis) {
            throw new RuntimeException('Redis sessions require Redis to be enabled.');
        }
        if (!in_array($sessions, ['database', 'redis', 'array', 'mongodb'], true)) {
            throw new RuntimeException("Unsupported session driver '$sessions'.");
        }

        $scheduler = (string) ($choices['scheduler'] ?? 'container');
        if (!in_array($scheduler, ['container', 'host', 'disabled'], true)) {
            throw new RuntimeException("Unsupported scheduler mode '$scheduler'.");
        }

        $reverb = $choices['reverb'] ?? 'off';
        if (is_bool($reverb)) {
            $reverb = $reverb ? 'reverb' : 'off';
        }
        if (!in_array($reverb, ['off', 'reverb'], true)) {
            throw new RuntimeException("Unsupported reverb setting '$reverb'. Use off or reverb.");
        }

        $notifications = (string) ($choices['notifications'] ?? 'inbox');
        if (!in_array($notifications, ['email', 'inbox', 'live-inbox'], true)) {
            throw new RuntimeException("Unsupported notifications option '$notifications'.");
        }
        if ($notifications === 'live-inbox') {
            if (array_key_exists('reverb', $choices) && $reverb === 'off') {
                throw new RuntimeException('Live inbox notifications require Reverb.');
            }
            $reverb = 'reverb';
        }

        $frontend = $web ? (string) ($choices['frontend'] ?? 'react') : null;
        if ($web && !in_array($frontend, ['react', 'vue', 'svelte', 'livewire', 'blade'], true)) {
            throw new RuntimeException("Unsupported frontend '$frontend'.");
        }

        $inertiaSsr = (string) ($choices['inertia_ssr'] ?? 'browser');
        if (isset($choices['inertia_ssr']) && !in_array($frontend, ['react', 'vue', 'svelte'], true)) {
            throw new RuntimeException('Inertia rendering options apply only to React, Vue or Svelte frontends.');
        }
        if (!in_array($inertiaSsr, ['browser', 'public', 'all'], true)) {
            throw new RuntimeException("Unsupported Inertia rendering mode '$inertiaSsr'.");
        }

        $orgs = (string) ($choices['organizations'] ?? 'none');
        if (!in_array($orgs, ['none', 'one', 'many'], true)) {
            throw new RuntimeException("Unsupported organizations mode '$orgs'.");
        }
        $isolation = (string) ($choices['data_isolation'] ?? 'shared');
        if (!in_array($isolation, ['shared', 'schema', 'database'], true)) {
            throw new RuntimeException("Unsupported data isolation '$isolation'.");
        }
        if ($isolation === 'schema' && $database !== 'pgsql') {
            throw new RuntimeException('Schema-per-organization isolation is supported on PostgreSQL only.');
        }

        $testRunner = (string) ($choices['test_runner'] ?? ($language === 'php' ? 'pest' : ($language === 'go' ? 'go-test' : 'cargo-test')));
        if ($language === 'php' && !in_array($testRunner, ['pest', 'phpunit'], true)) {
            throw new RuntimeException("Unsupported PHP test runner '$testRunner'.");
        }

        $browserRunner = (string) ($choices['browser_runner'] ?? ($web ? 'playwright' : 'api-https'));
        if ($browserRunner === 'pest-browser' && $testRunner !== 'pest') {
            throw new RuntimeException('Pest Browser requires Pest as the test runner.');
        }

        $phpstanLevel = (string) ($choices['phpstan_level'] ?? '8');
        if (!in_array($phpstanLevel, ['5', '8', '10'], true)) {
            throw new RuntimeException("Unsupported PHPStan level '$phpstanLevel'. Choose 5, 8 or 10.");
        }

        $localDomain = (string) ($choices['local_domain'] ?? '.localhost');
        if (!in_array($localDomain, ['.localhost', '.test'], true)) {
            throw new RuntimeException("Unsupported local domain suffix '$localDomain'.");
        }

        $reloadMode = (string) ($choices['reload_mode'] ?? 'auto');
        if (!in_array($reloadMode, ['auto', 'frontend', 'manual'], true)) {
            throw new RuntimeException("Unsupported reload mode '$reloadMode'.");
        }
        if (!$web && $reloadMode === 'frontend') {
            throw new RuntimeException('Frontend-only reload does not apply to API-only projects.');
        }

        $allowedExtra = [
            'name', 'host', 'language', 'type', 'server', 'database', 'redis', 'queue', 'sessions',
            'scheduler', 'reverb', 'notifications', 'frontend', 'inertia_ssr', 'ui', 'auth', 'social',
            'api_auth', 'api_docs', 'api_versioning', 'api_format', 'rate_limit', 'roles',
            'organizations', 'data_isolation', 'org_urls', 'mail', 'audit', 'admin', 'mfa',
            'registration', 'test_runner', 'browser_runner', 'phpstan_level', 'trivy_threshold',
            'dependency_updates', 'template_updates', 'storage', 'backup_frequency', 'backup_destination',
            'local_domain', 'reload_mode', 'draft_mode', 'recovery_mode', 'beta',
        ];
        foreach (array_keys($choices) as $key) {
            if (!in_array($key, $allowedExtra, true)) {
                throw new RuntimeException("Unsupported setting '$key'.");
            }
        }

        return [
            'language' => $language,
            'type' => $type,
            'server' => $server,
            'database' => $database,
            'redis' => $redis,
            'queue' => $queue,
            'sessions' => $sessions,
            'scheduler' => $scheduler,
            'reverb' => $reverb,
            'notifications' => $notifications,
            'frontend' => $frontend,
            'inertia_ssr' => $inertiaSsr,
            'organizations' => $orgs,
            'data_isolation' => $isolation,
            'test_runner' => $testRunner,
            'browser_runner' => $browserRunner,
            'phpstan_level' => $phpstanLevel,
            'local_domain' => $localDomain,
            'reload_mode' => $reloadMode,
            'frankenphp_caddy_private' => $server === 'frankenphp',
            'services' => array_values(array_filter([
                'app',
                $database,
                $redis ? 'redis' : null,
                $queue !== 'none' ? ($queue === 'horizon' ? 'horizon' : 'worker') : null,
                $scheduler === 'container' ? 'scheduler' : null,
                $reverb === 'reverb' ? 'reverb' : null,
                'mailpit',
                's3',
            ])),
        ];
    }
}
