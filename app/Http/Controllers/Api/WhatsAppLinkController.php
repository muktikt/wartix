<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Scopes\HideUnlinkedOrdersScope;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class WhatsAppLinkController extends Controller
{
    public function verify(Request $request)
    {
        $secret   = Setting::get('n8n_webhook_secret', '');
        $incoming = $request->header('X-Wartix-Secret', '');

        if ($secret && !hash_equals($secret, $incoming)) {
            return response()->json(['valid' => false, 'message' => 'Unauthorized'], 401);
        }

        $request->validate([
            'token'  => 'nullable|string',
            'message' => 'nullable|string',
            'sender' => 'required|string',
        ]);

        $rawInput = trim((string) ($request->input('token') ?: $request->input('message', '')));
        $token    = $this->extractToken($rawInput);

        if (!$token) {
            return response()->json([
                'valid'   => false,
                'message' => 'Token konfirmasi tidak ditemukan. Pastikan kamu mengirim pesan token dari halaman Warindong tanpa mengubah kodenya.',
            ]);
        }

        $sender = $this->normalizePhone((string) $request->input('sender'));

        Order::cancelExpiredUnlinkedOrders();

        $order = Order::withoutGlobalScope(HideUnlinkedOrdersScope::class)
            ->where('telegram_link_token', $token)
            ->with(['event', 'salePhase', 'ticketCategory', 'categoryChoices.ticketCategory'])
            ->first();

        if (!$order) {
            return response()->json([
                'valid'   => false,
                'message' => 'Token tidak ditemukan. Pastikan kamu klik link dari halaman Warindong.',
            ]);
        }

        if ($order->order_status !== 'pending_link') {
            return response()->json([
                'valid'   => false,
                'message' => $order->order_status === 'cancelled'
                    ? 'Waktu konfirmasi telah berakhir (lebih dari 10 menit) atau order sudah dibatalkan.'
                    : 'Token ini sudah pernah digunakan atau order sudah tidak aktif.',
            ]);
        }

        $order->update([
            'notification_channel' => 'whatsapp',
            'whatsapp_number'      => $sender,
            'telegram_linked_at'   => now(),
            'order_status'         => 'waiting',
        ]);

        Cache::forget('active_events');
        Cache::forget('home_stats');

        Log::info("WhatsApp link verified, order activated: {$order->order_code} ({$sender})");

        return response()->json([
            'valid'  => true,
            'sender' => $sender,
            'order'  => [
                'order_code'        => $order->order_code,
                'event_title'       => $order->event->title ?? '-',
                'phase_name'        => $order->salePhase->name ?? '-',
                'category_name'     => $order->ticketCategory->name ?? '-',
                'qty'               => $order->qty,
                'grand_total'       => $order->grand_total,
                'full_name'         => $order->full_name,
                'confirmation_text' => $order->buildWhatsAppConfirmationMessage(),
            ],
        ]);
    }

    private function extractToken(string $text): ?string
    {
        if (preg_match('/[a-z0-9]+-wrtx\d+/i', $text, $matches)) {
            return strtolower($matches[0]);
        }
        return null;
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
