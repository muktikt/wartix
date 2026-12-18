<?php
namespace App\Jobs;

use App\Models\Order;
use App\Models\PaymentLog;
use App\Services\BelibayarService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CreateDompetxPayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 30;

    public function __construct(public int $orderId, public bool $isRenewal = false) {}

    public function handle(BelibayarService $belibayar, TelegramService $telegram): void
    {
        $order = Order::with(['event', 'salePhase', 'ticketCategory'])->find($this->orderId);

        if (!$order) {
            Log::warning("CreatePaymentQris: order {$this->orderId} not found");
            return;
        }

        if ($order->payment_status === 'paid') {
            Log::info("CreatePaymentQris: order {$order->order_code} already paid");
            return;
        }

        if ($order->order_status !== 'success') {
            Log::info("CreatePaymentQris: order {$order->order_code} is not success, skip payment creation");
            return;
        }

        // Cegah pembuatan payment dobel kalau job ini di-retry / dipanggil ulang.
        $existingPending = PaymentLog::where('order_id', $order->id)
            ->where('provider', 'belibayar')
            ->where('status', 'pending')
            ->where(function ($query) {
                // Legacy rows may have a null expiry; treat them as active
                // rather than creating a second charge.
                $query->whereNull('expired_at')->orWhere('expired_at', '>', now());
            })
            ->latest()
            ->first();

        if ($existingPending) {
            Log::info("CreatePaymentQris: pending payment already exists for order {$order->order_code}");
            return;
        }

        $isWhatsApp = $order->notification_channel === 'whatsapp' && !empty($order->whatsapp_number);
        $chatId     = $order->telegram_chat_id
            ?? $order->telegramConnection?->telegram_chat_id;

        if (!$isWhatsApp && !$chatId) {
            Log::warning("CreatePaymentQris: no notification target for order {$order->order_code}, skip payment creation");
            return;
        }

        $paymentData = $belibayar->createPayment($order);

        if (($paymentData['existing_payment'] ?? false) === true) {
            Log::info("CreatePaymentQris: existing payment kept for order {$order->order_code}");
            return;
        }

        if (!$paymentData) {
            Log::error("CreatePaymentQris: failed for order {$order->order_code}");

            if ($isWhatsApp) {
                dispatch(new SendWhatsAppNotification([
                    'type'       => 'payment_fallback',
                    'order_id'   => $order->id,
                    'order_code' => $order->order_code,
                    'phone'      => $order->whatsapp_number,
                ]));
            } else {
                $telegram->sendMessage($chatId,
                    "⚠️ <b>Info Pembayaran — Warindong</b>\n\n" .
                    "Tiket untuk order <code>{$order->order_code}</code> berhasil!\n\n" .
                    "Silakan hubungi admin untuk informasi pembayaran."
                );
            }
            return;
        }

        $qrisUrl = $paymentData['qr_url']
            ?? $paymentData['qris_url']
            ?? $paymentData['payment_url']
            ?? $paymentData['data']['qr_url']
            ?? $paymentData['data']['qris_url']
            ?? null;

        if ($isWhatsApp) {
            dispatch(new SendWhatsAppNotification([
                'type'       => $this->isRenewal ? 'payment_qris_renewal' : 'payment_qris',
                'order_id'   => $order->id,
                'order_code' => $order->order_code,
                'phone'      => $order->whatsapp_number,
                'qris_url'   => $qrisUrl,
            ]));

            Log::info("CreatePaymentQris (WhatsApp): success for order {$order->order_code}");
            return;
        }

        dispatch(new SendTelegramNotification([
            'type'     => 'payment_info',
            'order_id' => $order->id,
            'chat_id'  => $chatId,
        ]));

        if ($qrisUrl) {
            sleep(2);
            $telegram->sendPhoto(
                $chatId,
                $qrisUrl,
                "Scan QRIS untuk membayar fee jasa Warindong\n" .
                "Order: {$order->order_code}\n" .
                "Total: Rp " . number_format($order->grand_total)
            );
        }

        Log::info("CreatePaymentQris: success for order {$order->order_code}");
    }
}