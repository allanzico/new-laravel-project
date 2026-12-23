<?php

use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$guard = require __DIR__.'/check-local.php';
$guard($app->environment(), config('database.default'), config('database.connections.pgsql'), (string) getenv('STARTER_LOCAL_ID'));
if (config('mail.mailers.smtp.host') !== 'mailpit' || config('mail.default') !== 'smtp' ||
    config('filesystems.default') !== 's3' || config('filesystems.disks.s3.endpoint') !== 'http://s3:9000') {
    throw new RuntimeException('Run these tests against local Mailpit and storage only.');
}
function verify(bool $ok, string $test): void
{
    if (! $ok) {
        throw new RuntimeException("Failed $test");
    }
}
