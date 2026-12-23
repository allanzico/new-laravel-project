<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use PragmaRX\Google2FA\Google2FA;

it('blocks public registration and admin access without verified MFA', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register')->assertNotFound();
    $user = User::factory()->create();
    $this->actingAs($user)->get('/admin')->assertForbidden();
    $user->forceFill(['is_admin' => true])->save();
    $this->get('/admin')->assertForbidden();
    $user->forceFill(['two_factor_secret' => encrypt('test'), 'two_factor_confirmed_at' => now()])->save();
    $this->get('/admin')->assertForbidden();
    event(new ValidTwoFactorAuthenticationCodeProvided($user));
    $this->get('/admin')->assertOk();
});

it('rejects expired, revoked and consumed invitations', function () {
    $row = ['email' => 'guest@example.test', 'digest' => hash('sha256', 'invite'), 'expires_at' => now()->subMinute()];
    DB::table('invitations')->insert($row);
    $this->get('/join/invite')->assertGone();
    DB::table('invitations')->update(['expires_at' => now()->addHour()]);
    $this->get('/join/invite')->assertOk();
    $this->post('/join/invite', ['name' => 'Guest', 'password' => 'Correct horse battery 123', 'password_confirmation' => 'Correct horse battery 123'])
        ->assertRedirect(route('login'));
    $this->get('/join/invite')->assertGone();
    $this->assertDatabaseCount('invitations', 0);
    $this->assertDatabaseHas('audit_events', ['action' => 'invitation.accept']);
});

it('rotates pending invitation links and permits revocation', function () {
    Mail::fake();
    $this->artisan('app:create-admin', ['--email' => 'manager@example.test'])->assertSuccessful();
    $digest = DB::table('invitations')->value('digest');
    $this->artisan('app:create-admin', ['--email' => 'manager@example.test'])->assertSuccessful();
    expect(DB::table('invitations')->value('digest'))->not->toBe($digest);
    $admin = User::factory()->withTwoFactor()->create(['is_admin' => true]);
    $this->actingAs($admin)->withSession(['starter.mfa' => $admin->id])->delete('/admin/invitations/1')->assertRedirect();
    $this->assertDatabaseCount('invitations', 0);
});

it('rejects suspended users', function () {
    $user = User::factory()->create(['suspended' => true]);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('allows admin actions only after Fortify enrollment and a successful second factor', function () {
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->postJson('/user/two-factor-authentication')->assertSuccessful();
    $this->get('/admin')->assertForbidden();
    $user->refresh();
    $code = (new Google2FA)->getCurrentOtp(decrypt($user->two_factor_secret));
    $this->postJson('/user/confirmed-two-factor-authentication', ['code' => $code])->assertSuccessful();
    $this->get('/admin')->assertOk();
    $recovery = $user->fresh()->recoveryCodes()[0];
    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->post('/two-factor-challenge', ['recovery_code' => $recovery])->assertRedirect();
    $this->get('/admin')->assertOk();
    expect($user->fresh()->recoveryCodes())->not->toContain($recovery);
});
