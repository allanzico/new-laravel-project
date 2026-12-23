<?php
declare(strict_types=1);

final class DeployQueue
{
    public static function concurrencyLimit(string $policy, int $requestedLimit = 2): int
    {
        return match ($policy) {
            'one-at-a-time', 'overlap-downloads' => 1,
            'bounded-parallel' => max(1, $requestedLimit),
            default => throw new RuntimeException("Unknown deployment concurrency policy '$policy'."),
        };
    }

    /**
     * Enqueue a release request using policy:
     * - 'ordered': keep all pending requests in order
     * - 'latest-auto': supersede prior non-migration automatic releases for the same project/env,
     *                  while preserving manual requests, tags, rollbacks, and required migrations.
     * - 'operator': mark pending operator selection
     */
    public static function enqueue(array $queue, array $incoming, string $policy = 'latest-auto'): array
    {
        if (!in_array($policy, ['ordered', 'latest-auto', 'operator'], true)) {
            throw new RuntimeException("Unknown pending release policy '$policy'.");
        }

        if ($policy !== 'latest-auto' || ($incoming['kind'] ?? 'auto') !== 'auto') {
            $queue[] = $incoming;
            return array_values($queue);
        }

        $filtered = [];
        foreach ($queue as $item) {
            $sameTarget = ($item['project'] ?? '') === ($incoming['project'] ?? '')
                && ($item['env'] ?? '') === ($incoming['env'] ?? '');
            $isSupersedeableAuto = ($item['kind'] ?? 'auto') === 'auto' && empty($item['requires_migration']);
            if ($sameTarget && $isSupersedeableAuto) {
                continue;
            }
            $filtered[] = $item;
        }
        $filtered[] = $incoming;
        return array_values($filtered);
    }
}
