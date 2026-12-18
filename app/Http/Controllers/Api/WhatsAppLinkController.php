<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Scopes\HideUnlinkedOrdersScope;
use App\Models\Setting;
use App\Services\OrderLinkTokenExtractor;
use App\Services\WhatsAppWebhookSecretVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WhatsAppLinkController extends Controller
{
    public function verify(
        Request $request,
        OrderLinkTokenExtractor $tokenExtractor,
        WhatsAppWebhookSecretVerifier $secretVerifier,
    ) {
        $whatsappSecret = (string) (Setting::get('n8n_whatsapp_webhook_secret')
            ?: env('N8N_WHATSAPP_WEBHOOK_SECRET', ''));
        $mainN8nSecret = (string) (Setting::get('n8n_webhook_secret')
            ?: env('N8N_WEBHOOK_SECRET', ''));

        if (!$secretVerifier->isValid(
            $request->header('X-Wartix-Secret', ''),
            $whatsappSecret,
            $mainN8nSecret,
        )) {
            return response()->json(['valid' => false, 'message' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'token' => 'nullable|string|max:500',
            'message' => 'nullable|string|max:5000',
            'sender' => 'required|string|max:64',
        ]);

        $rawInput = trim((string) (($validated['token'] ?? '') ?: ($validated['message'] ?? '')));
        $token = $tokenExtractor->extract($rawInput);

        if (!$token) {
            return response()->json([
                'valid' => false,
                'message' => 'Token konfirmasi tidak ditemukan. Pastikan kamu mengirim pesan token dari halaman Warindong tanpa mengubah kodenya.',
            ]);
        }

        $sender = $this->normalizePhone((string) $validated['sender']);
        if (!preg_match('/^\d{10,15}$/', $sender)) {
            return response()->json([
                'valid' => false,
                'message' => 'Nomor WhatsApp pengirim tidak valid.',
            ], 422);
        }

        Order::cancelExpiredUnlinkedOrders();

        $result = DB::transaction(function () use ($token, $sender) {
            $order = Order::withoutGlobalScope(HideUnlinkedOrdersScope::class)
                ->where('telegram_link_token', $token)
                ->lockForUpdate()
                ->first();

            if (!$order) {
                return ['state' => 'not_found', 'order' => null];
            }

            if ($order->order_status !== 'pending_link') {
                return ['state' => $order->order_status, 'order' => $order];
            }

            $order->forceFill([
                'notification_channel' => 'whatsapp',
                'whatsapp_number' => $sender,
                'telegram_linked_at' => now(),
                'telegram_link_token' => null,
                'order_status' => 'waiting',
            ])->save();

            $order->load(['event', 'salePhase', 'ticketCategory', 'categoryChoices.ticketCategory']);

            return ['state' => 'waiting', 'order' => $order];
        });

        $order = $result['order'];

        if (!$order) {
            return response()->json([
                'valid' => false,
                'message' => 'Token tidak ditemukan. Pastikan kamu klik link dari halaman Warindong.',
            ]);
        }

        if ($result['state'] !== 'waiting') {
            return response()->json([
                'valid' => false,
                'message' => $result['state'] === 'cancelled'
                    ? 'Waktu konfirmasi telah berakhir (lebih dari 10 menit) atau order sudah dibatalkan.'
                    : 'Token ini sudah pernah digunakan atau order sudah tidak aktif.',
            ]);
        }

        Cache::forget('active_events');
        Cache::forget('home_stats');

        Log::info("WhatsApp link verified, order activated: {$order->order_code}");

        return response()->json([
            'valid' => true,
            'sender' => $sender,
            'order' => [
                'order_code' => $order->order_code,
                'event_title' => $order->event->title ?? '-',
                'phase_name' => $order->salePhase->name ?? '-',
                'category_name' => $order->ticketCategory->name ?? '-',
                'qty' => $order->qty,
                'grand_total' => $order->grand_total,
                'full_name' => $order->full_name,
                'confirmation_text' => $order->buildWhatsAppConfirmationMessage(),
            ],
        ]);
    }

    private function normalizePhone(string $phone): string
    {
        // Buang suffix JID WhatsApp jika ada (mis. 62812xxx@s.whatsapp.net)
        $phone = explode('@', $phone)[0];
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        return $digits;
    }
}
