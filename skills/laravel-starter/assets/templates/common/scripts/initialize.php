<?php
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$id = (string) getenv('STARTER_LOCAL_ID');
$record = json_decode((string) @file_get_contents(__DIR__.'/../boilerplate.json'), true);
$expectedDb = (string) ($record['groups']['Stack']['database'] ?? 'pgsql');
$guard = require __DIR__.'/check-local.php';
$guard($app->environment(), config('database.default'), (array) config('database.connections.'.config('database.default')), $id, $expectedDb);

// Only initialize the isolated Docker service. Never create a hosted bucket here.
if (config('filesystems.default') !== 's3' || config('filesystems.disks.s3.endpoint') !== 'http://s3:9000' || config('filesystems.disks.s3.bucket') !== $id) {
    throw new RuntimeException('Expected the local S3 endpoint.');
}

$starterDir = __DIR__.'/../.starter';
$migrationMarker = $starterDir.'/migration-in-progress';
if (is_file($migrationMarker)) {
    fwrite(STDERR, "Previous migration outcome is unknown. Inspect `php artisan migrate:status` before retrying.\n");
    exit(42);
}
if (!is_dir($starterDir)) {
    @mkdir($starterDir, 0755, true);
}
@file_put_contents($migrationMarker, gmdate('c')."\n");
try {
    $status = $kernel->call('migrate', ['--no-interaction' => true]);
    fwrite(STDOUT, $kernel->output());
    if ($status !== 0) {
        fwrite(STDERR, "Migration exited with status $status. Outcome may be partial; inspect `php artisan migrate:status` before retrying.\n");
        exit($status);
    }
    @unlink($migrationMarker);
} catch (Throwable $e) {
    fwrite(STDERR, "Migration failed with an uncertain outcome: ".$e->getMessage()."\n");
    exit(42);
}

$disk = Storage::disk('s3');
$s3 = $disk->getClient();
$bucket = config('filesystems.disks.s3.bucket');
for ($attempt = 0; $attempt < 20; $attempt++) {
    try {
        if (!$s3->doesBucketExistV2($bucket)) $s3->createBucket(['Bucket'=>$bucket]);
        $file = '.readiness-'.bin2hex(random_bytes(6));
        if ($disk->put($file, 'ok') && $disk->get($file) === 'ok' && $disk->delete($file)) exit(0);
    } catch (Throwable $e) {
        // The gateway may be listening before its storage service is ready.
    }
    sleep(1);
}
fwrite(STDERR,"Local S3 bucket failed its write/read/delete check.\n");
exit(1);
