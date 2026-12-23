<?php
declare(strict_types=1);

require_once $skill.'/scripts/src/Project/ResolveProject.php';
require_once $skill.'/scripts/src/Project/GenerateProject.php';

test('M5 release rehearsal binding enforces policy, digest match, config match, and zero failed ordinary requests', function () use ($skill) {
    $bindPath = $skill.'/assets/templates/common/scripts/release/bind.php';
    $evalPath = $skill.'/assets/templates/common/scripts/security/evaluate.php';
    check(is_file($bindPath), 'Missing release/bind.php');
    require_once $evalPath;
    require_once $bindPath;

    scratch(function ($dir) use ($skill) {
        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        scaffold($project, '13.49.0');
        GenerateProject::configure($project, $plan, $skill.'/assets');

        $security = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'threshold' => 'high',
            'repo_report' => ['SchemaVersion' => 2, 'Results' => [['Target' => 'repo']]],
            'image_report' => ['SchemaVersion' => 2, 'Results' => [['Target' => 'image']]],
        ]);
        $digest1 = 'sha256:'.str_repeat('a', 64);
        $release = SecurityEvaluator::buildReleaseRecord($project, '1111111', 'inventory-release:1111111', $digest1, 'linux/arm64', $security);
        if (!is_dir($project.'/.starter')) {
            mkdir($project.'/.starter', 0755, true);
        }
        file_put_contents($project.'/.starter/release.json', json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        // Before rehearsal: balanced policy blocks promotion.
        $before = ReleaseRehearsal::canPromote($release, $digest1, $release['deploy'], 'balanced');
        check($before['allowed'] === false, 'Balanced policy must block promotion before rehearsal');

        // On-demand policy allows explicit promotion when security passed, even without rehearsal.
        $onDemand = ReleaseRehearsal::canPromote($release, $digest1, $release['deploy'], 'on-demand');
        check($onDemand['allowed'] === true, 'On-demand policy should allow security-passed release');

        // Failed rehearsal blocks promotion and records failure.
        $failedBound = ReleaseRehearsal::bind($project, [
            'digest' => $digest1,
            'policy' => 'balanced',
            'deployment_test' => ['passed' => false, 'failed_requests' => 2, 'expected_release' => '1111111', 'actual_release' => 'old'],
            'rollback_test' => ['passed' => true, 'failed_requests' => 0],
        ]);
        check($failedBound['rehearsal']['status'] === 'failed', 'Expected failed rehearsal status');
        check(ReleaseRehearsal::canPromote($failedBound, $digest1, $failedBound['deploy'], 'balanced')['allowed'] === false, 'Failed rehearsal must block promotion');

        // Passing deployment and rollback rehearsals with 0 failed ordinary HTTP requests unlocks promotion.
        $passedBound = ReleaseRehearsal::bind($project, [
            'digest' => $digest1,
            'policy' => 'balanced',
            'deployment_test' => ['passed' => true, 'failed_requests' => 0, 'sessions_preserved' => true, 'uploads_preserved' => true, 'old_assets_served' => true, 'slow_request_ok' => true, 'scheduler_duplicates' => 0],
            'rollback_test' => ['passed' => true, 'failed_requests' => 0, 'writes_preserved' => true],
        ]);
        check($passedBound['rehearsal']['status'] === 'passed', 'Expected passed rehearsal status');
        check(ReleaseRehearsal::canPromote($passedBound, $digest1, $passedBound['deploy'], 'balanced')['allowed'] === true, 'Passed rehearsal should allow promotion');

        // Digest mismatch or deployment config change invalidates promotion until re-rehearsed.
        $digest2 = 'sha256:'.str_repeat('b', 64);
        check(ReleaseRehearsal::canPromote($passedBound, $digest2, $passedBound['deploy'], 'balanced')['allowed'] === false, 'Mismatched digest must block promotion');
        $changedDeploy = ['type' => 'combined'] + $passedBound['deploy'];
        check(ReleaseRehearsal::canPromote($passedBound, $digest1, $changedDeploy, 'balanced')['allowed'] === false, 'Changed deploy config must block promotion');
    });
});

test('M5 preview resolver distinguishes make preview from RELEASE=<commit> and checks platform/provider parity', function () use ($skill) {
    $bindPath = $skill.'/assets/templates/common/scripts/release/bind.php';
    $evalPath = $skill.'/assets/templates/common/scripts/security/evaluate.php';
    require_once $evalPath;
    require_once $bindPath;

    scratch(function ($dir) use ($skill) {
        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        scaffold($project, '13.49.0');
        GenerateProject::configure($project, $plan, $skill.'/assets');

        $security = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'repo_report' => ['SchemaVersion' => 2, 'Results' => [['Target' => 'repo']]],
            'image_report' => ['SchemaVersion' => 2, 'Results' => [['Target' => 'image']]],
        ]);
        $digest = 'sha256:'.str_repeat('c', 64);
        $release = SecurityEvaluator::buildReleaseRecord($project, 'abcdef1', 'ghcr.io/acme/inventory:abcdef1', $digest, 'linux/amd64', $security);
        if (!is_dir($project.'/.starter')) {
            mkdir($project.'/.starter', 0755, true);
        }
        file_put_contents($project.'/.starter/release.json', json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        $localPreview = ReleaseRehearsal::resolvePreview($project, null, 'linux/arm64');
        check($localPreview['mode'] === 'local' && $localPreview['uses_recorded_digest'] === false, 'Default preview should build local release');
        check($localPreview['isolated']['mail'] === 'mailpit' && $localPreview['isolated']['storage_notice'] !== '', 'Preview must note local S3 substitute');

        $exactPreview = ReleaseRehearsal::resolvePreview($project, 'abcdef1', 'linux/amd64');
        check($exactPreview['mode'] === 'release' && $exactPreview['uses_recorded_digest'] === true, 'RELEASE preview must resolve recorded digest');
        check($exactPreview['digest'] === $digest && $exactPreview['platform_match'] === true, 'Digest/platform mismatch');

        fails(fn () => ReleaseRehearsal::resolvePreview($project, 'abcdef1', 'linux/arm64'), 'Platform mismatch');
        fails(fn () => ReleaseRehearsal::resolvePreview($project, '9999999', 'linux/amd64'), 'Release commit');
    });
});

test('M5 generated project ships preview.sh, release rehearsal scripts, rehearse.yml, and Makefile targets', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        scaffold($project, '13.49.0');
        GenerateProject::configure($project, $plan, $skill.'/assets');

        check(is_file($project.'/scripts/preview.sh'), 'Missing scripts/preview.sh');
        check(is_file($project.'/scripts/release/rehearse.sh'), 'Missing scripts/release/rehearse.sh');
        check(is_file($project.'/.github/workflows/rehearse.yml'), 'Missing rehearse.yml');
        $makefile = file_get_contents($project.'/Makefile');
        foreach (['preview', 'preview-down', 'test-deployment', 'test-rollback'] as $target) {
            check(str_contains($makefile, $target), "Makefile missing $target");
        }
    });
});
