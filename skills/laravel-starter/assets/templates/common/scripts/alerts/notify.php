<?php
declare(strict_types=1);

final class AlertRouter
{
    public const CHANNELS = ['email', 'telegram', 'slack', 'discord', 'webhook'];
    private const SEVERITY_RANK = ['info' => 1, 'warning' => 2, 'critical' => 3];

    /**
     * Route incident and recovery notifications independently of application container availability.
     *
     * @param array<string,array{enabled?:bool,min_severity?:string,target?:string}> $channelConfig
     * @param array<string,array{status?:string,last_notified_at?:string}> $state
     * @return array{dispatched:list<array<string,string>>,deduplicated:bool,state:array<string,mixed>}
     */
    public static function dispatch(array $event, array $channelConfig, array $state = []): array
    {
        $incidentKey = (string) ($event['key'] ?? 'default');
        $status = (string) ($event['status'] ?? 'firing'); // firing | resolved
        $severity = strtolower((string) ($event['severity'] ?? 'critical'));
        $sevRank = self::SEVERITY_RANK[$severity] ?? 3;
        $prevStatus = $state[$incidentKey]['status'] ?? 'resolved';

        if ($status === 'firing' && $prevStatus === 'firing') {
            return ['dispatched' => [], 'deduplicated' => true, 'state' => $state];
        }
        if ($status === 'resolved' && $prevStatus !== 'firing') {
            return ['dispatched' => [], 'deduplicated' => true, 'state' => $state];
        }

        $dispatched = [];
        foreach ($channelConfig as $channel => $cfg) {
            if (!in_array($channel, self::CHANNELS, true) || empty($cfg['enabled'])) {
                continue;
            }
            $minRank = self::SEVERITY_RANK[strtolower((string) ($cfg['min_severity'] ?? 'warning'))] ?? 2;
            if ($status === 'firing' && $sevRank < $minRank) {
                continue;
            }
            $dispatched[] = [
                'channel' => $channel,
                'status' => $status,
                'severity' => $severity,
                'key' => $incidentKey,
                'message' => (string) ($event['message'] ?? ''),
                'release_digest' => (string) ($event['release_digest'] ?? ''),
            ];
        }

        $state[$incidentKey] = [
            'status' => $status,
            'last_notified_at' => gmdate('c'),
        ];

        return ['dispatched' => $dispatched, 'deduplicated' => false, 'state' => $state];
    }
}
