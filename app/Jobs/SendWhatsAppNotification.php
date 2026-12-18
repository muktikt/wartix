<?php
namespace App\Jobs;

use App\Models\Order;
use App\Services\N8nService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendWhatsAppNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 15;

    public function __construct(public array $data) {}

    public function handle(N8nService $n8n): void
    {
        $type  = $this->data['type'] ?? '';
        $phone = $this->data['phone'] ?? null;

        if (!$phone) {
            Log::warning('WhatsApp notification: no phone number');
            return;
        }

        $payload = match ($type) {
            'payment_qris'     => $this->buildPaymentQrisPayload(false),
            'payment_qris_renewal' => $this->buildPaymentQrisPayload(true),
            'payment_fallback' => $this->buildPaymentFallbackPayload(),
            'payment_paid'     => $this->buildPaymentPaidPayload(),
            'payment_expired'  => $this->buildPaymentExpiredPayload(),
            default            => null,
        };

        if (!$payload) {
            Log::warning("Unknown or invalid WhatsApp notification type: {$type}");
            return;
        }

        $ok = $n8n->triggerWhatsApp($type, array_merge([
            'target' => $phone,
        ], $payload));

        if (!$ok) {
            $orderCode = $this->data['order_code'] ?? '-';
            Log::error("SendWhatsAppNotification failed for {$type}, order {$orderCode}");
        }
    }

    private function buildPaymentQrisPayload(bool $isRenewal = false): ?array
    {
        $order = Order::with(['event', 'salePhase', 'ticketCategory'])->find($this->data['order_id'] ?? 0);
        if (!$order) {
            return null;
        }

        $text = $isRenewal
            ? "💳 *Pengingat Pembayaran Fee — Warindong*\n\nQRIS sebelumnya sudah tidak berlaku, ini QRIS terbaru untuk order kamu.\n\n"
            : "✅ *Tiket Berhasil! — Warindong*\n\n";
        $text .= "Event: *{$order->event->title}*\n";
        $text .= "Phase: " . ($order->salePhase->name ?? '-') . "\n";
        $text .= "Kategori: " . ($order->ticketCategory->name ?? '-') . "\n";
        $text .= "Jumlah Tiket: {$order->qty}\n\n";
        $text .= "━━━━━━━━━━━━━━━\n";

        if ($order->ticket_price_total > 0) {
            $text .= 'Ticket Price: Rp ' . number_format($order->ticket_price_total, 0, ',', '.') . "\n";
        }

        $text .= 'Service Fee: Rp ' . number_format($order->service_fee_total, 0, ',', '.') . "\n";
        $text .= 'Admin Fee: Rp ' . number_format($order->admin_fee ?? 0, 0, ',', '.') . "\n";
        $text .= 'Grand Total: *Rp ' . number_format($order->grand_total, 0, ',', '.') . "*\n";
        $text .= "━━━━━━━━━━━━━━━\n";
        $text .= "Order Code: `{$order->order_code}`\n\n";
        $text .= $isRenewal
            ? 'Silakan scan QRIS terbaru di atas untuk membayar fee jasa Warindong. Gunakan QRIS terbaru ini saja.'
            : 'Silakan scan QRIS di atas untuk membayar fee jasa Warindong.';

        return [
            'order_id'   => $order->id,
            'order_code' => $order->order_code,
            'message'    => $text,
            'image_url'  => $this->data['qris_url'] ?? null,
        ];
    }

    private function buildPaymentFallbackPayload(): array
    {
        $orderCode = $this->data['order_code'] ?? '-';
        $text  = "⚠️ *Info Pembayaran — Warindong*\n\n";
        $text .= "Tiket untuk order `{$orderCode}` berhasil!\n\n";
        $text .= 'Silakan balas chat ini / hubungi admin untuk informasi pembayaran.';

        return [
            'order_id'   => $this->data['order_id'] ?? null,
            'order_code' => $orderCode,
            'message'    => $text,
            'image_url'  => null,
        ];
    }

    private function buildPaymentPaidPayload(): array
    {
        $orderCode = $this->data['order_code'] ?? '-';
        $text  = "✅ *Pembayaran Diterima — Warindong*\n\n";
        $text .= "Order `{$orderCode}` telah lunas.\n";
        $text .= 'Terima kasih telah menggunakan layanan Warindong! 🎫';

        return [
            'order_id'   => $this->data['order_id'] ?? null,
            'order_code' => $orderCode,
            'message'    => $text,
            'image_url'  => null,
        ];
    }

    private function buildPaymentExpiredPayload(): array
    {
        $orderCode = $this->data['order_code'] ?? '-';
        $text  = "❌ *Pembayaran Expired — Warindong*\n\n";
        $text .= "QRIS untuk order `{$orderCode}` telah expired.\n";
        $text .= 'Balas chat ini / hubungi admin Warindong untuk informasi lebih lanjut.';

        return [
            'order_id'   => $this->data['order_id'] ?? null,
            'order_code' => $orderCode,
            'message'    => $text,
            'image_url'  => null,
        ];
    }
}
