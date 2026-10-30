<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogger
{
    /**
     * Kunci yang tidak boleh tersimpan di jejak audit.
     *
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'api_key',
        'api_secret',
        'secret',
        'token',
        'license_key',
        'private_key',
    ];

    public static function log(string $action, string $modelType, ?int $modelId = null, mixed $before = null, mixed $after = null): void
    {
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'model_type' => $modelType,
            'model_id' => $modelId ?? 0,
            'before_data' => self::sanitize($before instanceof Model ? $before->toArray() : $before),
            'after_data' => self::sanitize($after instanceof Model ? $after->toArray() : $after),
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }

    /**
     * Buang kredensial dan batasi ukuran payload sebelum disimpan.
     */
    private static function sanitize(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 5) {
            return '[TRUNCATED]';
        }

        if (is_array($value)) {
            $clean = [];
            foreach ($value as $key => $item) {
                if (is_string($key) && in_array(strtolower($key), self::REDACTED_KEYS, true)) {
                    $clean[$key] = '[REDACTED]';

                    continue;
                }
                $clean[$key] = self::sanitize($item, $depth + 1);
            }

            return $clean;
        }

        if (is_string($value) && mb_strlen($value) > 1000) {
            return mb_substr($value, 0, 1000).'…';
        }

        return $value;
    }
}
