<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalePhase extends Model
{
    protected $fillable = [
        'event_id', 'name', 'start_time', 'end_time',
        'status', 'slot_limit', 'is_membership', 'description', 'sort_order',
    ];

    protected $casts = [
        'start_time'    => 'datetime',
        'end_time'      => 'datetime',
        'is_membership' => 'boolean',
    ];

    protected $appends = ['available_slots'];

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