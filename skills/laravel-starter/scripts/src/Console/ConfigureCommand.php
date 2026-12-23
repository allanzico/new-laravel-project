<?php
declare(strict_types=1);

require_once __DIR__.'/../Project/ResolveProject.php';
require_once __DIR__.'/../Project/Presets.php';
require_once __DIR__.'/../Project/Drafts.php';
require_once __DIR__.'/../Project/ChangePlan.php';

final class ConfigureCommand
{
    public static function handle(array $argv, string $assetsDir, ?string $stateDir = null): array
    {
        $action = $argv[1] ?? '';
        switch ($action) {
            case 'preset':
                return self::handlePreset(array_slice($argv, 2), $stateDir);

            case 'drafts':
                return ['drafts' => Drafts::list($stateDir)];

            case 'draft-save':
                $target = $argv[2] ?? '';
                $request = self::decodeJson($argv[3] ?? '{}');
                $saved = Drafts::save($request, $target, ['explicit' => true, 'draft_mode' => $request['draft_mode'] ?? Drafts::MODE_MANUAL], $stateDir);
                return ['saved' => $saved !== null, 'draft' => $saved];

            case 'resume':
                $targetOrName = $argv[2] ?? '';
                $version = $argv[3] ?? ResolveProject::latest();
                return Drafts::resume($targetOrName, $version, $stateDir);

            case 'discard':
            case 'restart':
                $targetOrName = $argv[2] ?? '';
                $removed = Drafts::discard($targetOrName, $stateDir);
                return ['discarded' => $removed, 'target_or_name' => $targetOrName];

            case 'clear-uncertain':
                $targetOrName = $argv[2] ?? '';
                $step = $argv[3] ?? 'migrate';
                return Drafts::clearUncertain($targetOrName, $step, $stateDir);

            case 'inspect':
            case 'config':
            case 'what-changed':
                $target = $argv[2] ?? '';
                return ChangePlan::inspect($target);

            case 'change-preview':
                $target = $argv[2] ?? '';
                $request = self::decodeJson($argv[3] ?? '{}');
                return ChangePlan::preview($target, $request, $assetsDir);

            default:
                throw new RuntimeException("Unknown configure command '$action'.");
        }
    }

    private static function handlePreset(array $args, ?string $stateDir): array
    {
        $sub = $args[0] ?? 'list';
        switch ($sub) {
            case 'list':
                return ['presets' => Presets::list($stateDir)];

            case 'show':
                $name = $args[1] ?? '';
                if ($name === '') {
                    throw new RuntimeException('Provide a preset name to inspect.');
                }
                return Presets::load($name, $stateDir);

            case 'delete':
                $name = $args[1] ?? '';
                if ($name === '') {
                    throw new RuntimeException('Provide a preset name to delete.');
                }
                return ['deleted' => Presets::delete($name, $stateDir), 'name' => $name];

            case 'save':
                $name = $args[1] ?? '';
                $sourceArg = $args[2] ?? '.';
                if ($name === '') {
                    throw new RuntimeException('Provide a preset name to save.');
                }
                if (is_file($sourceArg.'/boilerplate.json')) {
                    $source = ChangePlan::readRecord($sourceArg);
                } elseif (str_starts_with(trim($sourceArg), '{')) {
                    $source = self::decodeJson($sourceArg);
                } elseif (is_dir($sourceArg)) {
                    throw new RuntimeException("No boilerplate.json found in '$sourceArg'.");
                } else {
                    $source = self::decodeJson($sourceArg);
                }
                return Presets::save($name, $source, $stateDir);

            default:
                throw new RuntimeException("Use preset list, show, save or delete.");
        }
    }

    private static function decodeJson(string $raw): array
    {
        $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new RuntimeException('Request must be a JSON object.');
        }
        return $decoded;
    }
}
