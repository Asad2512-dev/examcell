<?php

namespace App\Services\Demo;

use App\Models\User;
use App\Services\AuditService;
use App\Services\Settings;
use Illuminate\Support\Facades\DB;

class DemoLogins
{
    public function apply(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \RuntimeException('Demo login changes are local/testing only.');
        }
        DB::transaction(function () {
            $ids = Settings::get('fyp.demo.login_ids', []);
            foreach (['admin' => ['admin', 'admin'], 'teacher' => ['cs.teacher1', 'teacher'], 'student' => ['cs.a.student2', 'student']] as $alias => [$local,$role]) {
                $canonical = $local.DemoDataset::DOMAIN;
                $user = isset($ids[$canonical]) ? User::lockForUpdate()->findOrFail($ids[$canonical]) : User::where('email', $canonical)->lockForUpdate()->firstOrFail();
                if ($user->role !== $role) {
                    throw new \RuntimeException('Unexpected demonstration role.');
                }
                $email = $alias.'@gmail.com';
                $previous = User::where('email', $email)->where('id', '!=', $user->id)->lockForUpdate()->first();
                if ($previous) {
                    if (! str_starts_with($previous->name, 'Demo ') && ! str_starts_with((string) $previous->profile?->roll_number, 'DEMO-')) {
                        throw new \RuntimeException('Requested address belongs to a non-demo account; no changes made.');
                    }
                    $archived = 'previous-login-'.$previous->id.'@demo.examcell.test';
                    if (User::where('email', $archived)->exists()) {
                        throw new \RuntimeException('Preserved demo address already exists.');
                    }
                    $previous->update(['email' => $archived]);
                }
                $user->update(['email' => $email, 'password' => '12345678', 'active' => true, 'remember_token' => null]);
                $ids[$canonical] = $user->id;
                app(AuditService::class)->record('demo.login_updated', $user, ['email' => $email, 'preserved_account_id' => $previous?->id]);
            }
            Settings::set('fyp.demo.login_ids', $ids);
        });
    }
}
