<?php

namespace App\Services\Demo;

use App\Models\Examination;
use App\Models\User;
use App\Services\Settings;

class DemoDataset
{
    public const SESSION = 'FYP DEMO — Mehran Valley University 2026-27';

    public const DOMAIN = '@fyp.examcell.test';

    public static function loginIds(): array
    {
        return array_values(Settings::get('fyp.demo.login_ids', []));
    }

    public static function user(?User $user): bool
    {
        return $user && (str_ends_with($user->email, self::DOMAIN) || in_array($user->id, self::loginIds(), true));
    }

    public static function scopeUsers($query)
    {
        return $query->where(fn ($q) => $q->where('email', 'like', '%'.self::DOMAIN)->orWhereIn('id', self::loginIds()));
    }

    public static function examination(Examination $exam): bool
    {
        return $exam->getAttribute('name') && str_starts_with($exam->name, 'FYP DEMO — ');
    }
}
