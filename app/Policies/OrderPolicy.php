<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Customers can only reach their own orders. Someone else's order looks like it does not exist (404), not "forbidden". */
class OrderPolicy
{
    public function view(User $user, Order $order): Response
    {
        return $order->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function cancel(User $user, Order $order): Response
    {
        return $this->view($user, $order);
    }

    public function requestReturn(User $user, Order $order): Response
    {
        $own = $this->view($user, $order);
        if ($own->denied()) return $own;

        return Setting::get('returns_enabled', 1) && $order->returnWindowOpen()
            ? Response::allow()
            : Response::deny('This order is outside the return window.');
    }
}
