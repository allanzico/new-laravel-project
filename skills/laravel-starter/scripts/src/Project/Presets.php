<?php
declare(strict_types=1);

final class Presets
{
    private const REUSABLE_KEYS = [
        'language', 'type', 'server', 'database', 'redis', 'queue', 'sessions',
        'reverb', 'notifications', 'draft_mode', 'recovery_mode',
    ];
    private const EXCLUDED_KEYS = [
        'name', 'host', 'target', 'laravel', 'beta', 'approval', 'preset',
        'APP_KEY', 'DB_PASSWORD', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY',
        'R2_ENDPOINT', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY', 'R2_BUCKET',
    ];

    public static function stateDir(?string $override = null): string
    {
        if ($override !== null && $override !== '') {
            return rtrim($override, '/');
        }
        $env = getenv('STARTER_STATE_DIR');
        if (is_string($env) && $env !== '') {
            return rtrim($env, '/');
        }
        $home = getenv('HOME');
        if (!is_string($home) || $home === '') {
            $home = sys_get_temp_dir();
        }
        return rtrim($home, '/').'/.local/share/laravel-starter';
    }

    public static function validateName(string $name): string
    {
        if (str_starts_with($name, 'team/')) {
            throw new RuntimeException('Shared team presets are planned. Configure a local preset or choose settings directly.');
        }
        if (!preg_match('/^[a-z][a-z0-9-]{0,46}[a-z0-9]$|^[a-z]$/D', $name)) {
            throw new RuntimeException('Use a lowercase preset name starting with a letter, up to 48 letters, digits or hyphens.');
        }
        return $name;
    }

    public static function path(string $name, ?string $stateDir = null): string
    {
        $valid = self::validateName($name);
        return self::stateDir($stateDir).'/presets/'.$valid.'.json';
    }

    public static function save(string $name, array $source, ?string $stateDir = null): array
    {
        $valid = self::validateName($name);
        $raw = $source['groups']['Stack'] ?? ($source['choices'] ?? $source);
        if (!is_array($raw)) {
            throw new RuntimeException('Preset source must be an object of preferences or a project record.');
        }

        $choices = [];
        foreach (self::REUSABLE_KEYS as $key) {
            if (array_key_exists($key, $raw) && $raw[$key] !== null && $raw[$key] !== '') {
                $choices[$key] = $raw[$key];
            }
        }
        foreach (self::EXCLUDED_KEYS as $forbidden) {
            unset($choices[$forbidden]);
        }

        ResolveProject::validateStackChoices($choices);

        $record = [
            'schema' => 1,
            'name' => $valid,
            'source' => 'local',
            'choices' => $choices,
            'updated_at' => gmdate('c'),
        ];

        $file = self::path($valid, $stateDir);
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            throw new RuntimeException('Cannot create local preset directory.');
        }
        $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($file, $json) !== strlen($json)) {
            throw new RuntimeException("Cannot write preset '$valid'.");
        }
        @chmod($file, 0600);
        return $record;
    }

    public static function load(string $name, ?string $stateDir = null): array
    {
        $valid = self::validateName($name);
        $file = self::path($valid, $stateDir);
        if (!is_file($file)) {
            throw new RuntimeException("Preset '$valid' was not found.");
        }
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_array($data['choices'] ?? null)) {
            throw new RuntimeException("Preset '$valid' is invalid.");
        }
        foreach (self::EXCLUDED_KEYS as $forbidden) {
            unset($data['choices'][$forbidden]);
        }
        return $data;
    }

    /** @return list<array<string,mixed>> */
    public static function list(?string $stateDir = null): array
    {
        $dir = self::stateDir($stateDir).'/presets';
        if (!is_dir($dir)) {
            return [];
        }
        $files = glob($dir.'/*.json') ?: [];
        sort($files);
        $items = [];
        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && isset($data['name'], $data['choices'])) {
                $items[] = [
                    'name' => $data['name'],
                    'source' => $data['source'] ?? 'local',
                    'choices' => $data['choices'],
                    'updated_at' => $data['updated_at'] ?? null,
                ];
            }
        }
        return $items;
    }

    public static function delete(string $name, ?string $stateDir = null): bool
    {
        $file = self::path($name, $stateDir);
        if (!is_file($file)) {
            return false;
        }
        return unlink($file);
    }

    /** @return array{input:array<string,mixed>,meta:?array<string,mixed>} */
    public static function resolve(array $input, ?string $stateDir = null): array
    {
        if (!isset($input['preset']) || $input['preset'] === '') {
            return ['input' => $input, 'meta' => null];
        }
        if (!is_string($input['preset'])) {
            throw new RuntimeException('Preset name must be a string.');
        }

        $preset = self::load($input['preset'], $stateDir);
        $presetChoices = $preset['choices'];
        $explicit = $input;
        unset($explicit['preset']);

        $merged = $presetChoices;
        $overridden = [];
        $applied = [];

        foreach ($explicit as $key => $value) {
            if (array_key_exists($key, $presetChoices) && $presetChoices[$key] !== $value) {
                $overridden[$key] = ['from' => $presetChoices[$key], 'to' => $value];
            }
            $merged[$key] = $value;
        }

        foreach ($presetChoices as $key => $value) {
            if (!array_key_exists($key, $explicit) || $explicit[$key] === $value) {
                $applied[$key] = $value;
            }
        }

        $skipped = [];
        $resolvedType = $merged['type'] ?? 'web';
        if ($resolvedType === 'api' && ($presetChoices['type'] ?? 'web') !== 'api') {
            $skipped = [
                'frontend' => 'Omitted React + Inertia, Tailwind and shadcn/ui for API-only target',
                'auth_web' => 'Omitted Fortify invitations, admin UI and browser sessions for API-only target',
                'browser_tests' => 'Omitted Playwright browser tests for API-only target',
            ];
        }

        return [
            'input' => $merged,
            'meta' => [
                'name' => $preset['name'],
                'source' => $preset['source'] ?? 'local',
                'applied' => $applied,
                'overridden' => $overridden,
                'skipped' => $skipped,
            ],
        ];
    }
}
