<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\Order;
use App\Models\Setting;
use App\Models\SuccessLog;
use App\Services\SuccessfulCategoryMatcher;
use App\Services\SuccessOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SuccessReportController extends Controller
{
    public function handle(
        Request $request,
        SuccessfulCategoryMatcher $matcher,
        SuccessOrderService $successOrders,
    ) {
        $secret = Setting::get('n8n_webhook_secret', '');
        $incoming = $request->header('X-Wartix-Secret', '');

        // Fail closed: an unconfigured secret must never authenticate a
        // request that can mark an order successful and trigger payment.
        if (!$secret || !hash_equals($secret, $incoming)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'email' => 'required|email',
            'status' => 'required|string|in:success',
            'keyword' => 'nullable|string|max:255',
            'package_name' => 'nullable|string|max:255',
            'raw_report' => 'nullable|string|max:5000',
        ]);

        $email = $validated['email'];
        $keyword = trim($validated['keyword'] ?? '');
        $packageName = trim($validated['package_name'] ?? '');
        $rawReport = $validated['raw_report'] ?? '';

        $result = DB::transaction(function () use (
            $email,
            $keyword,
            $packageName,
            $rawReport,
            $matcher,
            $successOrders,
        ) {
            $order = Order::where('email', $email)
                ->where('order_status', 'waiting')
                ->latest()
                ->lockForUpdate()
                ->first();

            $isExistingReview = false;

            if (!$order) {
                // A repeated report for an order already waiting for admin
                // review is idempotent. If the repeated report identifies
                // the category more clearly, it can still finalize below.
                $order = Order::where('email', $email)
                    ->where('order_status', 'processing')
                    ->where('category_review_required', true)
                    ->latest()
                    ->lockForUpdate()
                    ->first();
                $isExistingReview = $order !== null;
            }

            if (!$order) {
                return null;
            }

            $order->load(['event', 'salePhase', 'categoryChoices.ticketCategory']);

            $categories = $order->categoryChoices
                ->map(fn ($choice) => $choice->ticketCategory)
                ->filter()
                ->values();

            if ($categories->isEmpty()) {
                return null;
            }

            $match = $matcher->match($categories, $keyword, $packageName, $rawReport);
            $matchedCategory = $match['category'];

            if (!$matchedCategory) {
                $reason = $match['reason']
                    ?? 'Kategori sukses tidak dikenali dari laporan bot.';

                $order->forceFill([
                    'order_status' => 'processing',
                    'category_review_required' => true,
                    'category_review_reason' => $reason,
                    'success_report_keyword' => $keyword !== '' ? $keyword : null,
                    'success_report_package_name' => $packageName !== '' ? $packageName : null,
                    'success_report_raw' => $rawReport !== '' ? $rawReport : null,
                    'success_reported_at' => $order->success_reported_at ?? now(),
                ])->save();

                SuccessLog::updateOrCreate(
                    ['order_id' => $order->id],
                    [
                        'event_id' => $order->event_id,
                        'sale_phase_id' => $order->sale_phase_id,
                        'ticket_category_id' => null,
                        'email' => $order->email,
                        'username' => $order->telegram_username,
                        'qty' => $order->qty,
                        'status' => 'needs_review',
                        'raw_report' => $rawReport !== '' ? $rawReport : null,
                    ]
                );

                if (!$isExistingReview) {
                    AdminNotification::notifyCategoryReviewRequired($order);
                }

                return [
                    'type' => 'needs_review',
                    'order' => $order,
                    'reason' => $reason,
                ];
            }

            $log = $successOrders->finalize($order, $matchedCategory, $rawReport);

            return [
                'type' => 'success',
                'order' => $order,
                'log' => $log,
                'category' => $matchedCategory,
            ];
        });

        if (!$result) {
            Log::warning('SuccessReport: no waiting order for submitted email');

            return response()->json([
                'found' => false,
                'message' => 'Tidak ada order aktif untuk email tersebut',
            ], 404);
        }

        $order = $result['order'];

        if ($result['type'] === 'needs_review') {
            Log::info("SuccessReport: order {$order->order_code} needs category review");

            return response()->json([
                'found' => true,
                'needs_review' => true,
                'order_code' => $order->order_code,
                'category_name' => null,
                'grand_total' => null,
                'chat_id' => $order->telegram_chat_id,
                'message' => 'Kategori sukses belum teridentifikasi; order ditandai untuk review admin dan QRIS ditahan.',
            ]);
        }

        $matchedCategory = $result['category'];

        Log::info("SuccessReport: order {$order->order_code} marked success");

        return response()->json([
            'found' => true,
            'needs_review' => false,
            'order_code' => $order->order_code,
            'category_name' => $matchedCategory->name,
            'grand_total' => $order->grand_total,
            'chat_id' => $order->telegram_chat_id,
        ]);
    }
}
