<?php

namespace Tests\Feature;

use App\Events\SuccessLogAdminCreated;
use App\Events\SuccessLogCreated;
use App\Models\Event;
use App\Models\Order;
use App\Models\SalePhase;
use App\Models\SuccessLog;
use App\Models\TicketCategory;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Tests\TestCase;

class SuccessLogBroadcastPayloadTest extends TestCase
{
    public function test_public_payload_is_masked_and_admin_payload_is_private(): void
    {
        $order = new Order([
            'order_code' => 'WRTX-2026-TEST',
            'email' => 'customer@example.com',
            'full_name' => 'Customer Name',
            'qty' => 2,
            'grand_total' => 100000,
        ]);
        $order->setRelation('event', new Event(['title' => 'Example Event']));
        $order->setRelation('salePhase', new SalePhase(['name' => 'General Sale']));
        $order->setRelation('ticketCategory', new TicketCategory(['name' => 'CAT 1']));

        $log = new SuccessLog();
        $log->id = 123;

        $public = new SuccessLogCreated($log, $order);
        $this->assertObjectNotHasProperty('adminData', $public);
        $this->assertStringNotContainsString('customer@example.com', json_encode($public->publicData));
        $this->assertInstanceOf(Channel::class, $public->broadcastOn()[0]);
        $this->assertNotInstanceOf(PrivateChannel::class, $public->broadcastOn()[0]);

        $admin = new SuccessLogAdminCreated($log, $order);
        $this->assertInstanceOf(PrivateChannel::class, $admin->broadcastOn()[0]);
    }
}
