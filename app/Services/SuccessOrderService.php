<?php

namespace App\Services;

use App\Events\SuccessLogAdminCreated;
use App\Events\SuccessLogCreated;
use App\Jobs\CreateDompetxPayment;
use App\Jobs\SendTelegramNotification;
use App\Models\AdminNotification;
use App\Models\Order;
use App\Models\SuccessLog;
use App\Models\TicketCategory;
use DomainException;
use Illuminate\Support\Facades\DB;

class SuccessOrderService
{
    /**
     * Calculate the final amounts for the category that actually succeeded.
     *
     * @return array{service_fee_total: int, ticket_price_total: int, grand_total: int}
     */
    public function totals(Order $order, TicketCategory $category): array
    {
        $qty = max(0, (int) $order->qty);
        $serviceFeeTotal = (int) $category->fee_per_ticket * $qty;
        $ticketPriceTotal = 0;
        $grandTotal = $serviceFeeTotal;

        if ($category->payment_mode === 'full_payment') {
            $ticketPriceTotal = (int) $category->ticket_price * $qty;
            $grandTotal = $serviceFeeTotal + $ticketPriceTotal;
        } elseif ($category->payment_mode === 'custom_payment') {
            $grandTotal = $category->custom_payment_amount !== null
                ? (int) $category->custom_payment_amount
                : $serviceFeeTotal;
        }

        return [
            'service_fee_total' => $serviceFeeTotal,
            'ticket_price_total' => $ticketPriceTotal,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * Mark an order successful using the confirmed successful category.
     *
     * The caller is responsible for locking the order row when this is
     * invoked from a webhook or admin action. Notifications, broadcasts,
     * and QRIS creation are deferred until the surrounding transaction
     * commits so queued jobs cannot read a half-updated order.
     */
    public function finalize(
        Order $order,
        TicketCategory $category,
        ?string $rawReport = null,
    ): SuccessLog {
        $existingLog = SuccessLog::where('order_id', $order->id)
            ->latest()
            ->first();

        if ($order->order_status === 'success') {
            if ($existingLog && (int) $order->ticket_category_id === (int) $category->id) {
                return $existingLog;
            }

            throw new DomainException('Order sudah sukses dengan kategori lain.');
        }

        $totals = $this->totals($order, $category);
        $rawReport ??= $order->success_report_raw;

        $order->forceFill([
            'order_status' => 'success',
            'ticket_category_id' => $category->id,
            'service_fee_total' => $totals['service_fee_total'],
            'ticket_price_total' => $totals['ticket_price_total'],
            'grand_total' => $totals['grand_total'],
            'payment_mode' => $category->payment_mode,
            'category_review_required' => false,
            'category_review_reason' => null,
            'success_report_keyword' => null,
            'success_report_package_name' => null,
            'success_report_raw' => null,
            'success_reported_at' => $order->success_reported_at ?? now(),
        ])->save();

        $order->setRelation('ticketCategory', $category);
        $order->loadMissing(['event', 'salePhase']);

        $logData = [
            'event_id' => $order->event_id,
            'sale_phase_id' => $order->sale_phase_id,
            'ticket_category_id' => $category->id,
            'email' => $order->email,
            'username' => $order->telegram_username,
            'qty' => $order->qty,
            'status' => 'success',
            'raw_report' => $rawReport,
        ];

        if ($existingLog && $existingLog->status === 'needs_review') {
            $existingLog->update($logData);
            $log = $existingLog->fresh();
        } else {
            $log = SuccessLog::create([
                'order_id' => $order->id,
                ...$logData,
            ]);
        }

        AdminNotification::where('order_id', $order->id)
            ->where('type', 'category_review_required')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        DB::afterCommit(function () use ($log, $order) {
            broadcast(new SuccessLogCreated($log, $order))->toOthers();
            broadcast(new SuccessLogAdminCreated($log, $order))->toOthers();

            // WhatsApp combines the success message, fee breakdown, and
            // QRIS into one message in CreateDompetxPayment. Telegram
            // keeps its separate success notification.
            if ($order->notification_channel !== 'whatsapp' && $order->telegram_chat_id) {
                dispatch(new SendTelegramNotification([
                    'type' => 'success_notif',
                    'order_id' => $order->id,
                    'chat_id' => $order->telegram_chat_id,
                ]));
            }

            dispatch(new CreateDompetxPayment($order->id));
            AdminNotification::notifySuccessReport($order);
        });

        return $log;
    }
}
