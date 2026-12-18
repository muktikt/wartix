<?php

namespace App\Services;

class WhatsAppWebhookSecretVerifier
{
    /**
     * Verify the secret sent by the WhatsApp n8n workflow.
     *
     * The dedicated WhatsApp secret is preferred. The main n8n secret is
     * accepted as a migration fallback because older workflows were built
     * against code that expected that value. Verification is fail-closed:
     * when neither secret is configured, every request is rejected.
     */
    public function isValid(
        ?string $incoming,
        ?string $whatsappSecret,
        ?string $mainN8nSecret,
    ): bool {
        $incoming = (string) $incoming;
        if ($incoming === '') {
            return false;
        }

        foreach ([$whatsappSecret, $mainN8nSecret] as $configuredSecret) {
            $configuredSecret = (string) $configuredSecret;
            if ($configuredSecret !== '' && hash_equals($configuredSecret, $incoming)) {
                return true;
            }
        }

        return false;
    }
}
