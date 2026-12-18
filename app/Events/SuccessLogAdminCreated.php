<?php

namespace App\Events;

use App\Models\Order;
use App\Models\SuccessLog;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Admin-only realtime event. The channel is authorized for the admin
 * guard in routes/channels.php.
 */
class SuccessLogAdminCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $adminData;

    public function __construct(SuccessLog $log, Order $order)
    {
        $this->adminData = [
            'id'           => $log->id,
            'status'       => 'SUCCESS',
            'order_code'   => $order->order_code,
            'email'        => $order->email,
            'full_name'    => $order->full_name,
            'event'        => $order->event->title ?? '-',
            'phase'        => $order->salePhase->name ?? '-',
            'category'     => $order->ticketCategory->name ?? '-',
            'qty'          => $order->qty,
            'grand_total'  => $order->grand_total,
            'time'         => now()->diffForHumans(),
        ];
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('success-monitor-admin'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'success.log.created';
    }
}
