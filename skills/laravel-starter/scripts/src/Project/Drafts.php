<?php
declare(strict_types=1);

require_once __DIR__.'/Presets.php';

final class Drafts
{
    public const MODE_AUTO = 'auto';
    public const MODE_MANUAL = 'manual';
    public const MODE_NEVER = 'never';

    public const RECOVERY_RETRY = 'retry';
    public const RECOVERY_STOP = 'stop';

    private const SECRET_KEYS = [
        'APP_KEY', 'DB_PASSWORD', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY',
        'R2_ENDPOINT', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY', 'R2_BUCKET',
        'password', 'token', 'secret', 'beta',
    ];

    private const CHOICE_KEYS = [
        'name', 'host', 'language', 'type', 'server', 'database',
        'preset', 'draft_mode', 'recovery_mode',
    ];

    public static function validateMode(string $mode): string
    {
        if (!in_array($mode, [self::MODE_AUTO, self::MODE_MANUAL, self::MODE_NEVER], true)) {
            throw new RuntimeException('Draft mode must be auto, manual or never.');
        }
        return $mode;
    }

    public static function validateRecoveryMode(string $mode): string
    {
        if (!in_array($mode, [self::RECOVERY_RETRY, self::RECOVERY_STOP], true)) {
            throw new RuntimeException('Recovery mode must be retry or stop.');
        }
        return $mode;
    }

    public static function key(string $name, string $target): string
    {
        $slug = preg_replace('/[^a-z0-9-]+/', '-', strtolower($name)) ?: 'project';
        $slug = trim($slug, '-') ?: 'project';
        return substr($slug, 0, 32).'-'.substr(hash('sha256', $target), 0, 12);
    }

    private static function draftsDir(?string $stateDir = null): string
    {
        return Presets::stateDir($stateDir).'/drafts';
    }

    public static function findPath(string $nameOrTarget, ?string $stateDir = null): ?string
    {
        $dir = self::draftsDir($stateDir);
        if (!is_dir($dir)) {
            return null;
        }
        $files = glob($dir.'/*.json') ?: [];
        sort($files);
        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            if (($data['target'] ?? null) === $nameOrTarget || ($data['name'] ?? null) === $nameOrTarget) {
                return $file;
            }
        }
        return null;
    }

    public static function sanitizeChoices(array $input): array
    {
        $choices = [];
        foreach (self::CHOICE_KEYS as $key) {
            if (array_key_exists($key, $input) && $input[$key] !== null && $input[$key] !== '') {
                $choices[$key] = $input[$key];
            }
        }
        foreach (self::SECRET_KEYS as $secret) {
            unset($choices[$secret]);
        }
        return $choices;
    }

    public static function sanitizeText(string $message, ?string $target = null): string
    {
        $patterns = [
            '/(APP_KEY|DB_PASSWORD|AWS_ACCESS_KEY_ID|AWS_SECRET_ACCESS_KEY|R2_ACCESS_KEY_ID|R2_SECRET_ACCESS_KEY)=([^\s]+)/i' => '$1=[REDACTED]',
            '/(base64:[A-Za-z0-9+\/=]{16,})/' => '[REDACTED]',
        ];
        $clean = $message;
        foreach ($patterns as $pattern => $replacement) {
            $clean = (string) preg_replace($pattern, $replacement, $clean);
        }
        if ($target !== null && is_file($target.'/.env')) {
            $env = @parse_ini_file($target.'/.env', false, INI_SCANNER_RAW);
            if (is_array($env)) {
                foreach (['APP_KEY', 'DB_PASSWORD', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'R2_ACCESS_KEY_ID', 'R2_SECRET_ACCESS_KEY'] as $key) {
                    $val = $env[$key] ?? '';
                    if (is_string($val) && strlen($val) >= 6) {
                        $clean = str_replace($val, '[REDACTED]', $clean);
                    }
                }
            }
        }
        return $clean;
    }

    public static function save(array $input, string $target, array $options = [], ?string $stateDir = null): ?array
    {
        $mode = self::validateMode((string) ($options['draft_mode'] ?? $input['draft_mode'] ?? self::MODE_AUTO));
        $explicit = (bool) ($options['explicit'] ?? false);
        if ($mode === self::MODE_NEVER) {
            return null;
        }
        if ($mode === self::MODE_MANUAL && !$explicit) {
            return null;
        }

        $choices = self::sanitizeChoices($input);
        $name = (string) ($choices['name'] ?? strtolower(basename($target)));
        $recoveryMode = self::validateRecoveryMode((string) ($options['recovery_mode'] ?? $choices['recovery_mode'] ?? self::RECOVERY_RETRY));

        $existingPath = self::findPath($target, $stateDir) ?? self::findPath($name, $stateDir);
        $existing = ($existingPath !== null && is_file($existingPath))
            ? json_decode((string) file_get_contents($existingPath), true)
            : [];
        if (!is_array($existing)) {
            $existing = [];
        }

        $recovery = is_array($existing['recovery'] ?? null) ? $existing['recovery'] : [
            'mode' => $recoveryMode,
            'completed_steps' => [],
            'failed_step' => null,
            'uncertain_steps' => [],
            'attempts' => [],
            'error' => null,
            'suggested_fix' => null,
        ];
        $recovery['mode'] = $recoveryMode;

        $record = [
            'schema' => 1,
            'name' => $name,
            'target' => $target,
            'draft_mode' => $mode,
            'choices' => $choices,
            'recovery' => $recovery,
            'updated_at' => gmdate('c'),
        ];

        $file = $existingPath ?? (self::draftsDir($stateDir).'/'.self::key($name, $target).'.json');
        self::writeRecord($file, $record);
        return $record;
    }

    /** @return list<array<string,mixed>> */
    public static function list(?string $stateDir = null): array
    {
        $dir = self::draftsDir($stateDir);
        if (!is_dir($dir)) {
            return [];
        }
        $files = glob($dir.'/*.json') ?: [];
        sort($files);
        $items = [];
        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data) && isset($data['name'], $data['target'])) {
                $items[] = $data;
            }
        }
        return $items;
    }

    public static function load(string $nameOrTarget, ?string $stateDir = null): array
    {
        $file = self::findPath($nameOrTarget, $stateDir);
        if ($file === null || !is_file($file)) {
            throw new RuntimeException("No saved draft for '$nameOrTarget'.");
        }
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_array($data['choices'] ?? null)) {
            throw new RuntimeException("Draft for '$nameOrTarget' is corrupted.");
        }
        return $data;
    }

    public static function discard(string $nameOrTarget, ?string $stateDir = null): bool
    {
        $file = self::findPath($nameOrTarget, $stateDir);
        if ($file === null || !is_file($file)) {
            return false;
        }
        return unlink($file);
    }

    public static function markStepCompleted(string $nameOrTarget, string $step, ?string $stateDir = null): array
    {
        $file = self::findPath($nameOrTarget, $stateDir);
        if ($file === null) {
            throw new RuntimeException("No saved draft for '$nameOrTarget'.");
        }
        $record = self::load($nameOrTarget, $stateDir);
        $completed = $record['recovery']['completed_steps'] ?? [];
        if (!in_array($step, $completed, true)) {
            $completed[] = $step;
        }
        $record['recovery']['completed_steps'] = $completed;
        if (($record['recovery']['failed_step'] ?? null) === $step) {
            $record['recovery']['failed_step'] = null;
            $record['recovery']['error'] = null;
            $record['recovery']['suggested_fix'] = null;
        }
        $record['updated_at'] = gmdate('c');
        self::writeRecord($file, $record);
        return $record;
    }

    public static function markStepFailed(
        string $nameOrTarget,
        string $step,
        string $error,
        string $suggestedFix = '',
        bool $uncertain = false,
        int $attempts = 1,
        ?string $stateDir = null
    ): array {
        $file = self::findPath($nameOrTarget, $stateDir);
        if ($file === null) {
            throw new RuntimeException("No saved draft for '$nameOrTarget'.");
        }
        $record = self::load($nameOrTarget, $stateDir);
        $target = (string) ($record['target'] ?? '');
        $record['recovery']['failed_step'] = $step;
        $record['recovery']['error'] = self::sanitizeText($error, $target);
        $record['recovery']['suggested_fix'] = $suggestedFix !== '' ? $suggestedFix : null;
        $record['recovery']['attempts'][$step] = $attempts;
        if ($uncertain) {
            $uncertainSteps = $record['recovery']['uncertain_steps'] ?? [];
            if (!in_array($step, $uncertainSteps, true)) {
                $uncertainSteps[] = $step;
            }
            $record['recovery']['uncertain_steps'] = $uncertainSteps;
        }
        $record['updated_at'] = gmdate('c');
        self::writeRecord($file, $record);
        return $record;
    }

    public static function clearUncertain(string $nameOrTarget, string $step, ?string $stateDir = null): array
    {
        $file = self::findPath($nameOrTarget, $stateDir);
        if ($file === null) {
            throw new RuntimeException("No saved draft for '$nameOrTarget'.");
        }
        $record = self::load($nameOrTarget, $stateDir);
        $record['recovery']['uncertain_steps'] = array_values(array_filter(
            $record['recovery']['uncertain_steps'] ?? [],
            static fn ($s) => $s !== $step
        ));
        if (($record['recovery']['failed_step'] ?? null) === $step) {
            $record['recovery']['failed_step'] = null;
            $record['recovery']['error'] = null;
            $record['recovery']['suggested_fix'] = null;
        }
        $record['updated_at'] = gmdate('c');
        self::writeRecord($file, $record);
        return $record;
    }

    /**
     * Execute a generation/startup step under the selected recovery policy.
     * Safe temporary failures retry up to twice under 'retry' mode.
     * Uncertain steps (e.g. migrations with unknown outcome) NEVER retry automatically.
     *
     * @param array{retryable?:bool,uncertain_on_failure?:bool,delays?:list<int>,suggested_fix?:string} $policy
     */
    public static function runStep(string $nameOrTarget, string $step, callable $fn, array $policy = [], ?string $stateDir = null): mixed
    {
        $record = self::load($nameOrTarget, $stateDir);
        $recovery = $record['recovery'] ?? [];
        $uncertainSteps = $recovery['uncertain_steps'] ?? [];
        if (in_array($step, $uncertainSteps, true)) {
            throw new RuntimeException(
                "Step '$step' previously ended with an unknown outcome and cannot be automatically repeated. "
                ."Inspect the database/container state first, then confirm clearing '$step' before resuming."
            );
        }
        if (in_array($step, $recovery['completed_steps'] ?? [], true)) {
            return ['skipped' => true, 'step' => $step];
        }

        $mode = (string) ($recovery['mode'] ?? self::RECOVERY_RETRY);
        $retryable = (bool) ($policy['retryable'] ?? false);
        $uncertainOnFailure = (bool) ($policy['uncertain_on_failure'] ?? false);
        $delays = $policy['delays'] ?? [1, 2];
        $maxRetries = ($mode === self::RECOVERY_RETRY && $retryable && !$uncertainOnFailure) ? 2 : 0;

        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $result = $fn($attempt);
                self::markStepCompleted($nameOrTarget, $step, $stateDir);
                return $result;
            } catch (Throwable $e) {
                $isUncertain = $uncertainOnFailure || ($e instanceof UncertainStepException);
                if ($isUncertain || $attempt > $maxRetries) {
                    $fix = (string) ($policy['suggested_fix'] ?? '');
                    if ($isUncertain && $fix === '') {
                        $fix = "Inspect '$step' state (for migrations run `php artisan migrate:status`) before resuming.";
                    }
                    self::markStepFailed($nameOrTarget, $step, $e->getMessage(), $fix, $isUncertain, $attempt, $stateDir);
                    throw new RuntimeException(self::sanitizeText($e->getMessage(), (string) ($record['target'] ?? '')), 0, $e);
                }
                $delay = (int) ($delays[$attempt - 1] ?? 1);
                if ($delay > 0) {
                    sleep($delay);
                }
            }
        }
    }

    public static function resume(string $nameOrTarget, string $latestVersion, ?string $stateDir = null): array
    {
        $record = self::load($nameOrTarget, $stateDir);
        $target = (string) $record['target'];
        $choices = $record['choices'];
        $recovery = $record['recovery'] ?? [];
        $conflicts = [];
        $preservedEdits = [];
        $existingFiles = is_dir($target) && (scandir($target) !== ['.', '..']);
        $hasEnv = is_file($target.'/.env');
        $hasRecord = is_file($target.'/boilerplate.json');

        $completed = $recovery['completed_steps'] ?? [];
        if ($hasRecord && !in_array('generate_files', $completed, true)) {
            $completed[] = 'generate_files';
        }
        if ($hasEnv && !in_array('create_env', $completed, true)) {
            $completed[] = 'create_env';
        }

        if ($hasRecord) {
            $projectRecord = json_decode((string) file_get_contents($target.'/boilerplate.json'), true);
            if (is_array($projectRecord) && is_array($projectRecord['managed'] ?? null)) {
                foreach ($projectRecord['managed'] as $rel => $hash) {
                    $path = $target.'/'.$rel;
                    if (!is_file($path)) {
                        $preservedEdits[] = ['path' => $rel, 'status' => 'missing'];
                    } elseif (hash_file('sha256', $path) !== $hash) {
                        $preservedEdits[] = ['path' => $rel, 'status' => 'modified'];
                    }
                }
            }
        }

        $uncertain = $recovery['uncertain_steps'] ?? [];
        $blockedByUncertain = $uncertain !== [];
        if ($blockedByUncertain) {
            $conflicts[] = 'Uncertain step(s) require inspection before resuming: '.implode(', ', $uncertain);
        }

        $review = null;
        try {
            $review = ResolveProject::review($choices, $target, $latestVersion, !$existingFiles, $stateDir);
        } catch (Throwable $e) {
            $conflicts[] = $e->getMessage();
        }

        return [
            'name' => $record['name'],
            'target' => $target,
            'draft_mode' => $record['draft_mode'] ?? self::MODE_AUTO,
            'choices' => $choices,
            'review' => $review,
            'existing_workspace' => $existingFiles,
            'preserve_env' => $hasEnv,
            'preserve_keys' => $hasEnv,
            'preserved_edits' => $preservedEdits,
            'completed_steps' => $completed,
            'failed_step' => $recovery['failed_step'] ?? null,
            'uncertain_steps' => $uncertain,
            'auto_retry_allowed' => !$blockedByUncertain,
            'error' => $recovery['error'] ?? null,
            'suggested_fix' => $recovery['suggested_fix'] ?? null,
            'conflicts' => $conflicts,
        ];
    }

    private static function writeRecord(string $file, array $record): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            throw new RuntimeException('Cannot create local draft directory.');
        }
        $json = json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        if (file_put_contents($file, $json) !== strlen($json)) {
            throw new RuntimeException("Cannot write draft file '$file'.");
        }
        @chmod($file, 0600);
    }
}

final class UncertainStepException extends RuntimeException
{
}
