<?php

use App\Models\User;
use App\Services\Invitations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require __DIR__.'/local.php';
$email = $argv[1];
verify((bool) preg_match('/^browser-[a-f0-9]{24}@example\.test$/D', $email), 'test address');
if (($argv[2] ?? '') === 'cleanup') {
    DB::table('invitations')->where('email', $email)->delete();
    $user = User::whereEmail($email)->first();
    if ($user && ! $user->is_admin) {
        $user->notifications()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->delete();
    }
    exit;
}
verify(! User::whereEmail($email)->exists(), 'unused address');
app(Invitations::class)->send($email);
$base = 'http://mailpit:8025/api/v1/';
for ($i = 0; $i < 15; $i++) {
    $id = Http::get($base.'search', ['query' => 'to:'.$email])->throw()->json('messages.0.ID');
    if ($id) {
        $text = Http::get($base.'message/'.$id)->throw()->json('Text');
        verify((bool) preg_match('~/join/([A-Za-z0-9]{64})~', $text, $matches), 'invitation email');
        echo $matches[1];
        exit;
    }
    sleep(1);
}
throw new RuntimeException('Mailpit invitation missing.');
