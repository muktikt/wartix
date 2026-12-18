<?php

namespace Tests\Unit;

use App\Models\Setting;
use App\Services\BelibayarService;
use App\Services\OrderLinkTokenExtractor;
use App\Services\WhatsAppWebhookSecretVerifier;
use PHPUnit\Framework\TestCase;

class WhatsAppAndBelibayarHardeningTest extends TestCase
{
    public function test_extracts_current_48_character_whatsapp_token(): void
    {
        $token = str_repeat('aB3', 16);
        $extractor = new OrderLinkTokenExtractor();

        $this->assertSame($token, $extractor->extract($token));
        $this->assertSame($token, $extractor->extract("Konfirmasi order saya: {$token}"));
        $this->assertNull($extractor->extract($token . 'x'));
        $this->assertNull($extractor->extract('token pendek'));
    }

    public function test_extracts_legacy_whatsapp_token_during_migration(): void
    {
        $extractor = new OrderLinkTokenExtractor();

        $this->assertSame('bts-wrtx01', $extractor->extract('BTS-WRTX01'));
    }

    public function test_whatsapp_secret_verification_is_fail_closed(): void
    {
        $verifier = new WhatsAppWebhookSecretVerifier();

        $this->assertTrue($verifier->isValid('wa-secret', 'wa-secret', 'main-secret'));
        $this->assertTrue($verifier->isValid('main-secret', 'wa-secret', 'main-secret'));
        $this->assertFalse($verifier->isValid('wrong', 'wa-secret', 'main-secret'));
        $this->assertFalse($verifier->isValid('', 'wa-secret', 'main-secret'));
        $this->assertFalse($verifier->isValid('anything', '', ''));
        $this->assertFalse($verifier->isValid(null, null, null));
    }

    public function test_belibayar_and_whatsapp_secrets_are_encrypted_setting_keys(): void
    {
        foreach ([
            'n8n_whatsapp_webhook_secret',
            'belibayar_api_key',
            'belibayar_secret_key',
            'belibayar_webhook_secret',
        ] as $key) {
            $this->assertTrue(Setting::isSecretKey($key), $key);
        }
    }

    public function test_belibayar_callback_amount_uses_base_amount_when_fee_is_added(): void
    {
        $this->assertTrue(BelibayarService::callbackAmountMatches([
            'amount' => 201400,
            'base_amount' => 200000,
            'merchant_fee' => 1400,
            'fee_bearer' => 'customer',
        ], 200000));

        $this->assertTrue(BelibayarService::callbackAmountMatches([
            'amount' => 200000,
        ], 200000));

        $this->assertFalse(BelibayarService::callbackAmountMatches([
            'amount' => 200000,
            'base_amount' => 199000,
        ], 200000));

        $this->assertFalse(BelibayarService::callbackAmountMatches([], 200000));
    }

    public function test_belibayar_callback_transitions_allow_late_paid_only(): void
    {
        $this->assertTrue(BelibayarService::shouldProcessCallbackTransition('pending', 'paid'));
        $this->assertTrue(BelibayarService::shouldProcessCallbackTransition('expired', 'paid'));
        $this->assertTrue(BelibayarService::shouldProcessCallbackTransition('failed', 'paid'));
        $this->assertTrue(BelibayarService::shouldProcessCallbackTransition('pending', 'expired'));
        $this->assertTrue(BelibayarService::shouldProcessCallbackTransition('pending', 'cancelled'));

        $this->assertFalse(BelibayarService::shouldProcessCallbackTransition('paid', 'paid'));
        $this->assertFalse(BelibayarService::shouldProcessCallbackTransition('paid', 'expired'));
        $this->assertFalse(BelibayarService::shouldProcessCallbackTransition('expired', 'expired'));
        $this->assertFalse(BelibayarService::shouldProcessCallbackTransition('expired', 'cancelled'));
        $this->assertFalse(BelibayarService::shouldProcessCallbackTransition('failed', 'expired'));
        $this->assertFalse(BelibayarService::shouldProcessCallbackTransition('pending', 'unknown'));
    }

    public function test_belibayar_qris_requests_ninety_day_maximum_expiry(): void
    {
        $now = 1_800_000_000;

        $this->assertSame(90, BelibayarService::QRIS_EXPIRY_DAYS);
        $this->assertSame($now + (90 * 24 * 60 * 60), BelibayarService::qrisExpiryTimestamp($now));
    }

    public function test_expired_belibayar_qris_is_renewed_without_spam_loop(): void
    {
        $this->assertTrue(BelibayarService::shouldAutoRenewExpiredPayment(1));
        $this->assertTrue(BelibayarService::shouldAutoRenewExpiredPayment(2));
        $this->assertFalse(BelibayarService::shouldAutoRenewExpiredPayment(3));
        $this->assertFalse(BelibayarService::shouldAutoRenewExpiredPayment(10));
    }

    public function test_belibayar_reference_is_deterministic_per_order_attempt_and_amount(): void
    {
        $first = BelibayarService::deterministicReference('ORDER12345', 1, 200000);

        $this->assertSame($first, BelibayarService::deterministicReference('ORDER12345', 1, 200000));
        $this->assertNotSame($first, BelibayarService::deterministicReference('ORDER12345', 2, 200000));
        $this->assertNotSame($first, BelibayarService::deterministicReference('ORDER12345', 1, 250000));
        $this->assertMatchesRegularExpression('/^WRTX-[A-F0-9]{20}$/', $first);
    }
}
