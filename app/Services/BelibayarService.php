<?php
namespace App\Services;

use App\Models\Order;
use App\Models\PaymentLog;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BelibayarService
{
    private string $apiKey;
    private string $secretKey;
    private string $webhookSecret;
    private string $mode;
    private string $baseUrl = 'https://api.belibayar.id';

    public function __construct()
    {
        $this->apiKey        = (string) (Setting::get('belibayar_api_key') ?: env('BELIBAYAR_API_KEY', ''));
        $this->secretKey     = (string) (Setting::get('belibayar_secret_key') ?: env('BELIBAYAR_SECRET_KEY', ''));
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

    public function createPayment(Order $order): ?array
    {
        if (!$this->apiKey || !$this->secretKey) {
            Log::warning('Belibayar API key or secret key not configured');
            return null;
        }

        $reference = 'WRTX-' . strtoupper(Str::random(12));
        $expiredMinutes = (int) (Setting::get('payment_expired_minutes') ?: env('DOMPETX_EXPIRED_MINUTES', 10));
        $expiredTime = now()->addMinutes(max(1, $expiredMinutes))->timestamp;

        $payload = [
            'reference'      => $reference,
            'amount'         => (int) $order->grand_total,
            'pay_method'     => [
                'method' => 'qris',
            ],
            'static_qr'      => false,
            'customer_name'  => $order->full_name,
            'customer_email' => $order->email,
            'expired_time'   => $expiredTime,
            'callback_url'   => url('/webhooks/belibayar/callback'),
        ];

        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = $this->signBody($rawBody);
        $endpoint = $this->baseUrl . $this->apiPrefix() . '/payment/charge';

        try {
            $response = Http::withHeaders([
                'X-Api-Key'    => $this->apiKey,
                'X-Signature'  => $signature,
                'Content-Type' => 'application/json',
            ])->withBody($rawBody, 'application/json')->post($endpoint);

            Log::info('Belibayar create payment response', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            $json = $response->json();

            if ($response->successful() && ($json['success'] ?? false) === true) {
                $data = $json['data'] ?? [];
                $qrisUrl = $data['qr_url'] ?? null;
                $expiredAt = isset($data['expired_at'])
                    ? Carbon::createFromTimestamp((int) $data['expired_at'])
                    : now()->addMinutes($expiredMinutes);

                PaymentLog::create([
                    'order_id'          => $order->id,
                    'provider'          => 'belibayar',
                    'payment_reference' => $reference,
                    'qris_url'          => $qrisUrl,
                    'amount'            => $order->grand_total,
                    'status'            => 'pending',
                    'expired_at'        => $expiredAt,
                ]);

                $order->update(['payment_status' => 'pending']);

                Log::info("Belibayar payment created: {$reference}");
                return $data;
            }

            Log::error('Belibayar create payment failed: ' . $response->body());
            return null;
        } catch (\Exception $e) {
            Log::error('Belibayar exception: ' . $e->getMessage());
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

        // Belibayar mengirim notifikasi penarikan & event lain ke callback_url yang sama.
        // Payload pembayaran tidak memiliki field `event`.
        if (array_key_exists('event', $data)) {
            Log::info('Belibayar non-payment webhook received', [
                'event'  => $data['event'] ?? null,
                'status' => $data['status'] ?? null,
            ]);
            return ['ok' => true, 'status_code' => 200, 'message' => 'Event acknowledged'];
        }

        $reference = $data['reference'] ?? null;
        $status    = $data['status'] ?? null;

        if (!$reference || !$status) {
            Log::warning('Belibayar callback: missing reference or status', $data);
            return ['ok' => false, 'status_code' => 422, 'message' => 'Missing reference or status'];
        }

        $paymentLog = PaymentLog::where('payment_reference', $reference)->first();

        if (!$paymentLog) {
            Log::warning("Belibayar callback: payment log not found for {$reference}");
            return ['ok' => false, 'status_code' => 404, 'message' => 'Payment log not found'];
        }

        // Idempotensi: jika sudah paid, balas 200 tanpa memproses ulang.
        if ($paymentLog->status === 'paid') {
            Log::info("Belibayar callback: already paid {$reference}");
            return ['ok' => true, 'status_code' => 200, 'message' => 'Already processed'];
        }

        $newStatus = match ($status) {
            'paid'      => 'paid',
            'expired'   => 'expired',
            'cancelled' => 'failed',
            default     => 'pending',
        };

        $paidAt = null;
        if ($status === 'paid') {
            $paidAt = isset($data['paid_at'])
                ? Carbon::createFromTimestamp((int) $data['paid_at'])
                : now();
        }

        $paymentLog->update([
            'status'           => $newStatus,
            'paid_at'          => $paidAt,
            'callback_payload' => $data,
        ]);

        $order = $paymentLog->order;
        if (!$order) {
            return ['ok' => false, 'status_code' => 404, 'message' => 'Order not found'];
        }

        if ($status === 'paid') {
            $order->update(['payment_status' => 'paid']);
            $this->handlePaid($order);
        } elseif ($status === 'expired' && $order->payment_status !== 'paid') {
            $order->update(['payment_status' => 'expired']);
            $this->handleExpired($order);
        } elseif ($status === 'cancelled' && $order->payment_status !== 'paid') {
            $order->update(['payment_status' => 'failed']);
        }

        broadcast(new \App\Events\PaymentStatusUpdated($order))->toOthers();

        Log::info("Belibayar callback processed: {$reference} -> {$newStatus}");
        return ['ok' => true, 'status_code' => 200, 'message' => 'ok'];
    }

    private function handlePaid(Order $order): void
    {
        if ($order->notification_channel === 'whatsapp' && $order->whatsapp_number) {
            dispatch(new \App\Jobs\SendWhatsAppNotification([
                'type'       => 'payment_paid',
                'order_id'   => $order->id,
                'order_code' => $order->order_code,
                'phone'      => $order->whatsapp_number,
            ]));
        } else {
            $chatId = $this->getChatId($order);

            if ($chatId) {
                dispatch(new \App\Jobs\SendTelegramNotification([
                    'type'       => 'payment_paid',
                    'order_id'   => $order->id,
                    'order_code' => $order->order_code,
                    'chat_id'    => $chatId,
                ]));
            }
        }

        dispatch(new \App\Jobs\TriggerN8nWebhook([
            'event_type' => 'payment_paid',
            'order_id'   => $order->id,
            'order_code' => $order->order_code,
            'amount'     => $order->grand_total,
        ]));

        \App\Models\AdminNotification::notifyPaymentPaid($order);
    }

    private function handleExpired(Order $order): void
    {
        if ($order->notification_channel === 'whatsapp' && $order->whatsapp_number) {
            dispatch(new \App\Jobs\SendWhatsAppNotification([
                'type'       => 'payment_expired',
                'order_id'   => $order->id,
                'order_code' => $order->order_code,
                'phone'      => $order->whatsapp_number,
            ]));
            return;
        }

        $chatId = $this->getChatId($order);

        if ($chatId) {
            dispatch(new \App\Jobs\SendTelegramNotification([
                'type'       => 'payment_expired',
                'order_id'   => $order->id,
                'order_code' => $order->order_code,
                'chat_id'    => $chatId,
            ]));
        }
    }

    private function getChatId(Order $order): ?string
    {
        return $order->telegram_chat_id
            ?? $order->telegramConnection?->telegram_chat_id
            ?? null;
    }
}
