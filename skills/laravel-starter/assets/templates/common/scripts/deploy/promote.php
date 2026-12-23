<?php
declare(strict_types=1);

require_once __DIR__.'/../release/bind.php';

final class DeployGate
{
    public static function check(array $release, string $targetDigest, array $targetDeploy, array $context = []): array
    {
        $frameworkRelease = (string) ($release['framework']['release'] ?? '');
        $channel = (string) ($release['framework']['channel'] ?? 'stable');
        if ($channel === 'beta' || preg_match('/-(alpha|beta|rc|dev)/i', $frameworkRelease) || !preg_match('/^\d+\.\d+\.\d+$/', $frameworkRelease)) {
            return ['allowed' => false, 'reason' => "Beta or non-stable build '$frameworkRelease' cannot be promoted to hosted environments."];
        }

        $trigger = (string) ($context['trigger'] ?? 'manual');
        if (!in_array($trigger, ['manual', 'merge', 'tag'], true)) {
            return ['allowed' => false, 'reason' => "Unsupported deployment trigger '$trigger'."];
        }

        $availMem = (int) ($context['available_memory_mb'] ?? 0);
        $reqMem = (int) ($context['required_peak_memory_mb'] ?? 0);
        if ($reqMem > 0 && $availMem < $reqMem) {
            return ['allowed' => false, 'reason' => "Insufficient host capacity: {$availMem}MB available, {$reqMem}MB required for blue-green overlap."];
        }

        $policy = (string) ($context['rehearsal_policy'] ?? ($release['rehearsal']['policy'] ?? 'balanced'));
        return ReleaseRehearsal::canPromote($release, $targetDigest, $targetDeploy, $policy);
    }
}
