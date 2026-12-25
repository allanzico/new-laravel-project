<?php
declare(strict_types=1);

require_once __DIR__.'/ResolveProject.php';

final class ChangePlan
{
    public static function readRecord(string $projectDir): array
    {
        $path = rtrim($projectDir, '/').'/boilerplate.json';
        if (!is_file($path)) {
            throw new RuntimeException('No boilerplate.json found in this directory. Open a generated Laravel Starter project.');
        }
        $record = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($record) || !is_array($record['groups']['Stack'] ?? null) || !is_array($record['managed'] ?? null)) {
            throw new RuntimeException('Invalid boilerplate.json record.');
        }
        return $record;
    }

    public static function inspect(string $projectDir): array
    {
        $dir = rtrim($projectDir, '/');
        $record = self::readRecord($dir);
        $unchanged = [];
        $modified = [];
        $missing = [];
        foreach ($record['managed'] as $rel => $expectedHash) {
            $full = $dir.'/'.$rel;
            if (!is_file($full)) {
                $missing[] = $rel;
            } elseif (hash_file('sha256', $full) === $expectedHash) {
                $unchanged[] = $rel;
            } else {
                $modified[] = $rel;
            }
        }
        sort($unchanged);
        sort($modified);
        sort($missing);

        return [
            'target' => $dir,
            'schema' => $record['schema'] ?? 1,
            'template' => $record['template'] ?? 'unknown',
            'framework' => $record['framework'] ?? [],
            'packages' => $record['packages'] ?? [],
            'groups' => $record['groups'],
            'preset' => $record['preset'] ?? null,
            'history' => $record['history'] ?? [],
            'has_baseline' => is_file($dir.'/.starter/baseline.json'),
            'files' => [
                'unchanged' => $unchanged,
                'modified' => $modified,
                'missing' => $missing,
            ],
            'clean' => $modified === [] && $missing === [],
        ];
    }

    public static function normalizeRequest(array $request, string $currentType): array
    {
        $normalized = $request;
        $action = $normalized['action'] ?? ($normalized['feature'] ?? ($normalized['add'] ?? null));
        unset($normalized['action'], $normalized['feature'], $normalized['add']);
        if (is_string($action)) {
            $slug = strtolower(trim($action));
            if (in_array($slug, ['api', 'add-api', 'add_api'], true)) {
                $normalized['type'] = $currentType === 'api' ? 'api' : 'combined';
            } elseif (in_array($slug, ['reverb', 'add-reverb', 'add_reverb'], true)) {
                $normalized['reverb'] = 'reverb';
            } elseif (in_array($slug, ['live-inbox', 'live_inbox'], true)) {
                $normalized['reverb'] = 'reverb';
                $normalized['notifications'] = 'live-inbox';
            } else {
                throw new RuntimeException("Unsupported feature change '$action'.");
            }
        }
        return $normalized;
    }

    public static function preview(string $projectDir, array $request, string $assetsDir): array
    {
        $dir = rtrim($projectDir, '/');
        $inspection = self::inspect($dir);
        $record = self::readRecord($dir);
        $stack = $record['groups']['Stack'];
        $currentType = (string) ($stack['type'] ?? 'web');
        $normalized = self::normalizeRequest($request, $currentType);

        // Route database, language, frontend, or data-isolation changes to migration planning.
        $migrationReasons = [];
        if (isset($normalized['language']) && $normalized['language'] !== ($stack['language'] ?? 'php')) {
            $migrationReasons[] = sprintf(
                "Language change (%s -> %s) requires a dedicated application rewrite and migration plan.",
                (string) ($stack['language'] ?? 'php'),
                (string) $normalized['language']
            );
        }
        if (isset($normalized['database']) && $normalized['database'] !== ($stack['database'] ?? 'pgsql')) {
            $migrationReasons[] = sprintf(
                "Database engine change (%s -> %s) requires schema conversion, data export/import and rollback planning.",
                (string) ($stack['database'] ?? 'pgsql'),
                (string) $normalized['database']
            );
        }
        if (isset($normalized['frontend']) && $normalized['frontend'] !== 'react') {
            $migrationReasons[] = "Frontend replacement requires UI migration planning to preserve existing screens.";
        }
        if (isset($normalized['data_isolation'])) {
            $migrationReasons[] = "Data isolation change requires tenant migration planning.";
        }
        if ($migrationReasons !== []) {
            return [
                'kind' => 'migration_plan',
                'has_changes' => true,
                'can_apply_in_place' => false,
                'requires_migration_plan' => true,
                'target' => $dir,
                'current' => [
                    'language' => $stack['language'] ?? 'php',
                    'database' => $stack['database'] ?? 'pgsql',
                    'type' => $currentType,
                ],
                'requested' => $normalized,
                'reasons' => $migrationReasons,
                'migration_plan' => [
                    'summary' => implode(' ', $migrationReasons),
                    'steps' => [
                        'Freeze schema writes or schedule a maintenance window and back up current data.',
                        'Provision and validate the target runtime/database driver in an isolated branch and preview stack.',
                        'Migrate schema and verify data integrity before switching traffic.',
                        'Keep existing database volumes, .env keys and application code intact until cutover verification passes.',
                    ],
                    'rollback' => [
                        'Restore traffic to the previous application build and original database connection.',
                        'Retain untouched data volumes and original boilerplate.json record.',
                    ],
                    'preserved' => ['Existing user files', '.env keys and secrets', 'Database data'],
                ],
                'approval' => null,
            ];
        }

        $mergedStack = [
            'name' => $stack['name'],
            'host' => $normalized['host'] ?? $stack['host'],
            'language' => $stack['language'],
            'type' => $normalized['type'] ?? $currentType,
            'server' => $stack['server'] ?? 'swoole',
            'database' => $stack['database'] ?? 'pgsql',
        ];
        foreach (['reverb', 'notifications', 'redis', 'queue'] as $optKey) {
            if (array_key_exists($optKey, $normalized)) {
                $mergedStack[$optKey] = $normalized[$optKey];
            } elseif (array_key_exists($optKey, $stack)) {
                $mergedStack[$optKey] = $stack[$optKey];
            }
        }
        $allowedKeys = ['name', 'host', 'language', 'type', 'server', 'database', 'reverb', 'notifications', 'redis', 'queue'];
        foreach ($normalized as $key => $value) {
            if (!in_array($key, $allowedKeys, true)) {
                throw new RuntimeException("Unsupported setting '$key'. Review the available PHP defaults.");
            }
        }

        $release = (string) ($record['framework']['release'] ?? ResolveProject::stable([]));
        $targetPlan = ResolveProject::review($mergedStack, $dir, $release, false);

        if ($targetPlan['groups'] === $record['groups']) {
            return [
                'kind' => 'no_op',
                'has_changes' => false,
                'can_apply_in_place' => false,
                'requires_migration_plan' => false,
                'target' => $dir,
                'groups_before' => $record['groups'],
                'groups_after' => $targetPlan['groups'],
                'dependencies' => ['add' => [], 'remove' => []],
                'files' => ['create' => [], 'update' => [], 'merge' => [], 'preserved' => $inspection['files']['modified']],
                'migrations' => [],
                'services' => [],
                'restarts' => [],
                'conflicts' => [],
                'approval' => null,
            ];
        }

        $addApi = $currentType === 'web' && $mergedStack['type'] === 'combined';
        $currentReverb = ($stack['reverb'] ?? 'off') === 'reverb';
        $targetReverb = ($targetPlan['groups']['Stack']['reverb'] ?? 'off') === 'reverb';
        $addReverb = !$currentReverb && $targetReverb;

        if ((!$addApi && !$addReverb) || ($currentType !== $mergedStack['type'] && !$addApi)) {
            throw new RuntimeException(
                "In-place feature changes currently support adding an API or Reverb to a PHP project ($currentType -> {$mergedStack['type']} is not supported in place)."
            );
        }

        $baseline = self::readBaseline($dir);
        $filesCreate = [];
        $filesUpdate = [];
        $filesMerge = [];
        $conflicts = [];
        $depsAdd = [];
        $migrations = [];
        $restarts = ['app (octane:reload)', 'worker', 'scheduler'];
        $verification = ['make quality', 'make test', 'make test-integration'];

        if ($addApi) {
            $depsAdd['laravel/sanctum'] = '^4.0';
            $depsAdd['dedoc/scramble'] = '^0.13';
            $migrations[] = '2026_01_01_000003_create_api_tokens';
            $verification[] = 'make test-api';

            $apiBase = rtrim($assetsDir, '/').'/templates/api';
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($apiBase, FilesystemIterator::SKIP_DOTS));
            $apiPaths = [];
            foreach ($iterator as $item) {
                $rel = substr($item->getPathname(), strlen($apiBase) + 1);
                $apiPaths[$rel] = (string) file_get_contents($item->getPathname());
            }
            ksort($apiPaths);
            foreach ($apiPaths as $rel => $content) {
                $full = $dir.'/'.$rel;
                if (!is_file($full)) {
                    $filesCreate[] = ['path' => $rel, 'content' => $content];
                } elseif ((string) file_get_contents($full) !== $content) {
                    $conflicts[] = [
                        'path' => $rel,
                        'reason' => "File '$rel' already exists locally with different content.",
                        'needed' => 'Review or remove the conflicting local file before adding the starter API layer.',
                    ];
                }
            }

            $bootOutcome = self::planBootstrapApp($dir, $record, $baseline, $addReverb);
            self::collectOutcome('bootstrap/app.php', $bootOutcome, $filesUpdate, $filesMerge, $conflicts);

            $userOutcome = self::planUserModel($dir, $record, $baseline);
            self::collectOutcome('app/Models/User.php', $userOutcome, $filesUpdate, $filesMerge, $conflicts);

            foreach (['resources/js/components/app-header.tsx', 'resources/js/components/app-sidebar.tsx'] as $navRel) {
                $navFull = $dir.'/'.$navRel;
                if (!is_file($navFull)) {
                    continue;
                }
                $navContent = (string) file_get_contents($navFull);
                if (!str_contains($navContent, 'https://laravel.com/docs/starter-kits#react')) {
                    continue;
                }
                $navUpdated = preg_replace(
                    "/title:\s*'Documentation',\s*\n(\s*)href:\s*'https:\/\/laravel\.com\/docs\/starter-kits#react',/",
                    "title: 'API Docs',\n$1href: '/docs/api',",
                    $navContent,
                    1
                );
                if (is_string($navUpdated) && $navUpdated !== $navContent) {
                    $filesUpdate[] = ['path' => $navRel, 'content' => $navUpdated];
                }
            }
        }

        if ($addReverb) {
            $depsAdd['laravel/reverb'] = '^1.0';
            $restarts[] = 'reverb';
            $verification[] = 'make test-reverb';

            $revBase = rtrim($assetsDir, '/').'/templates/reverb';
            if (is_dir($revBase)) {
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($revBase, FilesystemIterator::SKIP_DOTS));
                $revPaths = [];
                foreach ($iterator as $item) {
                    $rel = substr($item->getPathname(), strlen($revBase) + 1);
                    $revPaths[$rel] = (string) file_get_contents($item->getPathname());
                }
                ksort($revPaths);
                foreach ($revPaths as $rel => $content) {
                    $full = $dir.'/'.$rel;
                    if (!is_file($full)) {
                        $filesCreate[] = ['path' => $rel, 'content' => $content];
                    }
                }
            }

            if (!$addApi) {
                $bootOutcome = self::planBootstrapAppChannels($dir, $record, $baseline);
                self::collectOutcome('bootstrap/app.php', $bootOutcome, $filesUpdate, $filesMerge, $conflicts);
            }

            if (is_file($dir.'/compose.yaml')) {
                $compose = (string) file_get_contents($dir.'/compose.yaml');
                if (!str_contains($compose, "\n  reverb:") && str_contains($compose, "\nvolumes:\n")) {
                    $reverbBlock = "\n  reverb:\n    <<: *background\n    networks:\n      private: {}\n      edge:\n        aliases: [\"\${COMPOSE_PROJECT_NAME:?}-reverb\"]\n    command: [\"php\", \"artisan\", \"reverb:start\", \"--host=0.0.0.0\", \"--port=8080\"]\n";
                    $composeUpdated = str_replace("\nvolumes:\n", $reverbBlock."\nvolumes:\n", $compose);
                    $filesUpdate[] = ['path' => 'compose.yaml', 'content' => $composeUpdated];
                }
            }

            $inboxTemplate = rtrim($assetsDir, '/').'/templates/php/app/Notifications/InboxMessage.php';
            if (is_file($dir.'/app/Notifications/InboxMessage.php') && is_file($inboxTemplate)) {
                $currentInbox = (string) file_get_contents($dir.'/app/Notifications/InboxMessage.php');
                if (!str_contains($currentInbox, 'ShouldBroadcast')) {
                    $filesUpdate[] = ['path' => 'app/Notifications/InboxMessage.php', 'content' => (string) file_get_contents($inboxTemplate)];
                }
            }
        }

        if ($mergedStack['type'] !== 'api' && !in_array('make test-browser', $verification, true)) {
            $verification[] = 'make test-browser';
        }

        $actionName = $addApi && $addReverb ? 'add-api-reverb' : ($addReverb ? 'add-reverb' : 'add-api');
        $touchedPaths = array_merge(
            array_column($filesCreate, 'path'),
            array_column($filesUpdate, 'path'),
            array_column($filesMerge, 'path')
        );
        $preserved = array_values(array_diff($inspection['files']['modified'], $touchedPaths));

        $preview = [
            'kind' => 'in_place',
            'action' => $actionName,
            'has_changes' => true,
            'requires_migration_plan' => false,
            'can_apply_in_place' => $conflicts === [],
            'target' => $dir,
            'groups_before' => $record['groups'],
            'groups_after' => $targetPlan['groups'],
            'dependencies' => [
                'add' => $depsAdd,
                'remove' => [],
            ],
            'files' => [
                'create' => array_column($filesCreate, 'path'),
                'update' => array_column($filesUpdate, 'path'),
                'merge' => array_column($filesMerge, 'path'),
                'preserved' => $preserved,
            ],
            'migrations' => $migrations,
            'services' => [
                'Preserve existing database data, worker, scheduler, Caddy hostname and .env secrets',
            ],
            'restarts' => $restarts,
            'verification' => $verification,
            'conflicts' => $conflicts,
            'operations' => [
                'create' => $filesCreate,
                'update' => $filesUpdate,
                'merge' => $filesMerge,
            ],
        ];

        $preview['approval'] = $conflicts === []
            ? hash('sha256', json_encode([
                'target' => $dir,
                'action' => $actionName,
                'groups_after' => $targetPlan['groups'],
                'files' => $preview['files'],
                'dependencies' => $preview['dependencies'],
            ], JSON_THROW_ON_ERROR))
            : null;

        return $preview;
    }

    /**
     * @param array{
     *   no_branch?:bool,
     *   install_packages?:callable(string,array):array<string,string>,
     *   verify?:callable(string,array):bool
     * } $options
     */
    public static function apply(string $projectDir, array $request, string $approval, string $assetsDir, array $options = []): array
    {
        $dir = rtrim($projectDir, '/');
        $preview = self::preview($dir, $request, $assetsDir);
        if (!$preview['has_changes']) {
            return ['applied' => false, 'verified' => true, 'branch' => null, 'preview' => $preview, 'reason' => 'No changes needed.'];
        }
        if ($preview['requires_migration_plan'] ?? false) {
            throw new RuntimeException('This change requires a migration plan and cannot be applied automatically in place.');
        }
        if (!empty($preview['conflicts'])) {
            $paths = implode(', ', array_column($preview['conflicts'], 'path'));
            throw new RuntimeException("Resolve conflicts before applying changes: $paths");
        }
        if (!is_string($preview['approval'] ?? null) || !hash_equals($preview['approval'], $approval)) {
            throw new RuntimeException('Preview changed or approval token is invalid. Run preview again.');
        }

        $branch = null;
        if (empty($options['no_branch']) && self::isGitRepo($dir)) {
            $branch = self::checkoutReviewBranch($dir, 'starter/'.($preview['action'] ?? 'add-api'));
        }

        foreach ($preview['operations']['create'] as $item) {
            $path = $dir.'/'.$item['path'];
            if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true)) {
                throw new RuntimeException("Cannot create directory for {$item['path']}.");
            }
            self::write($path, $item['content']);
        }
        foreach (array_merge($preview['operations']['update'], $preview['operations']['merge']) as $item) {
            self::write($dir.'/'.$item['path'], $item['content']);
        }
        if (isset($preview['dependencies']['add']['laravel/reverb'])) {
            self::ensureReverbEnv($dir);
        }

        $addedPackages = [];
        if (isset($options['install_packages']) && is_callable($options['install_packages'])) {
            $addedPackages = (array) ($options['install_packages'])($dir, $preview['dependencies']['add']);
        } else {
            $addedPackages = self::updateManifestForTestOrLock($dir, $preview['dependencies']['add']);
        }

        $verified = true;
        if (isset($options['verify']) && is_callable($options['verify'])) {
            $verified = (bool) ($options['verify'])($dir, $preview);
        }

        if ($verified) {
            self::record($dir, $preview, $addedPackages, $branch);
        }

        return [
            'applied' => true,
            'verified' => $verified,
            'branch' => $branch,
            'preview' => $preview,
            'record_updated' => $verified,
        ];
    }

    public static function record(string $projectDir, array $preview, array $addedPackages = [], ?string $branch = null): array
    {
        $dir = rtrim($projectDir, '/');
        $record = self::readRecord($dir);
        $record['groups'] = $preview['groups_after'];

        if (is_file($dir.'/composer.lock')) {
            $lock = json_decode((string) file_get_contents($dir.'/composer.lock'), true);
            if (is_array($lock)) {
                $locked = array_column(array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []), 'version', 'name');
                foreach (array_keys($preview['dependencies']['add']) as $pkg) {
                    if (isset($locked[$pkg])) {
                        $record['packages'][$pkg] = $locked[$pkg];
                    }
                }
            }
        }
        foreach ($addedPackages as $pkg => $ver) {
            $record['packages'][$pkg] = $ver;
        }
        ksort($record['packages']);

        $touched = array_merge(
            $preview['files']['create'] ?? [],
            $preview['files']['update'] ?? [],
            $preview['files']['merge'] ?? []
        );
        foreach ($touched as $rel) {
            if (is_file($dir.'/'.$rel)) {
                $record['managed'][$rel] = hash_file('sha256', $dir.'/'.$rel);
            }
        }
        ksort($record['managed']);

        $history = is_array($record['history'] ?? null) ? $record['history'] : [];
        $summary = match ($preview['action'] ?? 'add-api') {
            'add-reverb' => 'Added Laravel Reverb WebSocket server and broadcasting',
            'add-api-reverb' => 'Added Sanctum API (/api/v1), Scramble docs, and Laravel Reverb',
            default => 'Added Sanctum API (/api/v1) and Scramble documentation',
        };
        $history[] = [
            'at' => gmdate('c'),
            'action' => (string) ($preview['action'] ?? 'add-api'),
            'from' => ['type' => $preview['groups_before']['Stack']['type'] ?? 'web'],
            'to' => ['type' => $preview['groups_after']['Stack']['type'] ?? 'combined'],
            'branch' => $branch,
            'summary' => $summary,
        ];
        $record['history'] = $history;

        self::write($dir.'/boilerplate.json', json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        self::writeBaseline($dir, $record);
        return $record;
    }

    public static function writeBaseline(string $dir, array $record): void
    {
        $files = [];
        foreach (array_keys($record['managed'] ?? []) as $rel) {
            $full = $dir.'/'.$rel;
            if (is_file($full)) {
                $files[$rel] = (string) file_get_contents($full);
            }
        }
        if (is_file($dir.'/bootstrap/app.php')) {
            $files['bootstrap/app.php'] = (string) file_get_contents($dir.'/bootstrap/app.php');
        }
        $baselineDir = $dir.'/.starter';
        if (!is_dir($baselineDir) && !mkdir($baselineDir, 0755, true)) {
            throw new RuntimeException('Cannot create .starter baseline directory.');
        }
        $payload = [
            'schema' => 1,
            'template' => $record['template'] ?? ResolveProject::VERSION,
            'files' => $files,
        ];
        self::write($baselineDir.'/baseline.json', json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    }

    /** @return array<string,string> */
    private static function readBaseline(string $dir): array
    {
        $file = $dir.'/.starter/baseline.json';
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data['files'] ?? null) ? $data['files'] : [];
    }

    private static function planBootstrapApp(string $dir, array $record, array $baseline, bool $withChannels = false): array
    {
        $rel = 'bootstrap/app.php';
        $full = $dir.'/'.$rel;
        if (!is_file($full)) {
            return ['status' => 'conflict', 'reason' => "Missing $rel.", 'needed' => "Register api: __DIR__.'/../routes/api.php' in ->withRouting()."];
        }
        $current = (string) file_get_contents($full);
        if (str_contains($current, "routes/api.php") && (!$withChannels || str_contains($current, "routes/channels.php"))) {
            return ['status' => 'unchanged'];
        }
        $unmodified = isset($record['managed'][$rel]) && hash('sha256', $current) === $record['managed'][$rel];
        $hasBaseline = isset($baseline[$rel]);
        $legacyStandardRouting = !$hasBaseline && !isset($record['managed'][$rel])
            && (bool) preg_match('/->withRouting\s*\(\s*web:\s*__DIR__\s*\.\s*[\'"]\/\.\.\/routes\/web\.php[\'"]\s*,/s', $current);
        if (!$unmodified && !$hasBaseline && !$legacyStandardRouting) {
            return [
                'status' => 'conflict',
                'reason' => "$rel was edited locally since v{$record['template']} generation without a saved text baseline.",
                'needed' => "Add `api: __DIR__.'/../routes/api.php',` inside `->withRouting(...)`.",
            ];
        }
        if (!preg_match('/->withRouting\s*\(/', $current)) {
            return [
                'status' => 'conflict',
                'reason' => "Could not locate `->withRouting(` in edited $rel.",
                'needed' => "Add `api: __DIR__.'/../routes/api.php',` inside routing configuration.",
            ];
        }
        $insert = '';
        if (!str_contains($current, "routes/api.php")) {
            if (preg_match('/->withRouting\s*\([^)]*\bapi\s*:/s', $current)) {
                return [
                    'status' => 'conflict',
                    'reason' => "$rel already defines a custom `api:` route entry.",
                    'needed' => "Point `api:` to `__DIR__.'/../routes/api.php'` or merge routes manually.",
                ];
            }
            $insert .= "\n        api: __DIR__.'/../routes/api.php',";
        }
        if ($withChannels && !str_contains($current, "routes/channels.php")) {
            $insert .= "\n        channels: __DIR__.'/../routes/channels.php',";
        }
        $updated = (string) preg_replace(
            '/->withRouting\s*\(/',
            "->withRouting($insert",
            $current,
            1
        );
        return [
            'status' => $unmodified ? 'update' : 'merge',
            'content' => $updated,
        ];
    }

    private static function planBootstrapAppChannels(string $dir, array $record, array $baseline): array
    {
        $rel = 'bootstrap/app.php';
        $full = $dir.'/'.$rel;
        if (!is_file($full)) {
            return ['status' => 'conflict', 'reason' => "Missing $rel.", 'needed' => "Register channels: __DIR__.'/../routes/channels.php' in ->withRouting()."];
        }
        $current = (string) file_get_contents($full);
        if (str_contains($current, "routes/channels.php")) {
            return ['status' => 'unchanged'];
        }
        $unmodified = isset($record['managed'][$rel]) && hash('sha256', $current) === $record['managed'][$rel];
        $hasBaseline = isset($baseline[$rel]);
        if (!$unmodified && !$hasBaseline && !preg_match('/->withRouting\s*\(/', $current)) {
            return [
                'status' => 'conflict',
                'reason' => "$rel was edited locally without a saved text baseline.",
                'needed' => "Add `channels: __DIR__.'/../routes/channels.php',` inside `->withRouting(...)`.",
            ];
        }
        $updated = (string) preg_replace(
            '/->withRouting\s*\(/',
            "->withRouting(\n        channels: __DIR__.'/../routes/channels.php',",
            $current,
            1
        );
        return ['status' => $unmodified ? 'update' : 'merge', 'content' => $updated];
    }

    private static function ensureReverbEnv(string $dir): void
    {
        $examplePath = $dir.'/.env.example';
        $envPath = $dir.'/.env';
        $appId = (string) random_int(100000, 999999);
        $appKey = bin2hex(random_bytes(16));
        $appSecret = bin2hex(random_bytes(24));
        $defaults = [
            'BROADCAST_CONNECTION' => 'reverb',
            'REVERB_APP_ID' => $appId,
            'REVERB_APP_KEY' => $appKey,
            'REVERB_APP_SECRET' => $appSecret,
            'REVERB_HOST' => 'reverb',
            'REVERB_PORT' => '8080',
            'REVERB_SCHEME' => 'http',
            'REVERB_SERVER_HOST' => '0.0.0.0',
            'REVERB_SERVER_PORT' => '8080',
            'VITE_REVERB_APP_KEY' => '"${REVERB_APP_KEY}"',
            'VITE_REVERB_HOST' => '"${STARTER_HOST}"',
            'VITE_REVERB_PORT' => '443',
            'VITE_REVERB_SCHEME' => 'https',
        ];
        foreach ([$examplePath => true, $envPath => false] as $file => $redactSecrets) {
            if (!is_file($file)) {
                continue;
            }
            $raw = (string) file_get_contents($file);
            foreach ($defaults as $k => $v) {
                $val = ($redactSecrets && in_array($k, ['REVERB_APP_ID', 'REVERB_APP_KEY', 'REVERB_APP_SECRET'], true)) ? '' : $v;
                if (!preg_match('/^'.preg_quote($k, '/').'=/m', $raw)) {
                    $raw = rtrim($raw, "\n")."\n$k=$val\n";
                }
            }
            self::write($file, $raw);
        }
    }

    private static function planUserModel(string $dir, array $record, array $baseline): array
    {
        $rel = 'app/Models/User.php';
        $full = $dir.'/'.$rel;
        if (!is_file($full)) {
            return ['status' => 'conflict', 'reason' => "Missing $rel.", 'needed' => 'Add Laravel\\Sanctum\\HasApiTokens to App\\Models\\User.'];
        }
        $current = (string) file_get_contents($full);
        $hasImport = str_contains($current, 'use Laravel\Sanctum\HasApiTokens;');
        $hasTrait = (bool) preg_match('/\buse\s+HasApiTokens\s*;/', $current);
        if ($hasImport && $hasTrait) {
            return ['status' => 'unchanged'];
        }

        $unmodified = isset($record['managed'][$rel]) && hash('sha256', $current) === $record['managed'][$rel];
        $hasBaseline = isset($baseline[$rel]);
        if (!$unmodified && !$hasBaseline) {
            return [
                'status' => 'conflict',
                'reason' => "$rel was edited locally since v{$record['template']} generation without a saved text baseline.",
                'needed' => 'Import `Laravel\Sanctum\HasApiTokens` and `use HasApiTokens;` inside `class User`.',
            ];
        }

        if ($hasBaseline && !$unmodified) {
            // Ensure the class body and namespace boundaries are still recognizable for a safe 3-way structural merge.
            if (!preg_match('/class\s+User\b[^{]*\{/', $current) || !str_contains($current, 'namespace App\\Models;')) {
                return [
                    'status' => 'conflict',
                    'reason' => "Edited $rel has structural changes in the class declaration.",
                    'needed' => 'Import `Laravel\Sanctum\HasApiTokens` and `use HasApiTokens;` inside `class User`.',
                ];
            }
        }

        $updated = $current;
        if (!$hasImport) {
            if (preg_match('/^use\s+[^;]+;\s*$/m', $updated)) {
                $updated = (string) preg_replace(
                    '/(^use\s+[^;]+;\s*$)(?![\s\S]*^use\s+[^;]+;\s*$)/m',
                    "$1\nuse Laravel\\Sanctum\\HasApiTokens;",
                    $updated,
                    1
                );
            } else {
                $updated = (string) preg_replace(
                    '/(namespace\s+App\\\\Models;)/',
                    "$1\n\nuse Laravel\\Sanctum\\HasApiTokens;",
                    $updated,
                    1
                );
            }
        }
        if (!$hasTrait) {
            $updated = (string) preg_replace(
                '/(class\s+User\b[^{]*\{\n)/',
                "$1    use HasApiTokens;\n\n",
                $updated,
                1,
                $count
            );
            if ($count !== 1) {
                return [
                    'status' => 'conflict',
                    'reason' => "Could not safely insert `use HasApiTokens;` into $rel.",
                    'needed' => 'Add `use HasApiTokens;` inside `class User`.',
                ];
            }
        }

        return [
            'status' => $unmodified ? 'update' : 'merge',
            'content' => $updated,
        ];
    }

    private static function collectOutcome(
        string $path,
        array $outcome,
        array &$updates,
        array &$merges,
        array &$conflicts
    ): void {
        if ($outcome['status'] === 'update') {
            $updates[] = ['path' => $path, 'content' => $outcome['content']];
        } elseif ($outcome['status'] === 'merge') {
            $merges[] = ['path' => $path, 'content' => $outcome['content']];
        } elseif ($outcome['status'] === 'conflict') {
            $conflicts[] = [
                'path' => $path,
                'reason' => $outcome['reason'],
                'needed' => $outcome['needed'],
            ];
        }
    }

    private static function updateManifestForTestOrLock(string $dir, array $add): array
    {
        $composerPath = $dir.'/composer.json';
        if (is_file($composerPath)) {
            $manifest = json_decode((string) file_get_contents($composerPath), true);
            if (is_array($manifest)) {
                foreach ($add as $pkg => $constraint) {
                    $manifest['require'][$pkg] = $constraint;
                }
                self::write($composerPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
            }
        }
        return [];
    }

    private static function isGitRepo(string $dir): bool
    {
        if (!is_dir($dir.'/.git')) {
            return false;
        }
        exec('git -C '.escapeshellarg($dir).' rev-parse --is-inside-work-tree 2>/dev/null', $out, $code);
        return $code === 0 && ($out[0] ?? '') === 'true';
    }

    private static function checkoutReviewBranch(string $dir, string $baseName): string
    {
        $current = trim((string) shell_exec('git -C '.escapeshellarg($dir).' symbolic-ref --short HEAD 2>/dev/null'));
        if (str_starts_with($current, $baseName)) {
            return $current;
        }
        $candidate = $baseName;
        $i = 2;
        while (true) {
            exec('git -C '.escapeshellarg($dir).' show-ref --verify --quiet '.escapeshellarg('refs/heads/'.$candidate).' 2>/dev/null', $out, $exists);
            if ($exists !== 0) {
                break;
            }
            $candidate = $baseName.'-'.$i;
            $i++;
        }
        exec('git -C '.escapeshellarg($dir).' checkout -b '.escapeshellarg($candidate).' 2>&1', $out, $code);
        if ($code !== 0) {
            throw new RuntimeException('Cannot create review branch '.$candidate.': '.implode(' ', $out));
        }
        return $candidate;
    }

    /**
     * Preview an on-demand boilerplate template update against the saved baseline and managed hashes.
     *
     * @param array<string,string> $newTemplates
     */
    public static function previewTemplateUpdate(string $projectDir, array $newTemplates, string $newTemplateVersion): array
    {
        $dir = rtrim($projectDir, '/');
        $record = self::readRecord($dir);
        $baseline = self::readBaseline($dir);

        $create = [];
        $update = [];
        $conflicts = [];
        foreach ($newTemplates as $rel => $newContent) {
            $full = $dir.'/'.$rel;
            if (!is_file($full)) {
                $create[] = ['path' => $rel, 'content' => $newContent];
                continue;
            }
            $current = (string) file_get_contents($full);
            if ($current === $newContent) {
                continue;
            }
            $unmodified = isset($record['managed'][$rel]) && hash('sha256', $current) === $record['managed'][$rel];
            if ($unmodified || (isset($baseline[$rel]) && $baseline[$rel] === $current)) {
                $update[] = ['path' => $rel, 'content' => $newContent];
            } else {
                $conflicts[] = [
                    'path' => $rel,
                    'reason' => "Local modifications in '$rel' overlap with template update to $newTemplateVersion.",
                ];
            }
        }

        return [
            'template_before' => $record['template'] ?? '0.2.0',
            'template_after' => $newTemplateVersion,
            'has_changes' => $create !== [] || $update !== [] || $conflicts !== [],
            'create' => $create,
            'update' => $update,
            'conflicts' => $conflicts,
        ];
    }

    public static function applyTemplateUpdate(string $projectDir, array $newTemplates, string $newTemplateVersion): array
    {
        $dir = rtrim($projectDir, '/');
        $preview = self::previewTemplateUpdate($dir, $newTemplates, $newTemplateVersion);
        if (!$preview['has_changes']) {
            return ['applied' => false, 'conflicts' => [], 'preview' => $preview];
        }

        $branch = self::isGitRepo($dir) ? self::checkoutReviewBranch($dir, 'starter/update-'.$newTemplateVersion) : null;
        $record = self::readRecord($dir);

        foreach (array_merge($preview['create'], $preview['update']) as $item) {
            $full = $dir.'/'.$item['path'];
            if (!is_dir(dirname($full)) && !mkdir(dirname($full), 0755, true)) {
                throw new RuntimeException("Cannot create directory for {$item['path']}.");
            }
            self::write($full, $item['content']);
            $record['managed'][$item['path']] = hash('sha256', $item['content']);
        }

        if ($preview['conflicts'] === []) {
            $record['template'] = $newTemplateVersion;
        }
        $history = is_array($record['history'] ?? null) ? $record['history'] : [];
        $history[] = [
            'at' => gmdate('c'),
            'action' => 'template-update',
            'branch' => $branch,
            'summary' => "Applied template update to $newTemplateVersion (conflicts: ".count($preview['conflicts']).')',
        ];
        $record['history'] = $history;
        ksort($record['managed']);
        self::write($dir.'/boilerplate.json', json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        self::writeBaseline($dir, $record);

        return [
            'applied' => true,
            'branch' => $branch,
            'conflicts' => $preview['conflicts'],
            'preview' => $preview,
        ];
    }

    private static function write(string $path, string $data): void
    {
        if (file_put_contents($path, $data) !== strlen($data)) {
            throw new RuntimeException("Cannot write $path.");
        }
    }
}
