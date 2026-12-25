<?php
declare(strict_types=1);

require_once $skill.'/scripts/src/Project/ResolveProject.php';
require_once $skill.'/scripts/src/Project/GenerateProject.php';
require_once $skill.'/scripts/src/Project/Presets.php';
require_once $skill.'/scripts/src/Project/Drafts.php';
require_once $skill.'/scripts/src/Project/ChangePlan.php';
require_once $skill.'/scripts/src/Console/ConfigureCommand.php';

function scaffoldWebApp(string $dir, string $release = '13.49.0'): void
{
    scaffold($dir, $release);
    mkdir($dir.'/bootstrap', 0755, true);
    mkdir($dir.'/app/Models', 0755, true);
    mkdir($dir.'/routes', 0755, true);
    mkdir($dir.'/app/Services', 0755, true);
    mkdir($dir.'/resources/js/pages', 0755, true);
    mkdir($dir.'/tests/browser', 0755, true);

    file_put_contents($dir.'/composer.json', json_encode([
        'name' => 'laravel/laravel',
        'require' => [
            'php' => '^8.4',
            'laravel/framework' => $release,
            'laravel/octane' => '^2.0',
            'league/flysystem-aws-s3-v3' => '^3.0',
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

    file_put_contents($dir.'/bootstrap/app.php', <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // web middleware
    })->create();
PHP
    );
}

test('Reuse preset preferences: Use my usual stack, but make this API only', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $state = $dir.'/state';
        $project = $dir.'/inventory';
        mkdir($project);

        Presets::save('usual', [
            'language' => 'php',
            'type' => 'web',
            'server' => 'swoole',
            'database' => 'pgsql',
            'name' => 'old-secret-project',
            'host' => 'old-secret.localhost',
            'APP_KEY' => 'base64:never-inherit-this',
            'DB_PASSWORD' => 'super-secret-password',
        ], $state);

        $saved = Presets::load('usual', $state);
        check(!isset($saved['choices']['name']) && !isset($saved['choices']['host']), 'Preset leaked identity');
        check(!isset($saved['choices']['APP_KEY']) && !isset($saved['choices']['DB_PASSWORD']), 'Preset leaked secrets');
        fails(fn () => Presets::load('team/usual', $state), 'team presets');

        $plan = ResolveProject::review([
            'name' => 'inventory',
            'preset' => 'usual',
            'type' => 'api',
        ], $project, '13.49.0', true, $state);

        check(array_keys($plan['groups']) === ['Stack','Features','Quality','Deploy','Operations'], 'Wrong groups');
        check($plan['groups']['Stack']['name'] === 'inventory', 'Wrong project name');
        check($plan['groups']['Stack']['host'] === 'inventory.localhost', 'Wrong project host');
        check($plan['groups']['Stack']['type'] === 'api', 'Explicit type did not override preset');
        check(!isset($plan['groups']['Stack']['frontend']), 'API-only kept frontend UI');
        check(isset($plan['groups']['Stack']['api']), 'API-only missing API stack');
        check(str_contains($plan['groups']['Features']['local'], 'Sanctum'), 'Features out of sync');
        check(!str_contains($plan['groups']['Features']['local'], 'Fortify'), 'Features kept Fortify');
        check(!str_contains($plan['groups']['Quality']['local'], 'Playwright'), 'Quality kept Playwright');
        check(str_contains($plan['groups']['Quality']['local'], 'HTTPS API tests'), 'Quality missing API tests');
        check(($plan['preset']['name'] ?? '') === 'usual', 'Missing preset source in review');
        check(($plan['preset']['overridden']['type']['from'] ?? '') === 'web', 'Missing preset override origin');
        check(($plan['preset']['overridden']['type']['to'] ?? '') === 'api', 'Missing preset override value');
        check(isset($plan['preset']['skipped']['frontend']), 'Missing omitted UI note');
        check(scandir($project) === ['.', '..'], 'Preset review wrote to workspace');

        // Generating from the preset must never inherit another project's secrets.
        $other = $dir.'/other';
        mkdir($other);
        $otherPlan = ResolveProject::review(['name' => 'other'], $other, '13.49.0', true, $state);
        scaffold($other);
        GenerateProject::configure($other, $otherPlan, $skill.'/assets');
        $otherEnv = parse_ini_file($other.'/.env', false, INI_SCANNER_RAW);

        scaffold($project);
        GenerateProject::configure($project, $plan, $skill.'/assets');
        $env = parse_ini_file($project.'/.env', false, INI_SCANNER_RAW);
        check($env['APP_KEY'] !== $otherEnv['APP_KEY'] && $env['APP_KEY'] !== 'base64:never-inherit-this', 'Inherited APP_KEY');
        check($env['DB_PASSWORD'] !== $otherEnv['DB_PASSWORD'] && $env['DB_PASSWORD'] !== 'super-secret-password', 'Inherited DB_PASSWORD');

        // Deleting a preset does not alter projects created from it.
        $beforeRecord = file_get_contents($project.'/boilerplate.json');
        check(Presets::delete('usual', $state) === true, 'Preset delete failed');
        check(Presets::list($state) === [], 'Preset still listed');
        check(file_get_contents($project.'/boilerplate.json') === $beforeRecord, 'Preset delete mutated project');
    });
});

test('Show my setup reads boilerplate.json and compares managed hashes without modifying files', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        scaffold($project);
        GenerateProject::configure($project, $plan, $skill.'/assets');
        GenerateProject::seal($project);

        $beforeRecord = file_get_contents($project.'/boilerplate.json');
        $clean = ChangePlan::inspect($project);
        check($clean['clean'] === true, 'Fresh project reported unexpected drift');
        check($clean['files']['modified'] === [] && $clean['files']['missing'] === [], 'Fresh project had diffs');
        check(array_keys($clean['groups']) === ['Stack','Features','Quality','Deploy','Operations'], 'Inspect missing five groups');

        // Simulate local developer edit and a removed managed file.
        file_put_contents($project.'/routes/web.php', "\n// custom developer route\n", FILE_APPEND);
        unlink($project.'/app/Services/Audit.php');

        $dirty = ChangePlan::inspect($project);
        check($dirty['clean'] === false, 'Expected drift after edit');
        check(in_array('routes/web.php', $dirty['files']['modified'], true), 'Modified file not detected');
        check(in_array('app/Services/Audit.php', $dirty['files']['missing'], true), 'Missing file not detected');
        check(file_get_contents($project.'/boilerplate.json') === $beforeRecord, 'Show my setup mutated boilerplate.json');
    });
});

test('Drafts support auto, manual, never modes, safe retries on image pull, uncertain migration stop, and resume preserving edits and keys', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $state = $dir.'/state';
        $project = $dir.'/acme';
        mkdir($project);

        // 1. Draft saving modes: never, manual, auto.
        check(Drafts::save(['name' => 'acme'], $project, ['draft_mode' => 'never'], $state) === null, 'never mode saved draft');
        check(Drafts::list($state) === [], 'never mode wrote draft file');

        check(Drafts::save(['name' => 'acme'], $project, ['draft_mode' => 'manual'], $state) === null, 'manual mode saved implicitly');
        check(Drafts::save(['name' => 'acme'], $project, ['draft_mode' => 'manual', 'explicit' => true], $state) !== null, 'manual explicit save failed');
        check(Drafts::discard('acme', $state) === true, 'discard failed');

        $saved = Drafts::save([
            'name' => 'acme',
            'type' => 'web',
            'APP_KEY' => 'base64:secret-should-strip',
            'DB_PASSWORD' => 'secret-pw',
            'beta' => true,
        ], $project, ['draft_mode' => 'auto'], $state);
        check($saved !== null, 'auto mode failed to save draft');
        $rawDraft = file_get_contents(Drafts::findPath('acme', $state));
        check(!str_contains($rawDraft, 'secret-should-strip') && !str_contains($rawDraft, 'secret-pw') && !str_contains($rawDraft, '"beta"'), 'Draft leaked secrets or beta consent');

        // 2. Safe temporary failure (image_pull) retries up to twice under retry mode, then succeeds.
        $attempts = 0;
        $outcome = Drafts::runStep('acme', 'image_pull', function () use (&$attempts) {
            $attempts++;
            if ($attempts < 3) {
                throw new RuntimeException('Temporary image pull timeout');
            }
            return 'pulled';
        }, ['retryable' => true, 'delays' => [0, 0]], $state);
        check($attempts === 3 && $outcome === 'pulled', 'Expected 2 retries for safe image pull');

        // Persistent image pull failure stops after 3 attempts and records failed_step.
        Drafts::save(['name' => 'acme-fail', 'recovery_mode' => 'retry'], $dir.'/acme-fail', [], $state);
        $failAttempts = 0;
        fails(function () use ($state, &$failAttempts) {
            Drafts::runStep('acme-fail', 'image_pull', function () use (&$failAttempts) {
                $failAttempts++;
                throw new RuntimeException('Registry unreachable with APP_KEY=base64:1234567890abcdef123456');
            }, ['retryable' => true, 'delays' => [0, 0]], $state);
        }, 'Registry unreachable');
        check($failAttempts === 3, 'Expected 3 attempts before pausing');
        $paused = Drafts::load('acme-fail', $state);
        check($paused['recovery']['failed_step'] === 'image_pull', 'Missing failed_step');
        check(!str_contains((string) $paused['recovery']['error'], '1234567890abcdef'), 'Diagnostic leaked secret');

        // Stop immediately mode performs 1 attempt only.
        Drafts::save(['name' => 'acme-stop', 'recovery_mode' => 'stop'], $dir.'/acme-stop', [], $state);
        $stopAttempts = 0;
        fails(function () use ($state, &$stopAttempts) {
            Drafts::runStep('acme-stop', 'image_pull', function () use (&$stopAttempts) {
                $stopAttempts++;
                throw new RuntimeException('Registry timeout');
            }, ['retryable' => true, 'delays' => [0, 0]], $state);
        }, 'Registry timeout');
        check($stopAttempts === 1, 'Stop mode should not retry');

        // 3. Uncertain migration: NEVER retries even under retry mode, and blocks auto-resume until cleared.
        $migrateAttempts = 0;
        fails(function () use ($state, &$migrateAttempts) {
            Drafts::runStep('acme', 'migrate', function () use (&$migrateAttempts) {
                $migrateAttempts++;
                throw new UncertainStepException('Connection dropped mid-migration');
            }, ['retryable' => true, 'uncertain_on_failure' => true, 'delays' => [0, 0]], $state);
        }, 'Connection dropped');
        check($migrateAttempts === 1, 'Uncertain migration must never auto-retry');

        // Simulate generated project with .env keys and a developer edit before resume.
        $plan = ResolveProject::review(['name' => 'acme'], $project, '13.49.0', true, $state);
        scaffold($project);
        GenerateProject::configure($project, $plan, $skill.'/assets');
        GenerateProject::seal($project);
        $envBefore = file_get_contents($project.'/.env');
        file_put_contents($project.'/routes/web.php', "\n// developer edit before resume\n", FILE_APPEND);

        $resumed = Drafts::resume('acme', '13.50.0', $state);
        check($resumed['preserve_keys'] === true && $resumed['preserve_env'] === true, 'Resume must preserve .env keys');
        check($resumed['auto_retry_allowed'] === false, 'Uncertain migration must block auto-retry');
        check(in_array('migrate', $resumed['uncertain_steps'], true), 'Missing uncertain step');
        check(($resumed['preserved_edits'][0]['path'] ?? '') === 'routes/web.php', 'Developer edit not tracked on resume');
        check(file_get_contents($project.'/.env') === $envBefore, 'Resume altered .env keys');

        // Attempting to re-run migrate without clearing throws immediately without executing callback.
        $replayed = false;
        fails(function () use ($state, &$replayed) {
            Drafts::runStep('acme', 'migrate', function () use (&$replayed) {
                $replayed = true;
            }, ['uncertain_on_failure' => true], $state);
        }, 'unknown outcome');
        check($replayed === false, 'Uncertain migration was re-executed');

        // Operator inspects and clears uncertain step; resume becomes unblocked while preserving edits and completed steps.
        Drafts::clearUncertain('acme', 'migrate', $state);
        $unblocked = Drafts::resume('acme', '13.50.0', $state);
        check($unblocked['auto_retry_allowed'] === true, 'Expected resume to unblock after clearing uncertain step');
        check(in_array('image_pull', $unblocked['completed_steps'], true), 'Completed step lost');
        check(Drafts::discard('acme', $state) === true && is_file($project.'/boilerplate.json'), 'Discard must not delete project files');
    });
});

test('Add an API previews changes on an edited web app, cancels cleanly, applies on review branch, updates record only after verification, and repeats empty', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        scaffoldWebApp($project);
        GenerateProject::configure($project, $plan, $skill.'/assets');
        GenerateProject::seal($project);

        // Initialize git repo and commit baseline.
        exec('git -C '.escapeshellarg($project).' init -b main && git -C '.escapeshellarg($project).' config user.email "test@example.test" && git -C '.escapeshellarg($project).' config user.name "Starter Test" && git -C '.escapeshellarg($project).' add -A && git -C '.escapeshellarg($project).' commit -m "initial" 2>&1', $gitOut, $gitCode);
        check($gitCode === 0, 'Git init failed: '.implode(' ', $gitOut));

        // Developer edits web route, UI screen, AND User.php.
        file_put_contents($project.'/routes/web.php', "\nRoute::get('/items', fn () => 'ok');\n", FILE_APPEND);
        file_put_contents($project.'/resources/js/pages/dashboard.tsx', "\n// custom screen edit\n", FILE_APPEND);
        $userCode = file_get_contents($project.'/app/Models/User.php');
        $userCode = str_replace("    protected function casts(): array\n", "    public function customNote(): string { return 'kept'; }\n\n    protected function casts(): array\n", $userCode);
        file_put_contents($project.'/app/Models/User.php', $userCode);

        $envBefore = file_get_contents($project.'/.env');
        $recordBefore = file_get_contents($project.'/boilerplate.json');

        // 1. Preview "Add an API" and verify cancellation leaves zero diff.
        $preview = ChangePlan::preview($project, ['feature' => 'api'], $skill.'/assets');
        check($preview['has_changes'] === true && $preview['can_apply_in_place'] === true, 'Expected valid Add an API preview');
        check(isset($preview['dependencies']['add']['laravel/sanctum']) && isset($preview['dependencies']['add']['dedoc/scramble']), 'Missing API dependencies in preview');
        check(in_array('routes/api.php', $preview['files']['create'], true), 'Missing routes/api.php in preview');
        check(in_array('app/Models/User.php', $preview['files']['merge'], true), 'Expected 3-way merge for edited User.php');
        check(in_array('routes/web.php', $preview['files']['preserved'], true), 'Expected edited routes/web.php in preserved list');
        check(in_array('2026_01_01_000003_create_api_tokens', $preview['migrations'], true), 'Missing migration in preview');
        check($preview['restarts'] !== [], 'Missing service restarts in preview');
        check(file_get_contents($project.'/boilerplate.json') === $recordBefore, 'Preview modified boilerplate.json');
        check(!is_file($project.'/routes/api.php'), 'Preview created routes/api.php');

        // 2. If verification fails during apply, boilerplate.json must NOT be updated.
        $failedApply = ChangePlan::apply($project, ['feature' => 'api'], $preview['approval'], $skill.'/assets', [
            'install_packages' => static fn (): array => ['laravel/sanctum' => 'v4.5.0', 'dedoc/scramble' => '0.13.55'],
            'verify' => static fn (): bool => false,
        ]);
        check($failedApply['applied'] === true && $failedApply['record_updated'] === false, 'Failed verification updated record');
        check(file_get_contents($project.'/boilerplate.json') === $recordBefore, 'Record changed despite failed verification');

        // 3. Successful verification on the review branch updates the record and preserves all edits & secrets.
        $currentBranch = trim((string) shell_exec('git -C '.escapeshellarg($project).' symbolic-ref --short HEAD'));
        check($currentBranch === 'starter/add-api', 'Expected review branch starter/add-api, got '.$currentBranch);

        // Re-preview after files were written -> apply remaining / record after verification.
        $preview2 = ChangePlan::preview($project, ['feature' => 'api'], $skill.'/assets');
        $applied = ChangePlan::apply($project, ['feature' => 'api'], $preview2['approval'], $skill.'/assets', [
            'install_packages' => static fn (): array => ['laravel/sanctum' => 'v4.5.0', 'dedoc/scramble' => '0.13.55'],
            'verify' => static fn (): bool => true,
        ]);
        check($applied['verified'] === true && $applied['record_updated'] === true, 'Verified apply did not update record');

        $mergedUser = file_get_contents($project.'/app/Models/User.php');
        check(str_contains($mergedUser, 'use Laravel\Sanctum\HasApiTokens;'), 'Missing Sanctum import after merge');
        check(str_contains($mergedUser, 'use HasApiTokens;'), 'Missing HasApiTokens trait after merge');
        check(str_contains($mergedUser, "public function customNote(): string { return 'kept'; }"), 'Lost developer edit in User.php');
        check(str_contains($mergedUser, 'TwoFactorAuthenticatable'), 'Lost web MFA trait');
        check(str_contains(file_get_contents($project.'/routes/web.php'), '/items'), 'Lost web route edit');
        check(str_contains(file_get_contents($project.'/resources/js/pages/dashboard.tsx'), 'custom screen edit'), 'Lost dashboard screen edit');
        check(file_get_contents($project.'/.env') === $envBefore, 'Apply altered .env secrets');

        // 4. Repeating the request yields an empty preview.
        $repeat = ChangePlan::preview($project, ['feature' => 'api'], $skill.'/assets');
        check($repeat['has_changes'] === false && $repeat['kind'] === 'no_op', 'Repeated Add an API was not empty');

        // 5. Inspection ("What changed?") works with boilerplate.json alone (no presets/history/checkout).
        $inspected = ChangePlan::inspect($project);
        check($inspected['groups']['Stack']['type'] === 'combined', 'Record did not update to combined');
        check(count($inspected['history']) === 1 && $inspected['history'][0]['action'] === 'add-api', 'Missing change history');

        // 6. Database and language changes route to migration planning and refuse in-place apply.
        $dbMigration = ChangePlan::preview($project, ['database' => 'mysql'], $skill.'/assets');
        check($dbMigration['kind'] === 'migration_plan' && $dbMigration['requires_migration_plan'] === true && $dbMigration['can_apply_in_place'] === false, 'Database change not routed to migration plan');
        $langMigration = ChangePlan::preview($project, ['language' => 'go'], $skill.'/assets');
        check($langMigration['kind'] === 'migration_plan' && $langMigration['requires_migration_plan'] === true && $langMigration['can_apply_in_place'] === false, 'Language change not routed to migration plan');
        fails(fn () => ChangePlan::apply($project, ['database' => 'mysql'], 'invalid', $skill.'/assets'), 'migration plan');
    });
});

test('Legacy v0.2.0 projects remain supported and surface explicit conflicts when edited files lack a baseline', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $project = $dir.'/legacy';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'legacy', 'type' => 'web'], $project, '13.49.0');
        scaffoldWebApp($project);
        GenerateProject::configure($project, $plan, $skill.'/assets');
        GenerateProject::seal($project);

        // Simulate an existing v0.2.0 project: no .starter/baseline.json, no history, template 0.2.0.
        unlink($project.'/.starter/baseline.json');
        rmdir($project.'/.starter');
        $record = json_decode(file_get_contents($project.'/boilerplate.json'), true);
        $record['template'] = '0.2.0';
        file_put_contents($project.'/boilerplate.json', json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        // Unedited User.php + edited unrelated file (web.php) works cleanly.
        file_put_contents($project.'/routes/web.php', "\n// legacy web edit\n", FILE_APPEND);
        $cleanPreview = ChangePlan::preview($project, ['feature' => 'api'], $skill.'/assets');
        check($cleanPreview['can_apply_in_place'] === true && $cleanPreview['conflicts'] === [], 'v0.2.0 with unedited User.php should preview cleanly');

        // Edited User.php without baseline surfaces an explicit conflict and refuses to overwrite.
        file_put_contents($project.'/app/Models/User.php', "\n// edited without baseline\n", FILE_APPEND);
        $conflictPreview = ChangePlan::preview($project, ['feature' => 'api'], $skill.'/assets');
        check($conflictPreview['can_apply_in_place'] === false, 'Expected conflict when v0.2.0 User.php was edited');
        check(($conflictPreview['conflicts'][0]['path'] ?? '') === 'app/Models/User.php', 'Missing conflict path');
        check($conflictPreview['approval'] === null, 'Conflicting preview must not issue approval');
    });
});

test('Portable installed skill inspects and previews a project without chat history, local presets, or source checkout', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        // Copy only skills/laravel-starter to an isolated directory outside the repo.
        $installed = $dir.'/installed-skill';
        exec('cp -R '.escapeshellarg($skill).' '.escapeshellarg($installed));
        $launch = $installed.'/scripts/launch';
        $emptyState = $dir.'/clean-assistant-state';
        mkdir($emptyState);

        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        scaffoldWebApp($project);
        GenerateProject::configure($project, $plan, $skill.'/assets');
        GenerateProject::seal($project);

        $envPrefix = 'STARTER_STATE_DIR='.escapeshellarg($emptyState).' ';
        exec($envPrefix.escapeshellarg($launch).' inspect '.escapeshellarg($project).' 2>&1', $inspectOut, $inspectCode);
        check($inspectCode === 0, 'Installed inspect failed: '.implode(' ', $inspectOut));
        $inspected = json_decode(implode("\n", $inspectOut), true, flags: JSON_THROW_ON_ERROR);
        check($inspected['groups']['Stack']['name'] === 'inventory' && $inspected['clean'] === true, 'Portable inspect mismatch');

        exec($envPrefix.escapeshellarg($launch).' change-preview '.escapeshellarg($project).' '.escapeshellarg('{"feature":"api"}').' 2>&1', $prevOut, $prevCode);
        check($prevCode === 0, 'Installed change-preview failed: '.implode(' ', $prevOut));
        $previewed = json_decode(implode("\n", $prevOut), true, flags: JSON_THROW_ON_ERROR);
        check($previewed['has_changes'] === true && $previewed['groups_after']['Stack']['type'] === 'combined', 'Portable preview mismatch');
    });
});

test('Add an API updates stock starter-kit Documentation links to /docs/api while preserving custom links', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $project = $dir.'/docslink';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'docslink', 'type' => 'web'], $project, '13.49.0');
        scaffoldWebApp($project);
        GenerateProject::configure($project, $plan, $skill.'/assets');
        GenerateProject::seal($project);
        if (!is_dir($project.'/resources/js/components')) {
            mkdir($project.'/resources/js/components', 0755, true);
        }
        file_put_contents($project.'/resources/js/components/app-header.tsx', "const items = [\n    {\n        title: 'Documentation',\n        href: 'https://laravel.com/docs/starter-kits#react',\n        icon: BookOpen,\n    },\n];\n");
        file_put_contents($project.'/resources/js/components/app-sidebar.tsx', "const items = [\n    {\n        title: 'Documentation',\n        href: 'https://custom.example.test/docs',\n        icon: BookOpen,\n    },\n];\n");

        $preview = ChangePlan::preview($project, ['feature' => 'api'], $skill.'/assets');
        check(in_array('resources/js/components/app-header.tsx', $preview['files']['update'], true), 'Stock app-header.tsx should update to /docs/api');
        check(!in_array('resources/js/components/app-sidebar.tsx', $preview['files']['update'], true), 'Customized app-sidebar.tsx must not be overwritten');

        $applied = ChangePlan::apply($project, ['feature' => 'api'], $preview['approval'], $skill.'/assets', [
            'no_branch' => true,
            'install_packages' => static fn () => ['laravel/sanctum' => '4.5.0', 'dedoc/scramble' => '0.13.55'],
            'verify' => static fn () => true,
        ]);
        check($applied['record_updated'] === true, 'Expected verified apply');
        $header = (string) file_get_contents($project.'/resources/js/components/app-header.tsx');
        $sidebar = (string) file_get_contents($project.'/resources/js/components/app-sidebar.tsx');
        check(str_contains($header, "href: '/docs/api'") && str_contains($header, "title: 'API Docs'"), 'Header link not updated');
        check(str_contains($sidebar, 'https://custom.example.test/docs'), 'Custom sidebar link changed');
    });
});

test('Live Reverb review, configuration, and in-place add-reverb preview/apply work end to end', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $project = $dir.'/liveapp';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'liveapp', 'notifications' => 'live-inbox'], $project, '13.49.0');
        check(($plan['groups']['Stack']['reverb'] ?? '') === 'reverb', 'live-inbox must enable reverb in Stack');

        scaffold($project);
        file_put_contents($project.'/composer.lock', json_encode(['packages' => array_merge(
            json_decode(file_get_contents($project.'/composer.lock'), true)['packages'],
            [['name' => 'laravel/reverb', 'version' => 'v1.15.0']]
        )]));
        mkdir($project.'/bootstrap', 0755, true);
        file_put_contents($project.'/bootstrap/app.php', "<?php\nreturn Application::configure()->withRouting(\n    web: __DIR__.'/../routes/web.php',\n)->create();\n");
        GenerateProject::configure($project, $plan, $skill.'/assets');
        check(is_file($project.'/routes/channels.php') && is_file($project.'/scripts/test-reverb.php'), 'Missing Reverb files');
        check(str_contains(file_get_contents($project.'/compose.yaml'), 'reverb:'), 'Missing reverb service in compose.yaml');
        $env = parse_ini_file($project.'/.env', false, INI_SCANNER_RAW);
        check(($env['BROADCAST_CONNECTION'] ?? '') === 'reverb' && !empty($env['REVERB_APP_KEY']), 'Missing Reverb .env keys');
    });

    scratch(function ($dir) use ($skill) {
        $project = $dir.'/webapp';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'webapp', 'type' => 'web'], $project, '13.49.0');
        scaffoldWebApp($project);
        GenerateProject::configure($project, $plan, $skill.'/assets');
        GenerateProject::seal($project);

        $preview = ChangePlan::preview($project, ['feature' => 'reverb'], $skill.'/assets');
        check($preview['has_changes'] === true && $preview['action'] === 'add-reverb', 'Expected add-reverb preview');
        check(isset($preview['dependencies']['add']['laravel/reverb']), 'Missing laravel/reverb dependency');
        check(in_array('scripts/test-reverb.php', $preview['files']['create'], true), 'Missing test-reverb.php');

        $applied = ChangePlan::apply($project, ['feature' => 'reverb'], $preview['approval'], $skill.'/assets', [
            'no_branch' => true,
            'install_packages' => static fn () => ['laravel/reverb' => 'v1.15.0'],
            'verify' => static fn () => true,
        ]);
        check($applied['record_updated'] === true, 'Reverb apply did not record update');
        $repeat = ChangePlan::preview($project, ['feature' => 'reverb'], $skill.'/assets');
        check($repeat['has_changes'] === false, 'Repeat add-reverb preview should be empty');
    });
});
