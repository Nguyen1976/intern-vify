<?php

namespace App\Gdpr\Sources;

use App\Gdpr\CustomerDataSource;
use App\Gdpr\GdprSubject;
use Illuminate\Support\Facades\DB;

/** sessions: phiên Laravel gắn với shop (IP, user agent của người dùng admin). */
class SessionSource implements CustomerDataSource
{
    public function name(): string
    {
        return 'sessions';
    }

    public function exportCustomer(GdprSubject $subject): array
    {
        return [];
    }

    public function redactCustomer(GdprSubject $subject): int
    {
        return 0;
    }

    public function redactShop(GdprSubject $subject): int
    {
        return $subject->shopUserId ? DB::table('sessions')->where('user_id', $subject->shopUserId)->delete() : 0;
    }
}
