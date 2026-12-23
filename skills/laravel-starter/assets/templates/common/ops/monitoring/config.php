<?php
declare(strict_types=1);

final class OperationsConfig
{
    public const LOG_TARGETS = ['local', 'grafana-cloud', 'loki', 'existing'];
    public const RESCAN_MODES = ['manual', 'daily', '6h'];

    public static function monitoringPlan(array $options): array
    {
        $hetrix = (string) ($options['uptime'] ?? 'hetrixtools');
        $netdata = (string) ($options['metrics'] ?? 'netdata');
        $nightwatch = (string) ($options['apm'] ?? 'nightwatch');
        $logTarget = (string) ($options['logs'] ?? 'local');

        $supportedUptime = ['hetrixtools', 'existing', 'off'];
        $supportedMetrics = ['netdata', 'existing', 'off'];
        $supportedApm = ['nightwatch', 'existing', 'off'];

        $unsupported = [];
        if (!in_array($hetrix, $supportedUptime, true)) {
            $unsupported[] = "Unsupported uptime monitor '$hetrix'.";
        }
        if (!in_array($netdata, $supportedMetrics, true)) {
            $unsupported[] = "Unsupported metrics agent '$netdata'.";
        }
        if (!in_array($nightwatch, $supportedApm, true)) {
            $unsupported[] = "Unsupported APM provider '$nightwatch'.";
        }
        if (!in_array($logTarget, self::LOG_TARGETS, true)) {
            $unsupported[] = "Unsupported log destination '$logTarget'.";
        }

        return [
            'uptime' => $hetrix,
            'metrics' => $netdata,
            'apm' => $nightwatch,
            'host_agent_reused' => $netdata === 'netdata',
            'logs' => [
                'target' => $logTarget,
                'format' => 'json',
                'max_size' => '50m',
                'max_files' => 5,
                'release_correlation_field' => 'release_digest',
            ],
            'unsupported' => $unsupported,
            'valid' => $unsupported === [],
        ];
    }

    public static function rescanDue(string $mode, ?string $lastScanAt, string $now): array
    {
        if (!in_array($mode, self::RESCAN_MODES, true)) {
            throw new RuntimeException("Unsupported rescan mode '$mode'.");
        }
        if ($mode === 'manual') {
            return ['due' => false, 'overdue' => false, 'site_available' => true];
        }
        $nowTs = strtotime($now);
        $lastTs = $lastScanAt !== null ? strtotime($lastScanAt) : false;
        if ($nowTs === false || $lastTs === false) {
            return ['due' => true, 'overdue' => true, 'site_available' => true];
        }
        $interval = $mode === '6h' ? 21600 : 86400;
        $elapsed = $nowTs - $lastTs;
        return [
            'due' => $elapsed >= $interval,
            'overdue' => $elapsed > ($interval + 3600),
            'site_available' => true,
        ];
    }
}
