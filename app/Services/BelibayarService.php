<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentLog;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class BelibayarService
{
    /**
     * Dynamic QRIS cannot be created without an expiry. Belibayar allows a
     * requested expiry of up to 90 days, so Wartix always asks for the
     * maximum and renews the QRIS if it eventually expires unpaid.
     */
    public const QRIS_EXPIRY_DAYS = 90;

    private const AUTO_RENEW_MAX_PAYMENTS_PER_DAY = 3;

    private string $apiKey;
    private string $secretKey;
    private string $webhookSecret;
    private string $mode;
    private string $baseUrl = 'https://api.belibayar.id';

    public function __construct()
    {
        $this->apiKey = (string) (Setting::get('belibayar_api_key') ?: env('BELIBAYAR_API_KEY', ''));
        $this->secretKey = (string) (Setting::get('belibayar_secret_key') ?: env('BELIBAYAR_SECRET_KEY', ''));
        $this->webhookSecret = (string) (Setting::get('belibayar_webhook_secret') ?: env('BELIBAYAR_WEBHOOK_SECRET', ''));

        $configuredMode = Setting::get('belibayar_mode') ?: env('BELIBAYAR_MODE', '');
        if ($configuredMode) {
            $this->mode = $configuredMode === 'sandbox' ? 'sandbox' : 'live';
        } else {
            $this->mode = str_starts_with($this->apiKey, 'byr_test_') ? 'sandbox' : 'live';
        }
    }

    private function apiPrefix(): string
    {
        return $this->mode === 'sandbox' ? '/direct/v1/sandbox' : '/direct/v1';
    }

    private function signBody(string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, $this->secretKey);
    }

    public static function qrisExpiryTimestamp(?int $now = null): int
    {
        return ($now ?? time()) + (self::QRIS_EXPIRY_DAYS * 24 * 60 * 60);
    }

    public static function shouldAutoRenewExpiredPayment(int $recentPaymentCount): bool
    {
        // Renew old short-lived QRIS charges too, but stop if Belibayar keeps
        // expiring replacements immediately; that needs admin attention
        // instead of repeatedly messaging the customer.
        return $recentPaymentCount < self::AUTO_RENEW_MAX_PAYMENTS_PER_DAY;
    }

    public static function deterministicReference(string $orderCode, int $attempt, int $amount): string
    {
        $hash = hash('sha256', implode('|', [$orderCode, $attempt, $amount]));

        return 'WRTX-' . strtoupper(substr($hash, 0, 20));
    }

    public static function callbackAmountMatches(array $data, int $expectedAmount): bool
    {
        $baseAmount = $data['base_amount'] ?? null;
        if ($baseAmount !== null) {
            return is_numeric($baseAmount) && (int) $baseAmount === $expectedAmount;
        }

        $amount = $data['amount'] ?? null;

        return is_numeric($amount) && (int) $amount === $expectedAmount;
    }

    public static function shouldProcessCallbackTransition(string $currentStatus, string $incomingStatus): bool
    {
        if ($currentStatus === 'paid') {
            return false;
        }

        if ($incomingStatus === 'paid') {
            // Belibayar can confirm a late payment after expired/cancelled.
            return in_array($currentStatus, ['unpaid', 'pending', 'expired', 'failed'], true);
        }

        if (in_array($incomingStatus, ['expired', 'cancelled'], true)) {
            return in_array($currentStatus, ['unpaid', 'pending'], true);
        }

        return false;
    }

    public function createPayment(Order $order): ?array
    {
        if (!$this->apiKey || !$this->secretKey) {
            Log::warning('Belibayar API key or secret key not configured');
            return null;
        }

        // The fee invoice stays payable until the customer pays. Dynamic
        // QRIS still needs an expiry at Belibayar, so request its documented
        // 90-day maximum instead of the old short payment_expired_minutes.
        $expiredMinutes = self::QRIS_EXPIRY_DAYS * 24 * 60;

        /*
         * Reserve the payment row before calling Belibayar. The order row
         * lock serializes concurrent queue workers, so a second worker sees
         * this pending reservation instead of creating another QRIS charge.
         */
        $reservation = DB::transaction(function () use ($order, $expiredMinutes) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->first();

            if (!$lockedOrder || $lockedOrder->payment_status === 'paid') {
                return ['state' => 'already_paid_or_missing'];
            }

            if ((int) $lockedOrder->grand_total <= 0) {
                return ['state' => 'invalid_amount'];
            }

            $existingPending = PaymentLog::where('order_id', $lockedOrder->id)
                ->where('provider', 'belibayar')
                ->where('status', 'pending')
                ->where(function ($query) {
                    $query->whereNull('expired_at')->orWhere('expired_at', '>', now());
                })
                ->latest()
                ->lockForUpdate()
                ->first();

            if ($existingPending) {
                return [
                    'state' => 'existing',
                    'payment_log' => $existingPending,
                ];
            }

            $attempt = PaymentLog::where('order_id', $lockedOrder->id)->count() + 1;
            $amount = (int) $lockedOrder->grand_total;
            $reference = self::deterministicReference($lockedOrder->order_code, $attempt, $amount);

            while (PaymentLog::where('payment_reference', $reference)->exists()) {
                $attempt++;
                $reference = self::deterministicReference($lockedOrder->order_code, $attempt, $amount);
            }

            $paymentLog = PaymentLog::create([
                'order_id' => $lockedOrder->id,
                'provider' => 'belibayar',
                'payment_reference' => $reference,
                'qris_url' => null,
                'amount' => $amount,
                'status' => 'pending',
                'expired_at' => now()->addMinutes($expiredMinutes),
            ]);

            $lockedOrder->update(['payment_status' => 'pending']);

            return [
                'state' => 'reserved',
                'payment_log' => $paymentLog,
                'order_code' => $lockedOrder->order_code,
                'full_name' => $lockedOrder->full_name,
                'email' => $lockedOrder->email,
                'amount' => $amount,
            ];
        });

        if ($reservation['state'] === 'existing') {
            $existing = $reservation['payment_log'];

            return [
                'existing_payment' => true,
                'reference' => $existing->payment_reference,
                'qr_url' => $existing->qris_url,
            ];
        }

        if ($reservation['state'] === 'invalid_amount') {
            Log::warning('Belibayar payment skipped: invalid order amount', [
                'order_code' => $order->order_code,
            ]);
            return null;
        }

        if ($reservation['state'] !== 'reserved') {
            return [
                'existing_payment' => true,
                'already_paid' => true,
            ];
        }

        /** @var PaymentLog $paymentLog */
        $paymentLog = $reservation['payment_log'];
        $reference = $paymentLog->payment_reference;
        $expiredTime = self::qrisExpiryTimestamp();

        $payload = [
            'reference' => $reference,
            'amount' => $reservation['amount'],
            'pay_method' => [
                'method' => 'qris',
            ],
            'static_qr' => false,
            'customer_name' => $reservation['full_name'],
            'customer_email' => $reservation['email'],
            'expired_time' => $expiredTime,
            'callback_url' => url('/webhooks/belibayar/callback'),
        ];

        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = $this->signBody($rawBody);
        $endpoint = $this->baseUrl . $this->apiPrefix() . '/payment/charge';

        try {
            $response = Http::timeout(30)->withHeaders([
                'X-Api-Key' => $this->apiKey,
                'X-Signature' => $signature,
                'Content-Type' => 'application/json',
            ])->withBody($rawBody, 'application/json')->post($endpoint);

            Log::info('Belibayar create payment response received', [
                'status' => $response->status(),
                'reference' => $reference,
            ]);

            $json = $response->json();

            if ($response->successful() && is_array($json) && ($json['success'] ?? false) === true) {
                $data = is_array($json['data'] ?? null) ? $json['data'] : [];
                $qrisUrl = $data['qr_url'] ?? $data['qris_url'] ?? $data['payment_url'] ?? null;
                $providerTransactionId = $this->providerTransactionId($data);
                $expiredAt = $this->parseProviderExpiry($data['expired_at'] ?? null, $expiredMinutes);

                DB::transaction(function () use ($paymentLog, $qrisUrl, $providerTransactionId, $expiredAt) {
                    $lockedLog = PaymentLog::whereKey($paymentLog->id)->lockForUpdate()->first();
                    if (!$lockedLog) {
                        return;
                    }

                    // A callback may theoretically arrive before this update.
                    // Never downgrade a paid log back to pending.
                    $updates = [
                        'qris_url' => $qrisUrl,
                        'expired_at' => $expiredAt,
                        'status' => $lockedLog->status === 'paid' ? 'paid' : 'pending',
                    ];

                    if ($this->hasProviderTransactionIdColumn()) {
                        $updates['provider_transaction_id'] = $providerTransactionId
                            ?: $lockedLog->provider_transaction_id;
                    }

                    $lockedLog->forceFill($updates)->save();

                    $lockedOrder = Order::whereKey($lockedLog->order_id)->lockForUpdate()->first();
                    if ($lockedOrder && $lockedOrder->payment_status !== 'paid') {
                        $lockedOrder->update(['payment_status' => 'pending']);
                    }
                });

                Log::info("Belibayar payment created: {$reference}");

                return array_merge($data, [
                    'existing_payment' => false,
                    'reference' => $reference,
                    'qr_url' => $qrisUrl,
                ]);
            }

            $errorCode = null;
            if (is_array($json)) {
                $candidate = $json['error_code'] ?? $json['code'] ?? null;
                if (is_string($candidate) || is_numeric($candidate)) {
                    $errorCode = substr((string) $candidate, 0, 64);
                }
            }

            $this->markReservationFailed($paymentLog);

            Log::error('Belibayar create payment failed', [
                'status' => $response->status(),
                'reference' => $reference,
                'error_code' => $errorCode,
            ]);

            return null;
        } catch (\Throwable $e) {
            /*
             * The charge outcome is unknown after a transport failure. Keep
             * the reservation pending until expiry so a retry cannot create
             * a second charge while Belibayar may already have accepted it.
             */
            Log::error('Belibayar create payment outcome unknown', [
                'reference' => $reference,
                'exception' => $e::class,
            ]);

            return null;
        }
    }

    public function verifyCallback(string $rawBody, string $signature): bool
    {
        if (!$this->webhookSecret || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $this->webhookSecret);

        return hash_equals($expected, $signature);
    }

    /**
     * @return array{ok: bool, status_code: int, message: string}
     */
    public function handleCallback(array $data, string $rawBody, string $signature): array
    {
        if (!$this->verifyCallback($rawBody, $signature)) {
            Log::warning('Belibayar callback: invalid signature');
            return ['ok' => false, 'status_code' => 401, 'message' => 'Invalid signature'];
        }

        if (array_key_exists('event', $data)) {
            $event = is_string($data['event']) ? substr($data['event'], 0, 80) : 'unknown';
            Log::info('Belibayar non-payment webhook acknowledged', ['event' => $event]);

            return ['ok' => true, 'status_code' => 200, 'message' => 'Event acknowledged'];
        }

        $reference = $data['reference'] ?? null;
        $status = $data['status'] ?? null;

        if (!is_string($reference) || $reference === ''
            || !is_string($status)
            || !in_array($status, ['paid', 'expired', 'cancelled'], true)) {
            Log::warning('Belibayar callback: missing or unknown reference/status');
            return ['ok' => false, 'status_code' => 422, 'message' => 'Missing or unknown reference or status'];
        }

        $result = DB::transaction(function () use ($data, $reference, $status) {
            $paymentLog = PaymentLog::where('payment_reference', $reference)
                ->lockForUpdate()
                ->first();

            if (!$paymentLog || $paymentLog->provider !== 'belibayar') {
                return [
                    'ok' => false,
                    'status_code' => 404,
                    'message' => 'Payment log not found',
                    'action' => null,
                    'order' => null,
                ];
            }

            if (!self::callbackAmountMatches($data, (int) $paymentLog->amount)) {
                Log::warning('Belibayar callback: amount mismatch', [
                    'reference' => $reference,
                ]);

                return [
                    'ok' => false,
                    'status_code' => 422,
                    'message' => 'Amount mismatch',
                    'action' => null,
                    'order' => null,
                ];
            }

            $providerTransactionId = $this->providerTransactionId($data);
            if ($this->hasProviderTransactionIdColumn()
                && $paymentLog->provider_transaction_id
                && $providerTransactionId
                && !hash_equals($paymentLog->provider_transaction_id, $providerTransactionId)) {
                Log::warning('Belibayar callback: transaction mismatch', [
                    'reference' => $reference,
                ]);

                return [
                    'ok' => false,
                    'status_code' => 422,
                    'message' => 'Transaction mismatch',
                    'action' => null,
                    'order' => null,
                ];
            }

            $order = Order::whereKey($paymentLog->order_id)->lockForUpdate()->first();
            if (!$order) {
                return [
                    'ok' => false,
                    'status_code' => 404,
                    'message' => 'Order not found',
                    'action' => null,
                    'order' => null,
                ];
            }

            if (!self::shouldProcessCallbackTransition($paymentLog->status, $status)) {
                if ($this->hasProviderTransactionIdColumn()
                    && !$paymentLog->provider_transaction_id
                    && $providerTransactionId) {
                    $paymentLog->update(['provider_transaction_id' => $providerTransactionId]);
                }

                return [
                    'ok' => true,
                    'status_code' => 200,
                    'message' => 'Already processed',
                    'action' => null,
                    'order' => null,
                ];
            }

            $previousOrderPaymentStatus = $order->payment_status;
            $newStatus = match ($status) {
                'paid' => 'paid',
                'expired' => 'expired',
                'cancelled' => 'failed',
            };

            $paidAt = $paymentLog->paid_at;
            if ($status === 'paid') {
                $paidAt = isset($data['paid_at']) && is_numeric($data['paid_at'])
                    ? Carbon::createFromTimestamp((int) $data['paid_at'])
                    : now();
            }

            $updates = [
                'status' => $newStatus,
                'paid_at' => $paidAt,
                'callback_payload' => $this->sanitizedCallbackPayload($data),
            ];

            if ($this->hasProviderTransactionIdColumn()) {
                $updates['provider_transaction_id'] = $providerTransactionId
                    ?: $paymentLog->provider_transaction_id;
            }

            $paymentLog->forceFill($updates)->save();

            if ($previousOrderPaymentStatus !== 'paid') {
                // Expired/cancelled only ends this QRIS charge, not the fee
                // invoice. The order remains pending until it is paid.
                $order->update([
                    'payment_status' => $status === 'paid' ? 'paid' : 'pending',
                ]);
            }

            $action = null;
            if ($status === 'paid' && $previousOrderPaymentStatus !== 'paid') {
                $action = 'paid';
            } elseif ($status === 'expired' && $previousOrderPaymentStatus !== 'paid') {
                $recentPaymentCount = PaymentLog::where('order_id', $order->id)
                    ->where('provider', 'belibayar')
                    ->where('created_at', '>=', now()->subDay())
                    ->count();

                if (self::shouldAutoRenewExpiredPayment($recentPaymentCount)) {
                    $action = 'renew';
                }
            }

            return [
                'ok' => true,
                'status_code' => 200,
                'message' => 'ok',
                'action' => $action,
                'order' => $order,
            ];
        });

        if ($result['ok'] && $result['order']) {
            $order = $result['order'];
            $action = $result['action'];

            DB::afterCommit(function () use ($order, $action) {
                broadcast(new \App\Events\PaymentStatusUpdated($order))->toOthers();

                if ($action === 'paid') {
                    $this->handlePaid($order);
                } elseif ($action === 'renew') {
                    $this->handleExpiredRenewal($order);
                }
            });
        }

        if ($result['ok']) {
            Log::info("Belibayar callback processed: {$reference} -> {$status}");
        }

        return [
            'ok' => $result['ok'],
            'status_code' => $result['status_code'],
            'message' => $result['message'],
        ];
    }

    private function hasProviderTransactionIdColumn(): bool
    {
        return Schema::hasColumn('payment_logs', 'provider_transaction_id');
    }

    private function markReservationFailed(PaymentLog $paymentLog): void
    {
        DB::transaction(function () use ($paymentLog) {
            $lockedLog = PaymentLog::whereKey($paymentLog->id)->lockForUpdate()->first();
            if (!$lockedLog || $lockedLog->status !== 'pending') {
                return;
            }

            $lockedLog->update(['status' => 'failed']);

            $order = Order::whereKey($lockedLog->order_id)->lockForUpdate()->first();
            if (!$order || $order->payment_status !== 'pending') {
                return;
            }

            $hasOtherPending = PaymentLog::where('order_id', $order->id)
                ->where('id', '!=', $lockedLog->id)
                ->where('status', 'pending')
                ->exists();

            if (!$hasOtherPending) {
                $order->update(['payment_status' => 'unpaid']);
            }
        });
    }

    private function providerTransactionId(array $data): ?string
    {
        $candidate = $data['transaction_id'] ?? $data['provider_transaction_id'] ?? null;
        if (!is_string($candidate) && !is_numeric($candidate)) {
            return null;
        }

        $candidate = trim((string) $candidate);

        return $candidate === '' ? null : substr($candidate, 0, 64);
    }

    private function parseProviderExpiry(mixed $value, int $fallbackMinutes): Carbon
    {
        if (is_numeric($value)) {
            return Carbon::createFromTimestamp((int) $value);
        }

        if (is_string($value) && trim($value) !== '') {
            try {
                return Carbon::parse($value);
            } catch (\Throwable) {
                // Fall through to the configured local expiry.
            }
        }

        return now()->addMinutes($fallbackMinutes);
    }

    private function sanitizedCallbackPayload(array $data): array
    {
        $allowed = [
            'reference',
            'transaction_id',
            'merchant_id',
            'method_api',
            'payment_method',
            'payment_channel',
            'amount',
            'base_amount',
            'merchant_fee',
            'fee_bearer',
            'net_credit',
            'status',
            'paid_at',
        ];

        return array_intersect_key($data, array_flip($allowed));
    }

    private function handlePaid(Order $order): void
    {
        if ($order->notification_channel === 'whatsapp' && $order->whatsapp_number) {
            dispatch(new \App\Jobs\SendWhatsAppNotification([
                'type' => 'payment_paid',
                'order_id' => $order->id,
                'order_code' => $order->order_code,
                'phone' => $order->whatsapp_number,
            ]));
        } else {
            $chatId = $this->getChatId($order);

            if ($chatId) {
                dispatch(new \App\Jobs\SendTelegramNotification([
                    'type' => 'payment_paid',
                    'order_id' => $order->id,
                    'order_code' => $order->order_code,
                    'chat_id' => $chatId,
                ]));
            }
        }

        dispatch(new \App\Jobs\TriggerN8nWebhook([
            'event_type' => 'payment_paid',
            'order_id' => $order->id,
            'order_code' => $order->order_code,
            'amount' => $order->grand_total,
        ]));

        \App\Models\AdminNotification::notifyPaymentPaid($order);
    }

    private function handleExpiredRenewal(Order $order): void
    {
        // Give a late paid callback a short window to arrive before issuing
        // a replacement QRIS for the same fee invoice.
        dispatch(new \App\Jobs\CreateDompetxPayment($order->id, true))
            ->delay(now()->addMinutes(5));

        Log::info("Belibayar QRIS expired; renewal queued for order {$order->order_code}");
    }

    private function getChatId(Order $order): ?string
    {
        return $order->telegram_chat_id
            ?? $order->telegramConnection?->telegram_chat_id
            ?? null;
    }
}
