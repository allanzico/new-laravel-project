<?php

use App\Models\User;
use App\Notifications\InboxMessage;
use App\Services\FileService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require __DIR__.'/local.php';
verify(config('queue.default') === 'database' && config('cache.default') === 'database', 'database defaults');
$lock = Cache::lock('test-'.bin2hex(random_bytes(6)), 10);
verify($lock->get(), 'database lock');
$lock->release();
$tag = bin2hex(random_bytes(10));
$user = User::factory()->create(['email' => "$tag@example.test"]);
$other = User::factory()->create();
$service = app(FileService::class);
$mailCount = fn () => Http::get('http://mailpit:8025/api/v1/search', ['query' => 'to:'.$user->email])->throw()->json('messages_count');
try {
    $file = $service->upload($user, UploadedFile::fake()->createWithContent('note.txt', 'private note'));
    try {
        $service->download($other, $file);
        throw new RuntimeException('Cross-account access');
    } catch (AuthorizationException $denied) {
    }
    ob_start();
    $service->download($user, $file)->sendContent();
    verify(ob_get_clean() === 'private note', 'private download');
    $service->delete($user, $file);
    unset($file);
    DB::beginTransaction();
    $user->notify(new InboxMessage('Cancelled'));
    DB::rollBack();
    verify($user->notifications()->count() === 0 && $mailCount() === 0, 'rollback');
    DB::transaction(fn () => $user->notify(new InboxMessage('Committed')));
    for ($i = 0; $i < 30; $i++) {
        if ($user->notifications()->count() && $mailCount()) {
            break;
        }
        sleep(1);
    }
    sleep(1);
    verify($user->notifications()->count() === 1 && $user->notifications()->first()->data['message'] === 'Committed'
        && $mailCount() === 1, 'one committed inbox item and captured email');
    echo "PASS database queue, rollback, inbox, Mailpit and private SeaweedFS files\n";
} finally {
    if (isset($file)) {
        $service->delete($user, $file);
    }
    $user->notifications()->delete();
    $user->delete();
    $other->delete();
}
