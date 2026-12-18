<?php

namespace App\Console\Commands;

use App\Jobs\CreateDompetxPayment;
use App\Jobs\SendTelegramNotification;
use App\Jobs\SendWhatsAppNotification;
use App\Models\Order;
use App\Models\PaymentLog;
use App\Services\BelibayarService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CheckExpiredPayments extends Command
{
    protected $signature = 'wartix:check-expired-payments';
    protected $description = 'Check and update expired payments';

    public function handle(): void
    {
        $expiredLogIds = PaymentLog::where('status', 'pending')
            ->whereNotNull('expired_at')
            ->where('expired_at', '<', now())
            ->orderBy('id')
            ->pluck('id');

        $expiredCount = 0;

        foreach ($expiredLogIds as $paymentLogId) {
            $result = DB::transaction(function () use ($paymentLogId) {
                $paymentLog = PaymentLog::whereKey($paymentLogId)
                    ->lockForUpdate()
                    ->first();

                if (!$paymentLog
                    || $paymentLog->status !== 'pending'
                    || !$paymentLog->expired_at
                    || $paymentLog->expired_at->isFuture()) {
                    return null;
                }

                $order = Order::whereKey($paymentLog->order_id)
                    ->lockForUpdate()
                    ->first();

                $paymentLog->update(['status' => 'expired']);

                if (!$order) {
                    return [
                        'order' => null,
                        'reference' => $paymentLog->payment_reference,
                        'notify' => false,
                        'renew' => false,
                    ];
                }

                // A paid callback wins over the scheduler. Expired is not
                // final for Belibayar, but it must never overwrite paid.
                if ($order->payment_status === 'paid') {
                    return [
                        'order' => $order,
                        'reference' => $paymentLog->payment_reference,
                        'notify' => false,
                        'renew' => false,
                    ];
                }

                if ($paymentLog->provider === 'belibayar') {
                    // Only this QRIS charge expired. The fee invoice remains
                    // pending until paid, and a replacement QRIS is queued.
                    $order->update(['payment_status' => 'pending']);

                    $recentPaymentCount = PaymentLog::where('order_id', $order->id)
                        ->where('provider', 'belibayar')
                        ->where('created_at', '>=', now()->subDay())
                        ->count();

                    return [
                        'order' => $order,
                        'reference' => $paymentLog->payment_reference,
                        'notify' => false,
                        'renew' => BelibayarService::shouldAutoRenewExpiredPayment($recentPaymentCount),
                    ];
                }

                $shouldNotify = in_array($order->payment_status, ['unpaid', 'pending'], true);

                if ($shouldNotify) {
                    $order->update(['payment_status' => 'expired']);
                }

                return [
                    'order' => $order,
                    'reference' => $paymentLog->payment_reference,
                    'notify' => $shouldNotify,
                    'renew' => false,
                ];
            });

            if (!$result) {
                continue;
            }

            $expiredCount++;

            if (($result['renew'] ?? false) && $result['order']) {
                dispatch(new CreateDompetxPayment($result['order']->id, true))
                    ->delay(now()->addMinutes(5));
            } elseif ($result['notify'] && $result['order']) {
                $this->notifyExpired($result['order']);
            }

            Log::info("Payment expired: {$result['reference']}");
        }

        $this->info("Checked {$expiredCount} expired payments.");
    }

    private function notifyExpired(Order $order): void
    {
        if ($order->notification_channel === 'whatsapp' && $order->whatsapp_number) {
            dispatch(new SendWhatsAppNotification([
                'type' => 'payment_expired',
                'order_id' => $order->id,
                'order_code' => $order->order_code,
                'phone' => $order->whatsapp_number,
            ]));
            return;
        }

        $chatId = $order->telegram_chat_id
            ?? $order->telegramConnection?->telegram_chat_id;

        if ($chatId) {
            dispatch(new SendTelegramNotification([
                'type' => 'payment_expired',
                'order_id' => $order->id,
                'order_code' => $order->order_code,
                'chat_id' => $chatId,
            ]));
        }
    }
}
