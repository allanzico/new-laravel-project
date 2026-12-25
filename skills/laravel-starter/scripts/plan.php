<?php
declare(strict_types=1);

require_once __DIR__.'/src/Project/ResolveProject.php';
require_once __DIR__.'/src/Project/Presets.php';
require_once __DIR__.'/src/Project/Drafts.php';
require_once __DIR__.'/src/Project/ChangePlan.php';
require_once __DIR__.'/src/Console/ConfigureCommand.php';

try {
    $action = $argv[1] ?? '';
    $assets = __DIR__.'/assets';
    if (!is_dir($assets)) {
        $assets = dirname(__DIR__).'/assets';
    }

    if (in_array($action, ['review', 'validate', 'create'], true)) {
        [, $action, $target, $request] = $argv + [null, '', '', '{}'];
        $approval = $argv[4] ?? '';
        $input = json_decode($request, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($input)) {
            throw new RuntimeException('Request must be a JSON object.');
        }
        // The host launcher checks the actual destination even if this PHP runs inside Docker.
        ResolveProject::review($input, $target, '0.0.0', false);
        if ($action === 'validate') {
            echo "{\"valid\":true}\n";
            exit;
        }
        $plan = ResolveProject::review($input, $target, ResolveProject::latest((string) ($input['language'] ?? 'php')), false);
        if ($action === 'review') {
            Drafts::save($input, $target, [
                'draft_mode' => $input['draft_mode'] ?? Drafts::MODE_AUTO,
                'recovery_mode' => $input['recovery_mode'] ?? Drafts::RECOVERY_RETRY,
            ]);
        }
        if ($action === 'create') {
            ResolveProject::approve($plan, $approval);
            Drafts::save($input, $target, [
                'draft_mode' => $input['draft_mode'] ?? Drafts::MODE_AUTO,
                'recovery_mode' => $input['recovery_mode'] ?? Drafts::RECOVERY_RETRY,
            ]);
            echo $plan['groups']['Stack']['host']."\n";
        }
        echo json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
        exit;
    }

    $result = ConfigureCommand::handle($argv, $assets);
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
