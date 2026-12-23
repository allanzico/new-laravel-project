<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$skill = $root.'/skills/laravel-starter';
$counts = ['pass'=>0, 'fail'=>0, 'skip'=>0];

function check(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
function fails(callable $fn, string $part): void {
    try { $fn(); } catch (RuntimeException $error) {
        check(str_contains($error->getMessage(), $part), 'Unexpected failure: '.$error->getMessage());
        return;
    }
    throw new RuntimeException("Expected rejection for $part");
}
function test(string $title, callable $case): void {
    global $counts;
    try {
        $case();
        echo "PASS $title\n";
        $counts['pass']++;
    } catch (Throwable $e) {
        echo "FAIL $title — ".$e->getMessage()."\n";
        $counts['fail']++;
    }
}
foreach (glob(__DIR__.'/*Test.php') as $file) require $file;
$live = match ($argv[1] ?? null) {
    'M2' => ['Web','API','Combined'],
    'M3' => ['M3 presets, recovery and Add an API live check (make live MILESTONE=M3)', 'Codex', 'T3 Code / Codex', 'T3 Code / Claude'],
    'M4' => ['M4 release image build and Trivy scan (make live MILESTONE=M4)'],
    'M5' => ['M5 exact preview, zero-downtime deployment and rollback rehearsal (make live MILESTONE=M5)'],
    'M6', 'M7', 'M8' => ['Hosted VPS, external R2 buckets, and live alert providers (separate isolated test credentials required)'],
    'M9', 'M10' => ['Live Docker matrix across non-default PHP drivers, Go, Rust, and interactive client conversations'],
    default => ['Docker two-project test (make live)', 'Codex', 'T3 Code / Codex', 'T3 Code / Claude'],
};
foreach ($live as $name) {
    $counts['skip']++;
    echo "SKIP $name — separate live acceptance\n";
}
echo json_encode($counts)."\n";
exit((int) ($counts['fail'] > 0));
