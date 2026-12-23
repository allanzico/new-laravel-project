<?php
declare(strict_types=1);

require_once __DIR__.'/src/Project/ResolveProject.php';
require_once __DIR__.'/src/Project/Presets.php';
require_once __DIR__.'/src/Project/Drafts.php';
require_once __DIR__.'/src/Project/ChangePlan.php';

try {
    $cmd = $argv[1] ?? '';
    $assets = dirname(__DIR__).'/assets';

    switch ($cmd) {
        case 'draft-step-ok':
            [, , $target, $step] = $argv;
            if (Drafts::findPath($target) !== null) {
                Drafts::markStepCompleted($target, $step);
            }
            break;

        case 'draft-step-fail':
            [, , $target, $step, $error, $fix, $uncertain, $attempts] = $argv + [null, '', '', '', '', '', '0', '1'];
            if (Drafts::findPath($target) !== null) {
                Drafts::markStepFailed($target, $step, $error, $fix, $uncertain === '1', (int) $attempts);
            }
            break;

        case 'draft-discard':
            [, , $target] = $argv;
            Drafts::discard($target);
            break;

        case 'apply-files':
            [, , $target, $requestRaw, $approval] = $argv;
            $request = json_decode($requestRaw, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($request)) {
                throw new RuntimeException('Request must be a JSON object.');
            }
            $result = ChangePlan::apply($target, $request, $approval, $assets, [
                'verify' => static fn (): bool => false, // Record updated only after runtime verification passes.
            ]);
            echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
            break;

        case 'record-applied':
            [, , $target, $requestRaw, $branch] = $argv + [null, '', '', '{}', ''];
            $request = json_decode($requestRaw, true, 16, JSON_THROW_ON_ERROR);
            if (!is_array($request)) {
                throw new RuntimeException('Request must be a JSON object.');
            }
            $preview = ChangePlan::preview($target, $request, $assets);
            $record = ChangePlan::record($target, $preview, [], $branch !== '' ? $branch : null);
            echo json_encode(['recorded' => true, 'template' => $record['template'], 'groups' => $record['groups']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
            break;

        default:
            throw new RuntimeException("Unknown change command '$cmd'.");
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
