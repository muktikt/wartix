<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'type'];

    /**
     * Settings whose values must never be stored or displayed as plaintext.
     *
     * Legacy plaintext values remain readable so an existing installation
     * does not break during deployment; the next save encrypts the value.
     * Rotating the exposed values is still required.
     */
    private const SECRET_KEYS = [
        'telegram_bot_token',
        'n8n_webhook_secret',
        'n8n_admin_webhook_secret',
        'n8n_whatsapp_webhook_secret',
        'dompetx_api_key',
        'belibayar_api_key',
        'belibayar_secret_key',
        'belibayar_webhook_secret',
        'threads_access_token',
    ];

    public static function isSecretKey(string $key): bool
    {
        return in_array($key, self::SECRET_KEYS, true);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();

        if (!$setting) {
            return $default;
        }

        if (self::isSecretKey($key) && is_string($setting->value) && $setting->value !== '') {
            try {
                return Crypt::decryptString($setting->value);
            } catch (DecryptException) {
                // Legacy plaintext value from before this patch.
                return $setting->value;
            }
        }

        return $setting->value;
    }

    public static function set(string $key, mixed $value, string $type = 'string'): void
    {
        if (self::isSecretKey($key) && is_string($value) && $value !== '') {
            $value = Crypt::encryptString($value);
        }

        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'type' => $type]
        );
    }
}
