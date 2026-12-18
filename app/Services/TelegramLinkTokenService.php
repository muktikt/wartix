<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Str;

class TelegramLinkTokenService
{
    /**
     * Generate a high-entropy, one-time Telegram link token.
     *
     * Telegram /start parameters may contain A-Z, a-z, 0-9, "_" and "-"
     * and are limited to 64 characters. Str::random() uses a CSPRNG and
     * produces an alphanumeric token, so 48 characters is safely within
     * Telegram's limit while being impractical to guess.
     *
     * The event argument is retained for call-site compatibility; the
     * token intentionally contains no event name or sequence number.
     */
    public function generate(Event $event): string
    {
        return Str::random(48);
    }
}
