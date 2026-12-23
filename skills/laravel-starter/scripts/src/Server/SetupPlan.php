<?php
declare(strict_types=1);

final class SetupPlan
{
    public const HOSTING = ['shared', 'dedicated'];
    public const STAGING = ['none', 'on-demand', 'always-on'];
    public const SECRETS = ['server-env', 'laravel-encrypted', 'external'];
    public const DEPLOY_CONCURRENCY = ['one-at-a-time', 'overlap-downloads', 'bounded-parallel'];

    /**
     * @param array{
     *   mode?:string,
     *   project:string,
     *   domain:string,
     *   hosting?:string,
     *   staging?:string,
     *   secrets_source?:string,
     *   shared_concurrency?:string,
     *   reviewed_config_approval?:string,
     *   expose_ports?:list<int>
     * } $request
     */
    public static function plan(array $request, array $hostState): array
    {
        $mode = (string) ($request['mode'] ?? 'guided');
        if (!in_array($mode, ['inspect', 'guided', 'unattended'], true)) {
            throw new RuntimeException("Unsupported server setup mode '$mode'.");
        }

        $hosting = (string) ($request['hosting'] ?? 'shared');
        $staging = (string) ($request['staging'] ?? 'on-demand');
        $secrets = (string) ($request['secrets_source'] ?? 'server-env');
        $concurrency = (string) ($request['shared_concurrency'] ?? 'one-at-a-time');
        if (!in_array($hosting, self::HOSTING, true) || !in_array($staging, self::STAGING, true) || !in_array($secrets, self::SECRETS, true)) {
            throw new RuntimeException('Invalid hosting, staging or secrets source selection.');
        }

        $project = (string) $request['project'];
        $domain = (string) $request['domain'];
        if ($mode === 'unattended' && empty($request['reviewed_config_approval'])) {
            throw new RuntimeException('Unattended setup requires a reviewed configuration approval.');
        }

        $existingProjects = is_array($hostState['projects'] ?? null) ? $hostState['projects'] : [];
        $alreadyConfigured = isset($existingProjects[$project]) && ($existingProjects[$project]['domain'] ?? '') === $domain;
        $existingDomains = is_array($hostState['domains'] ?? null) ? $hostState['domains'] : [];
        $domainConflict = !$alreadyConfigured && in_array($domain, $existingDomains, true);

        $exposePorts = $request['expose_ports'] ?? [80, 443];
        $forbiddenPorts = array_values(array_diff($exposePorts, [80, 443, 22]));
        $conflicts = [];
        if ($domainConflict) {
            $conflicts[] = "Domain '$domain' is already routed on this host.";
        }
        if ($forbiddenPorts !== []) {
            $conflicts[] = 'Do not expose internal ports publicly: '.implode(', ', $forbiddenPorts);
        }
        if (!empty($hostState['shared_caddy']) && ($hostState['caddy_owner'] ?? '') !== 'laravel-starter') {
            $conflicts[] = 'Existing Caddy instance is not managed by Laravel Starter.';
        }

        $steadyMem = $hosting === 'dedicated' ? 2048 : 1024;
        $peakMem = $steadyMem * 2;
        $hostMem = (int) ($hostState['memory_mb'] ?? 4096);
        $usedMem = array_sum(array_map(static fn ($p) => (int) ($p['memory_mb'] ?? 0), $existingProjects));
        if (!$alreadyConfigured && ($usedMem + $peakMem) > $hostMem) {
            $conflicts[] = "Insufficient host memory for blue-green overlap (need {$peakMem}MB peak, ".max(0, $hostMem - $usedMem).'MB free).';
        }

        $changes = [];
        if (!$alreadyConfigured) {
            if (empty($hostState['shared_caddy'])) {
                $changes[] = 'Install and start shared Caddy reverse proxy on ports 80/443';
            }
            $changes[] = "Configure isolated network, PostgreSQL, S3/R2 env ($secrets) and route $domain";
            if ($staging !== 'none') {
                $changes[] = "Prepare $staging staging route without touching active production routes";
            }
        }

        $plan = [
            'mode' => $mode,
            'project' => $project,
            'domain' => $domain,
            'hosting' => $hosting,
            'staging' => $staging,
            'secrets_source' => $secrets,
            'shared_concurrency' => $concurrency,
            'reuse_shared_caddy' => (bool) ($hostState['shared_caddy'] ?? false),
            'exposed_ports' => $exposePorts,
            'sizing' => [
                'cpu_limit' => $hosting === 'dedicated' ? 2.0 : 1.0,
                'steady_memory_mb' => $steadyMem,
                'blue_green_peak_memory_mb' => $peakMem,
            ],
            'changes' => $changes,
            'conflicts' => $conflicts,
            'has_conflicts' => $conflicts !== [],
            'can_apply' => $mode !== 'inspect' && $conflicts === [],
            'requires_approval' => $mode === 'guided',
        ];
        $plan['approval'] = hash('sha256', json_encode([
            'project' => $project,
            'domain' => $domain,
            'hosting' => $hosting,
            'staging' => $staging,
            'secrets' => $secrets,
            'sizing' => $plan['sizing'],
        ], JSON_THROW_ON_ERROR));

        return $plan;
    }
}
