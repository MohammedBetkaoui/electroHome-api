<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('admin.notifications', function ($user) {
    return method_exists($user, 'isAdmin') ? $user->isAdmin() : false;
});
