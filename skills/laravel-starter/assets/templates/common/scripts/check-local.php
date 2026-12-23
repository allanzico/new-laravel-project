<?php
declare(strict_types=1);

return static function (string $env, string $driver, array $db, string $id): void {
    if ($env !== 'local' || $driver !== 'pgsql' || !preg_match('/^ls[a-f0-9]{12}$/D', $id)
        || ($db['driver'] ?? null) !== 'pgsql' || ($db['host'] ?? null) !== 'postgres'
        || (string)($db['port'] ?? '') !== '5432' || ($db['database'] ?? null) !== $id
        || ($db['username'] ?? null) !== $id || !empty($db['url'])
        || isset($db['read']) || isset($db['write'])) {
        throw new RuntimeException('Expected this project’s local PostgreSQL connection. Check .env and cached configuration.');
    }
};
