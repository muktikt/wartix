<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketCategory extends Model
{
    protected $fillable = [
        'event_id', 'name', 'keyword', 'fee_per_ticket', 'ticket_price',
        'payment_mode', 'custom_payment_amount', 'max_qty',
        'slot_limit', 'payment_timeout', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function getAvailableSlotsAttribute(): ?int
    {
        if ($this->slot_limit === null) {
            return null;
        }

        // One slot per order/customer, regardless of ticket qty.
        $used = $this->orders()->withoutGlobalScopes()
            ->whereNotIn('order_status', ['failed', 'cancelled'])
            ->count();
        return max(0, $this->slot_limit - $used);
    }
}