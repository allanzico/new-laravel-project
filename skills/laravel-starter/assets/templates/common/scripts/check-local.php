<?php
declare(strict_types=1);

return static function (string $env, string $driver, array $db, string $id, string $expected = 'pgsql'): void {
    if ($env !== 'local' || !preg_match('/^ls[a-f0-9]{12}$/D', $id) || $driver !== $expected
        || !empty($db['url']) || isset($db['read']) || isset($db['write'])) {
        $label = match ($expected) {
            'mysql' => 'MySQL',
            'mongodb' => 'MongoDB',
            default => 'PostgreSQL',
        };
        throw new RuntimeException("Expected this project’s local {$label} connection. Check .env and cached configuration.");
    }
    if ($expected === 'mysql') {
        if (($db['driver'] ?? null) !== 'mysql' || ($db['host'] ?? null) !== 'mysql'
            || (string)($db['port'] ?? '') !== '3306' || ($db['database'] ?? null) !== $id
            || ($db['username'] ?? null) !== $id) {
            throw new RuntimeException('Expected this project’s local MySQL connection. Check .env and cached configuration.');
        }
        return;
    }
    if ($expected === 'mongodb') {
        $dsn = (string)($db['dsn'] ?? '');
        if (($db['driver'] ?? null) !== 'mongodb' || ($db['database'] ?? null) !== $id
            || ($dsn !== '' && !str_starts_with($dsn, 'mongodb://mongodb:27017'))) {
            throw new RuntimeException('Expected this project’s local MongoDB connection. Check .env and cached configuration.');
        }
        return;
    }
    if (($db['driver'] ?? null) !== 'pgsql' || ($db['host'] ?? null) !== 'postgres'
        || (string)($db['port'] ?? '') !== '5432' || ($db['database'] ?? null) !== $id
        || ($db['username'] ?? null) !== $id) {
        throw new RuntimeException('Expected this project’s local PostgreSQL connection. Check .env and cached configuration.');
    }
};
