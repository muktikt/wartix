<?php

namespace App\Services;

class OrderLinkTokenExtractor
{
    /**
     * Extract the one-time order confirmation token from a customer message.
     *
     * Current tokens are 48 alphanumeric characters. The legacy
     * "{event}-wrtxNN" format remains readable only so orders created
     * before the random-token patch can still confirm during deployment.
     */
    public function extract(?string $text): ?string
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }

        if (preg_match('/(?<![A-Za-z0-9])[A-Za-z0-9]{48}(?![A-Za-z0-9])/', $text, $matches)) {
            return $matches[0];
        }

        if (preg_match('/(?<![A-Za-z0-9-])[a-z0-9]+-wrtx\d+(?![A-Za-z0-9-])/i', $text, $matches)) {
            return strtolower($matches[0]);
        }

        return null;
    }
}
