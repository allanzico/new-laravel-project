<?php
declare(strict_types=1);

final class BackupRetention
{
    public static function policy(string $name, array $custom = []): array
    {
        return match ($name) {
            'minimal' => ['daily' => 3, 'weekly' => 1, 'monthly' => 1],
            'balanced' => ['daily' => 7, 'weekly' => 4, 'monthly' => 3],
            'extended' => ['daily' => 14, 'weekly' => 8, 'monthly' => 12],
            'custom' => [
                'daily' => max(1, (int) ($custom['daily'] ?? 7)),
                'weekly' => max(0, (int) ($custom['weekly'] ?? 4)),
                'monthly' => max(0, (int) ($custom['monthly'] ?? 3)),
            ],
            default => throw new RuntimeException("Unknown retention policy '$name'."),
        };
    }

    /**
     * Evaluate backup snapshots, always preserving:
     * - the latest verified good copy
     * - any object-locked snapshots
     * - snapshots falling within daily, weekly, and monthly buckets.
     *
     * @param list<array{id:string,created_at:string,verified?:bool,locked_until?:?string}> $snapshots
     * @return array{keep:list<string>,prune:list<string>}
     */
    public static function evaluate(array $snapshots, string $policyName, string $now, array $custom = [], bool $latestBackupFailed = false): array
    {
        $limits = self::policy($policyName, $custom);
        $nowTs = strtotime($now);
        if ($nowTs === false) {
            throw new RuntimeException('Invalid current timestamp.');
        }

        usort($snapshots, static fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        $keepIds = [];

        // Always protect the latest verified copy (especially if a newer backup failed).
        foreach ($snapshots as $snap) {
            if (!empty($snap['verified'])) {
                $keepIds[$snap['id']] = true;
                break;
            }
        }
        if ($latestBackupFailed) {
            // Do not prune any verified points when the latest backup failed.
            foreach ($snapshots as $snap) {
                if (!empty($snap['verified'])) {
                    $keepIds[$snap['id']] = true;
                }
            }
        }

        $dailyCount = 0;
        $weeklyBuckets = [];
        $monthlyBuckets = [];

        foreach ($snapshots as $snap) {
            $id = $snap['id'];
            $ts = strtotime($snap['created_at']);
            if ($ts === false) {
                continue;
            }
            if (!empty($snap['locked_until']) && strtotime((string) $snap['locked_until']) > $nowTs) {
                $keepIds[$id] = true;
            }
            if (empty($snap['verified'])) {
                continue;
            }
            if ($dailyCount < $limits['daily']) {
                $keepIds[$id] = true;
                $dailyCount++;
            }
            $weekKey = gmdate('o-W', $ts);
            if (!isset($weeklyBuckets[$weekKey]) && count($weeklyBuckets) < $limits['weekly']) {
                $weeklyBuckets[$weekKey] = $id;
                $keepIds[$id] = true;
            }
            $monthKey = gmdate('Y-m', $ts);
            if (!isset($monthlyBuckets[$monthKey]) && count($monthlyBuckets) < $limits['monthly']) {
                $monthlyBuckets[$monthKey] = $id;
                $keepIds[$id] = true;
            }
        }

        $keep = [];
        $prune = [];
        foreach ($snapshots as $snap) {
            if (isset($keepIds[$snap['id']])) {
                $keep[] = $snap['id'];
            } else {
                $prune[] = $snap['id'];
            }
        }
        return ['keep' => $keep, 'prune' => $prune];
    }
}
