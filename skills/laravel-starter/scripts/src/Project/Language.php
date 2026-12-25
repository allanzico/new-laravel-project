<?php
declare(strict_types=1);

require_once __DIR__.'/ResolveProject.php';
require_once dirname(__DIR__, 2).'/config/compatibility.php';

final class Language
{
    public const SUPPORTED = ['php', 'go', 'rust'];

    public static function resolveRelease(string $language, array $versions, bool $betaOptIn = false): array
    {
        if (!in_array($language, self::SUPPORTED, true)) {
            throw new RuntimeException("Unsupported language '$language'.");
        }

        $stable = null;
        $beta = null;
        foreach ($versions as $raw) {
            if (!is_string($raw)) {
                continue;
            }
            if (preg_match('/^v?(\d+\.\d+\.\d+)$/D', $raw, $m)) {
                if ($stable === null || version_compare($m[1], $stable, '>')) {
                    $stable = $m[1];
                }
            } elseif (preg_match('/^v?(\d+\.\d+\.\d+-beta\.\d+)$/iD', $raw, $m)) {
                if ($beta === null || version_compare($m[1], $beta, '>')) {
                    $beta = $m[1];
                }
            }
        }

        if ($stable !== null && !$betaOptIn) {
            return [
                'language' => $language,
                'release' => $stable,
                'channel' => 'stable',
                'eligible_for_hosted_promotion' => true,
            ];
        }

        if ($beta !== null) {
            if (!$betaOptIn) {
                throw new RuntimeException(
                    "Only beta release '$beta' is available for '$language'. Explicit beta opt-in is required for local and isolated CI previews."
                );
            }
            return [
                'language' => $language,
                'release' => $beta,
                'channel' => 'beta',
                'eligible_for_hosted_promotion' => false,
            ];
        }

        throw new RuntimeException("No eligible release available for '$language'.");
    }

    /** @return list<string> */
    public static function cliFlags(string $language, string $appName, array $choices = []): array
    {
        if (!in_array($language, self::SUPPORTED, true)) {
            throw new RuntimeException("Unsupported language '$language'.");
        }
        if ($language !== 'php') {
            return ['new', $appName, '--'.$language];
        }

        $db = (string) ($choices['database'] ?? 'pgsql');
        $cliDb = $db === 'mongodb' ? 'pgsql' : $db;
        $type = (string) ($choices['type'] ?? 'web');
        $flags = ['new', $appName, '--php', '--database='.$cliDb, '--no-node', '--no-boost'];
        $flags[] = ($choices['test_runner'] ?? 'pest') === 'phpunit' ? '--phpunit' : '--pest';
        if ($type !== 'api' && stripos((string) ($choices['frontend'] ?? 'react'), 'react') !== false) {
            $flags[] = '--react';
        }

        return $flags;
    }

    public static function revalidateDraft(array $choices, string $newLanguage): array
    {
        if (!in_array($newLanguage, self::SUPPORTED, true)) {
            throw new RuntimeException("Unsupported language '$newLanguage'.");
        }

        $next = $choices;
        $next['language'] = $newLanguage;
        $dropped = [];

        if ($newLanguage !== 'php') {
            foreach (['server', 'phpstan_level', 'test_runner'] as $phpKey) {
                if (array_key_exists($phpKey, $next)) {
                    $dropped[$phpKey] = "Removed PHP-specific setting '$phpKey' for '$newLanguage'.";
                    unset($next[$phpKey]);
                }
            }
            if (($next['queue'] ?? null) === 'horizon') {
                $dropped['queue'] = "Replaced PHP-only 'horizon' worker with native worker for '$newLanguage'.";
                $next['queue'] = 'database';
            }
            if (($next['database'] ?? 'pgsql') === 'mongodb') {
                $dropped['database'] = "Replaced 'mongodb' with 'pgsql' for '$newLanguage'.";
                $next['database'] = 'pgsql';
            }
        }

        $resolved = Compatibility::resolve($next);
        return [
            'choices' => $next,
            'resolved' => $resolved,
            'dropped' => $dropped,
        ];
    }

    public static function isHostedEligible(array $release): bool
    {
        $channel = strtolower((string) ($release['framework']['channel'] ?? 'stable'));
        $version = (string) ($release['framework']['release'] ?? '');
        if ($channel === 'beta' || !preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            return false;
        }
        return !empty($release['eligible_for_promotion']);
    }
}
