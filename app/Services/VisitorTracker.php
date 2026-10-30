<?php

namespace App\Services;

use App\Models\Visit;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class VisitorTracker
{
    public const COOKIE_NAME = 'smangun_visitor';

    public function track(Request $request): string
    {
        $token = $request->cookie(self::COOKIE_NAME);

        if (! $token || ! Str::isUuid($token)) {
            $token = (string) Str::uuid();
            cookie()->queue(cookie(self::COOKIE_NAME, $token, 60 * 24 * 365, '/', null, $request->secure(), true, false, 'lax'));
        }

        $tokenHash = hash('sha256', $token);

        try {
            Visit::upsert(
                ['visitor_token' => $tokenHash, 'visited_date' => today(), 'user_agent' => Str::limit($request->userAgent() ?? 'unknown', 255), 'created_at' => now(), 'updated_at' => now()],
                ['visitor_token', 'visited_date'],
                ['user_agent', 'updated_at']
            );
        } catch (QueryException $e) {
            // QueryException: DB/tabel hilang → landing tetap render walau tracking gagal.
            // Bukan catch(Throwable): error program lain harus tetap terlihat.
        }

        return $token;
    }

    public function todayCount(): int
    {
        try {
            return Visit::where('visited_date', today())->count();
        } catch (QueryException $e) {
            return 0;
        }
    }

    public function totalCount(): int
    {
        try {
            return Visit::count();
        } catch (QueryException $e) {
            return 0;
        }
    }
}
