<?php

use App\Http\Controllers\FilesController;
use App\Http\Controllers\InboxController;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Audit;
use App\Services\Invitations;
use App\Services\Principal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Sanctum\Sanctum;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');
Route::middleware(['guest', 'throttle:invite'])->group(function () {
    Route::get('/join/{token}', function (string $token) {
        abort_unless(DB::table('invitations')->where('digest', hash('sha256', $token))->where('expires_at', '>', now())->exists(), 410);

        return Inertia::render('auth/join', ['token' => $token]);
    })->name('invitation.show');
    Route::post('/join/{token}', function (Request $request, Invitations $service, string $token) {
        $data = $request->validate(['name' => 'required|string|max:100', 'password' => ['required', 'confirmed', Password::min(12)]]);
        $service->accept($token, $data['name'], $data['password']);

        return redirect()->route('login')->with('status', 'Your account is ready. Sign in to continue.');
    })->name('invitation.accept');
});
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function (Request $request) {
        $user = Principal::from($request);

        return Inertia::render('dashboard', [
            'admin' => $user->is_admin, 'canAdmin' => $user->can('admin'),
            'files' => StoredFile::where('user_id', $user->id)->latest()->paginate(12),
            'messages' => $user->notifications()->limit(20)->get(['id', 'data', 'read_at']),
            'unread' => $user->unreadNotifications()->count(),
        ]);
    })->name('dashboard');
    Route::post('/files', [FilesController::class, 'store'])->middleware('throttle:upload');
    Route::get('/files/{file}', [FilesController::class, 'download']);
    Route::delete('/files/{file}', [FilesController::class, 'destroy']);
    Route::patch('/inbox/{message}', [InboxController::class, 'read']);
    Route::middleware('can:admin')->prefix('admin')->group(function () {
        Route::get('/', function (Request $request) {
            $filters = $request->validate(['action' => 'nullable|string|max:60', 'actor' => 'nullable|integer', 'from' => 'nullable|date']);
            $events = DB::table('audit_events')->orderByDesc('id');
            if ($request->filled('action')) {
                $events->where('action', $filters['action']);
            }
            if ($request->filled('actor')) {
                $events->where('actor_id', $filters['actor']);
            }
            if ($request->filled('from')) {
                $events->where('created_at', '>=', $filters['from']);
            }

            return Inertia::render('admin', [
                'users' => User::orderBy('id')->paginate(15, ['id', 'name', 'email', 'is_admin', 'suspended'], 'users')->withQueryString(),
                'invites' => DB::table('invitations')->orderByDesc('id')->get(['id', 'email', 'expires_at']),
                'events' => $events->paginate(20)->withQueryString(),
                'retention' => config('starter.retention_days'), 'expiry' => config('starter.invite_hours'),
            ]);
        })->name('admin');
        Route::post('/invitations', function (Request $request, Invitations $service) {
            $email = $request->validate(['email' => 'required|email|max:254'])['email'];
            $service->send($email, Principal::from($request));

            return back();
        })->middleware('throttle:invite');
        Route::delete('/invitations/{id}', function (Request $request, int $id) {
            abort_unless(DB::table('invitations')->where('id', $id)->delete() === 1, 404);
            Audit::record('invite.revoke', Principal::from($request)->id, 'invitation:'.$id);

            return back();
        });
        Route::patch('/users/{user}', function (Request $request, User $user) {
            Gate::authorize('manage-account', $user);
            $data = $request->validate(['suspended' => 'required|boolean']);
            DB::transaction(function () use ($user, $request, $data) {
                $user->suspended = (bool) $data['suspended'];
                $user->save();
                if ($user->suspended) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                    if (class_exists(Sanctum::class)) {
                        DB::table('personal_access_tokens')->where('tokenable_type', $user->getMorphClass())
                            ->where('tokenable_id', $user->id)->delete();
                    }
                }
                Audit::record($user->suspended ? 'user.suspend' : 'user.activate', Principal::from($request)->id, 'user:'.$user->id);
            });

            return back();
        });
    });
});
require __DIR__.'/settings.php';
