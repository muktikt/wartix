<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Scopes\HideUnlinkedOrdersScope;
use App\Services\MaskService;
use App\Services\SuccessOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class OrderController extends Controller
{
    /**
     * Resolve order by ID tanpa global scope, agar admin bisa lihat semua order
     * termasuk yang berstatus pending_link.
     */
    private function findOrderOrFail(int|string $id): Order
    {
        return Order::withoutGlobalScope(HideUnlinkedOrdersScope::class)
            ->findOrFail($id);
    }

    public function index(Request $request)
    {
        Order::cancelExpiredUnlinkedOrders();

        $query = Order::withoutGlobalScope(HideUnlinkedOrdersScope::class)
            ->with(['event', 'salePhase', 'ticketCategory'])
            ->latest();

        if ($search = $request->get('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('order_code', 'like', "%{$search}%")
                  ->orWhere('full_name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%")
                  ->orWhere('telegram_username', 'like', "%{$search}%");
            });
        }

        if ($status = $request->get('order_status')) {
            $query->where('order_status', $status);
        }

        if ($payment = $request->get('payment_status')) {
            $query->where('payment_status', $payment);
        }

        if ($request->boolean('category_review')) {
            $query->where('category_review_required', true);
        }

        if ($eventId = $request->get('event_id')) {
            $query->where('event_id', $eventId);
        }

        $orders = $query->paginate(20)->withQueryString();

        return view('admin.orders.index', compact('orders'));
    }

    public function show(int $order)
    {
        $order = $this->findOrderOrFail($order);

        $order->load([
            'event',
            'salePhase',
            'ticketCategory',
            'categoryChoices.ticketCategory',
            'guests',
            'customFieldAnswers.customField',
            'successLog',
            'paymentLog',
            'telegramConnection',
        ]);

        return view('admin.orders.show', compact('order'));
    }

    public function screenshot(int $order)
    {
        $order = $this->findOrderOrFail($order);

        if (!$order->social_media_screenshot) {
            abort(404);
        }

        // New uploads live on the private local disk. The public/default
        // fallback only supports legacy files until they are moved.
        foreach (['local', config('filesystems.default')] as $disk) {
            if ($disk && Storage::disk($disk)->exists($order->social_media_screenshot)) {
                return Storage::disk($disk)->response($order->social_media_screenshot);
            }
        }

        abort(404);
    }

    public function confirmSuccessCategory(
        Request $request,
        int $order,
        SuccessOrderService $successOrders,
    ) {
        $validated = $request->validate([
            'ticket_category_id' => 'required|integer',
        ]);

        $result = DB::transaction(function () use ($order, $validated, $successOrders) {
            $lockedOrder = Order::withoutGlobalScope(HideUnlinkedOrdersScope::class)
                ->whereKey($order)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedOrder->needsCategoryReview() || $lockedOrder->order_status !== 'processing') {
                return 'Order ini tidak sedang menunggu review kategori.';
            }

            $choice = $lockedOrder->categoryChoices()
                ->with('ticketCategory')
                ->where('ticket_category_id', $validated['ticket_category_id'])
                ->first();

            if (!$choice?->ticketCategory) {
                return 'Kategori yang dipilih bukan kategori utama/cadangan pada order ini.';
            }

            $lockedOrder->loadMissing(['event', 'salePhase']);
            $successOrders->finalize(
                $lockedOrder,
                $choice->ticketCategory,
                $lockedOrder->success_report_raw,
            );

            return null;
        });

        if ($result !== null) {
            return back()->with('error', $result);
        }

        Cache::forget('active_events');
        Cache::forget('home_stats');

        return back()->with(
            'success',
            'Kategori sukses dikonfirmasi. Fee dihitung dari kategori tersebut × qty, lalu QRIS dibuat dan dikirim ke customer.'
        );
    }

    public function updateStatus(Request $request, int $order)
    {
        $order = $this->findOrderOrFail($order);

        $request->validate([
            'order_status' => 'required|in:pending_link,waiting,processing,success,failed,cancelled',
        ]);

        if ($order->needsCategoryReview() && $request->order_status === 'success') {
            return back()->with(
                'error',
                'Order ini perlu review kategori. Pilih kategori yang berhasil pada panel review agar fee dan QRIS tidak salah.'
            );
        }

        $updates = ['order_status' => $request->order_status];

        if ($order->needsCategoryReview() && in_array($request->order_status, ['failed', 'cancelled'], true)) {
            $updates = array_merge($updates, [
                'category_review_required' => false,
                'category_review_reason' => null,
                'success_report_keyword' => null,
                'success_report_package_name' => null,
                'success_report_raw' => null,
            ]);
        }

        $order->update($updates);

        // Invalidate cache agar slot update real-time
        Cache::forget('active_events');
        Cache::forget('home_stats');

        return back()->with('success', 'Status order berhasil diupdate.');
    }

    public function destroy(int $order)
    {
        $order = $this->findOrderOrFail($order);

        $order->delete();

        Cache::forget('active_events');
        Cache::forget('home_stats');

        return redirect()->route('admin.orders.index')->with('success', 'Order berhasil dihapus.');
    }
}