<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class Audit
{
    public static function record(string $action, int|string|null $actor, ?string $subject = null, string $outcome = 'success'): void
    {
        DB::table('audit_events')->insert(['action' => $action, 'actor_id' => $actor, 'subject' => $subject,
            'outcome' => $outcome, 'created_at' => now()]);
    }
}
