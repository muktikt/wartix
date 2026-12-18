<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Scopes\HideUnlinkedOrdersScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TelegramLinkController extends Controller
{
    public function verify(Request $request)
    {
        $secret   = Setting::get('n8n_webhook_secret', '');
        $incoming = $request->header('X-Wartix-Secret', '');

        if (!$secret || !hash_equals($secret, $incoming)) {
            return response()->json(['valid' => false, 'message' => 'Unauthorized'], 401);
        }

        $request->validate([
            'token'   => 'required|string',
            'chat_id' => 'required|string',
        ]);

        $token = $request->input('token');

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
                    ? 'Waktu konfirmasi Telegram telah berakhir (lebih dari 10 menit) atau order sudah dibatalkan.' 
                    : 'Token ini sudah pernah digunakan atau order sudah tidak aktif.',
            ]);
        }

        // Aktifkan order: pindah dari pending_link -> waiting, simpan chat_id
        $order->update([
            'telegram_chat_id'   => $request->input('chat_id'),
            'telegram_user_id'   => $request->input('telegram_user_id'),
            'telegram_username'  => $request->input('telegram_username') ?: $order->telegram_username,
            'telegram_linked_at' => now(),
            'telegram_link_token' => null,
            'order_status'       => 'waiting',
        ]);

        // Invalidate cache supaya stats admin & home langsung update
        Cache::forget('active_events');
        Cache::forget('home_stats');

        Log::info("Telegram link verified, order activated: {$order->order_code}");

        $adminUsername = Setting::get('telegram_admin_username', 'admin_wartix');

        return response()->json([
            'valid' => true,
            'order' => [
                'order_code'       => $order->order_code,
                'event_title'      => $order->event->title ?? '-',
                'phase_name'       => $order->salePhase->name ?? '-',
                'category_name'    => $order->ticketCategory->name ?? '-',
                'qty'              => $order->qty,
                'grand_total'      => $order->grand_total,
                'full_name'        => $order->full_name,
                // Teks siap kirim, sudah diformat sesuai platform event ini
                // (gelar untuk tiket.com/goers, tanggal lahir untuk loket, dst).
                'confirmation_text' => $order->buildTelegramConfirmationMessage(),
            ],
            'admin_username' => $adminUsername,
        ]);
    }
}