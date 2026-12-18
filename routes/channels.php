<?php

use App\Models\Admin;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('success-monitor-admin', function ($admin) {
    return $admin instanceof Admin;
}, ['guards' => ['admin']]);

Broadcast::channel('orders-admin', function ($admin) {
    return $admin instanceof Admin;
}, ['guards' => ['admin']]);
