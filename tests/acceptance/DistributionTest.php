<?php
declare(strict_types=1);

require_once $skill.'/scripts/src/Project/Language.php';
require_once $skill.'/scripts/src/Project/GenerateProject.php';
require_once $skill.'/scripts/src/Project/ChangePlan.php';
require_once $skill.'/scripts/src/Project/Drafts.php';

test('M10 Go and Rust select single official CLI flag, exclude PHP runtime/Octane/Horizon, and revalidate drafts', function () use ($skill) {
    foreach (['go', 'rust'] as $lang) {
        $flags = Language::cliFlags($lang, 'inventory', ['database' => 'pgsql', 'type' => 'web']);
        check(in_array('--'.$lang, $flags, true), "Missing --$lang flag");
        check(!in_array('--php', $flags, true) && !in_array('--react', $flags, true) && !in_array('--pest', $flags, true) && !in_array('--database=pgsql', $flags, true), "PHP flags leaked into $lang");

        $dockerfile = file_get_contents($skill."/assets/templates/$lang/docker/Dockerfile");
        $compose = file_get_contents($skill."/assets/templates/$lang/compose.yaml");
        check(!str_contains(strtolower($dockerfile.$compose), 'octane') && !str_contains(strtolower($dockerfile.$compose), 'horizon') && !str_contains(strtolower($dockerfile.$compose), 'php'), "$lang template must exclude PHP/Octane/Horizon");
    }
    $mongoFlags = Language::cliFlags('php', 'inventory', ['database' => 'mongodb', 'type' => 'web']);
    check(in_array('--database=pgsql', $mongoFlags, true), 'MongoDB PHP setup should scaffold base Laravel with --database=pgsql');

    // Switching a draft from PHP+Horizon+MongoDB to Go preserves compatible choices and drops PHP-only ones.
    $revalidated = Language::revalidateDraft([
        'name' => 'inventory',
        'host' => 'inventory.localhost',
        'language' => 'php',
        'type' => 'combined',
        'server' => 'frankenphp',
        'database' => 'mongodb',
        'queue' => 'horizon',
        'phpstan_level' => '8',
    ], 'go');
    check($revalidated['choices']['language'] === 'go', 'Language did not switch');
    check($revalidated['choices']['name'] === 'inventory' && $revalidated['choices']['type'] === 'combined', 'Compatible choices lost');
    check(!isset($revalidated['choices']['server']) && !isset($revalidated['choices']['phpstan_level']), 'PHP settings kept for Go');
    check($revalidated['choices']['queue'] === 'database' && $revalidated['choices']['database'] === 'pgsql', 'Incompatible queue/db not adjusted');
    check(isset($revalidated['dropped']['server']) && isset($revalidated['dropped']['queue']), 'Missing drop explanations');
});

test('M10 release eligibility enforces beta opt-in and blocks tampered beta promotion', function () {
    // Declining beta throws before writing files.
    fails(fn () => Language::resolveRelease('rust', ['0.9.0-beta.1'], false), 'beta');

    // Opting into beta marks local/CI only.
    $beta = Language::resolveRelease('rust', ['0.9.0-beta.1'], true);
    check($beta['channel'] === 'beta' && $beta['eligible_for_hosted_promotion'] === false, 'Beta must not be hosted eligible');

    // Tampering with release metadata cannot promote a beta build.
    $tampered = [
        'framework' => ['language' => 'rust', 'release' => '0.9.0-beta.1', 'channel' => 'stable'],
        'eligible_for_promotion' => true,
    ];
    check(Language::isHostedEligible($tampered) === false, 'Tampered beta metadata must never promote');
});

test('M10 Composer manifest, compatibility workflow, and boilerplate template updates work cleanly with conflict preservation', function () use ($skill, $root) {
    $composer = json_decode(file_get_contents($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
    check(in_array('bin/starter', $composer['bin'] ?? [], true), 'composer.json missing bin/starter');
    check(is_file($root.'/.github/workflows/compatibility.yml'), 'Missing weekly compatibility workflow');

    $dir = sys_get_temp_dir().'/starter-dist-'.bin2hex(random_bytes(6));
    mkdir($dir, 0700);
    try {
        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        file_put_contents($project.'/composer.lock', json_encode(['packages' => [
            ['name' => 'laravel/framework', 'version' => 'v13.49.0'],
            ['name' => 'laravel/octane', 'version' => 'v2.17.1'],
            ['name' => 'league/flysystem-aws-s3-v3', 'version' => '3.0.0'],
            ['name' => 'laravel/fortify', 'version' => '1.45.0'],
            ['name' => 'inertiajs/inertia-laravel', 'version' => '3.0.0'],
            ['name' => 'pestphp/pest', 'version' => '4.0.0'],
            ['name' => 'larastan/larastan', 'version' => '3.0.0'],
        ]]));
        file_put_contents($project.'/.gitignore', "/.env\n");
        GenerateProject::configure($project, $plan, $skill.'/assets');
        GenerateProject::seal($project);

        // Modify compose.yaml locally to simulate a conflicting edit, leave Makefile untouched.
        file_put_contents($project.'/compose.yaml', "\n# custom local edit\n", FILE_APPEND);
        $newTemplates = [
            'Makefile' => file_get_contents($project.'/Makefile')."\n# template fix\n",
            'compose.yaml' => file_get_contents($skill.'/assets/templates/common/compose.yaml')."\n# upstream template fix\n",
        ];

        $preview = ChangePlan::previewTemplateUpdate($project, $newTemplates, '1.0.0');
        check($preview['has_changes'] === true, 'Expected template update changes');
        check(count($preview['update']) === 1 && $preview['update'][0]['path'] === 'Makefile', 'Clean Makefile should update');
        check(count($preview['conflicts']) === 1 && $preview['conflicts'][0]['path'] === 'compose.yaml', 'Edited compose.yaml should conflict');

        $applied = ChangePlan::applyTemplateUpdate($project, $newTemplates, '1.0.0');
        check($applied['applied'] === true, 'Clean template changes should apply');
        check(str_contains(file_get_contents($project.'/compose.yaml'), '# custom local edit'), 'Conflicting local edit was overwritten');
        check(str_contains(file_get_contents($project.'/Makefile'), '# template fix'), 'Makefile update did not apply');

        // After resolving compose.yaml and updating to the clean template, repeating preview is empty.
        $cleanRepeat = ChangePlan::previewTemplateUpdate($project, ['Makefile' => $newTemplates['Makefile']], '1.0.0');
        check($cleanRepeat['has_changes'] === false, 'Second preview on clean files should be empty');
    } finally {
        $items = new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($items, RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname());
            else unlink($item->getPathname());
        }
        rmdir($dir);
    }
});
