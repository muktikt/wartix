<?php

namespace App\Events;

use App\Models\Order;
use App\Models\SuccessLog;
use App\Services\MaskService;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Public realtime event.
 *
 * This payload is intentionally limited to masked/aggregate data. Full
 * customer data belongs only in SuccessLogAdminCreated, which is sent to
 * a private admin channel.
 */
class SuccessLogCreated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public array $publicData;

    public function __construct(SuccessLog $log, Order $order)
    {
        $this->publicData = [
            'id'       => $log->id,
            'status'   => 'SUCCESS',
            'email'    => MaskService::email($order->email),
            'event'    => $order->event->title ?? '-',
            'phase'    => $order->salePhase->name ?? '-',
            'category' => $order->ticketCategory->name ?? '-',
            'qty'      => $order->qty,
            'time'     => now()->diffForHumans(),
        ];
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('success-monitor-public'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'success.log.created';
    }
}
