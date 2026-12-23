<?php
declare(strict_types=1);

require_once $skill.'/scripts/src/Project/ResolveProject.php';
require_once $skill.'/scripts/src/Project/GenerateProject.php';

test('M4 security evaluator passes clean stable release, preserves lower-severity findings, and blocks negative cases', function () use ($skill) {
    $evalPath = $skill.'/assets/templates/common/scripts/security/evaluate.php';
    $schemaPath = $skill.'/assets/schema/release.schema.json';
    check(is_file($evalPath), 'Missing security evaluate.php');
    check(is_file($schemaPath), 'Missing release.schema.json');
    require_once $evalPath;

    scratch(function ($dir) use ($skill) {
        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        scaffold($project, '13.49.0');
        GenerateProject::configure($project, $plan, $skill.'/assets');
        GenerateProject::seal($project);

        $cleanReport = static fn (array $vulns = [], array $secrets = [], bool $complete = true): array => $complete ? [
            'SchemaVersion' => 2,
            'Results' => [
                [
                    'Target' => 'app',
                    'Vulnerabilities' => $vulns,
                    'Secrets' => $secrets,
                ],
            ],
        ] : ['SchemaVersion' => 2];

        // 1. Clean build with LOW and MEDIUM findings under default 'high' threshold:
        //    allowed to publish as pending rehearsal, and lower-severity findings preserved!
        $lowFinding = ['VulnerabilityID' => 'CVE-2026-0001', 'Severity' => 'LOW', 'PkgName' => 'openssl', 'Title' => 'Minor issue'];
        $medFinding = ['VulnerabilityID' => 'CVE-2026-0002', 'Severity' => 'MEDIUM', 'PkgName' => 'curl', 'Title' => 'Medium issue'];
        $pass = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'threshold' => 'high',
            'repo_report' => $cleanReport([$lowFinding]),
            'image_report' => $cleanReport([$medFinding]),
            'exceptions' => [],
            'now' => '2026-12-23T12:00:00Z',
        ]);
        check($pass['eligible_for_promotion'] === true && $pass['blocked'] === false, 'Clean build should pass');
        check($pass['framework_verified'] === true && $pass['scan_complete'] === true, 'Expected verified framework and complete scan');
        check(count($pass['preserved_findings']) === 2, 'Lower-severity findings must be preserved in report');

        // 2. High and Critical findings block promotion.
        $highFinding = ['VulnerabilityID' => 'CVE-2026-9001', 'Severity' => 'HIGH', 'PkgName' => 'libssl', 'Title' => 'High CVE'];
        $critFinding = ['VulnerabilityID' => 'CVE-2026-9002', 'Severity' => 'CRITICAL', 'PkgName' => 'zlib', 'Title' => 'Critical CVE'];
        $highBlocked = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'threshold' => 'high',
            'repo_report' => $cleanReport([]),
            'image_report' => $cleanReport([$lowFinding, $highFinding, $critFinding]),
            'exceptions' => [],
            'now' => '2026-12-23T12:00:00Z',
        ]);
        check($highBlocked['eligible_for_promotion'] === false && $highBlocked['blocked'] === true, 'High/Critical findings must block');
        check(count($highBlocked['blocking_findings']) === 2, 'Expected 2 blocking findings');
        check(count($highBlocked['preserved_findings']) === 1, 'Expected LOW finding preserved');

        // 3. Synthetic secret blocks promotion even with zero CVEs.
        $secretBlocked = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'threshold' => 'critical',
            'repo_report' => $cleanReport([], [['RuleID' => 'generic-api-key', 'Severity' => 'HIGH', 'Match' => 'REDACTED']]),
            'image_report' => $cleanReport([]),
            'exceptions' => [],
            'now' => '2026-12-23T12:00:00Z',
        ]);
        check($secretBlocked['eligible_for_promotion'] === false && count($secretBlocked['secret_findings']) === 1, 'Synthetic secret must block');

        // Also detect synthetic secret leaked in compiled frontend output.
        mkdir($project.'/public/build', 0755, true);
        $env = parse_ini_file($project.'/.env', false, INI_SCANNER_RAW);
        file_put_contents($project.'/public/build/app.js', 'console.log("'.$env['APP_KEY'].'");');
        $frontendSecretBlocked = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'threshold' => 'high',
            'repo_report' => $cleanReport([]),
            'image_report' => $cleanReport([]),
            'exceptions' => [],
            'now' => '2026-12-23T12:00:00Z',
        ]);
        check($frontendSecretBlocked['eligible_for_promotion'] === false, 'Leaked APP_KEY in frontend output must block');
        unlink($project.'/public/build/app.js');

        // 4. Expired exception blocks promotion.
        $expiredBlocked = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'threshold' => 'high',
            'repo_report' => $cleanReport([]),
            'image_report' => $cleanReport([$highFinding]),
            'exceptions' => [['id' => 'CVE-2026-9001', 'expires_at' => '2026-12-01T00:00:00Z', 'reason' => 'Old waiver']],
            'now' => '2026-12-23T12:00:00Z',
        ]);
        check($expiredBlocked['eligible_for_promotion'] === false && count($expiredBlocked['expired_exceptions']) === 1, 'Expired exception must block');

        // 5. Incomplete scan blocks promotion.
        $incompleteBlocked = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'threshold' => 'high',
            'repo_report' => $cleanReport([]),
            'image_report' => $cleanReport([], [], false),
            'exceptions' => [],
            'now' => '2026-12-23T12:00:00Z',
        ]);
        check($incompleteBlocked['eligible_for_promotion'] === false && $incompleteBlocked['scan_complete'] === false, 'Incomplete scan must block');

        // 6. Unverified/mismatched framework version blocks promotion.
        scaffold($project, '13.48.0');
        $frameworkBlocked = SecurityEvaluator::evaluate([
            'project_dir' => $project,
            'threshold' => 'high',
            'repo_report' => $cleanReport([]),
            'image_report' => $cleanReport([]),
            'exceptions' => [],
            'now' => '2026-12-23T12:00:00Z',
        ]);
        check($frameworkBlocked['eligible_for_promotion'] === false && $frameworkBlocked['framework_verified'] === false, 'Mismatched framework version must block');
    });
});

test('M4 generated project includes CI, Dependabot, release Dockerfile, and immutable release record awaiting rehearsal', function () use ($skill) {
    scratch(function ($dir) use ($skill) {
        $project = $dir.'/inventory';
        mkdir($project);
        $plan = ResolveProject::review(['name' => 'inventory', 'type' => 'web'], $project, '13.49.0');
        scaffold($project, '13.49.0');
        GenerateProject::configure($project, $plan, $skill.'/assets');

        $ci = file_get_contents($project.'/.github/workflows/ci.yml');
        $dependabot = file_get_contents($project.'/.github/dependabot.yml');
        $makefile = file_get_contents($project.'/Makefile');
        $dockerignore = file_get_contents($project.'/.dockerignore');
        check(str_contains($ci, 'pull_request:') && str_contains($ci, 'contents: read'), 'CI missing read-only PR checks');
        check(str_contains($ci, 'scripts/security/scan.sh') && str_contains($ci, 'ghcr.io'), 'CI missing security gate or GHCR publish');
        check(str_contains($dependabot, 'composer') && str_contains($dependabot, 'npm'), 'Dependabot missing ecosystems for web');
        check(str_contains($makefile, 'security'), 'Makefile missing security target');
        check(str_contains($dockerignore, '.env'), '.dockerignore must exclude .env');
        check(is_file($project.'/docker/release.Dockerfile'), 'Missing release.Dockerfile');

        // API-only project omits npm from Dependabot.
        $api = $dir.'/api-app';
        mkdir($api);
        $apiPlan = ResolveProject::review(['name' => 'api-app', 'type' => 'api'], $api, '13.49.0');
        scaffold($api, '13.49.0');
        GenerateProject::configure($api, $apiPlan, $skill.'/assets');
        check(!str_contains(file_get_contents($api.'/.github/dependabot.yml'), 'npm'), 'API-only Dependabot should omit npm');
    });
});
