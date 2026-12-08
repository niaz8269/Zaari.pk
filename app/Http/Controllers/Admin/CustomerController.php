<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Admin;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $q = User::where('role', 'customer')
            ->withCount(['orders as orders_count' => fn ($o) => $o->whereNotIn('status', ['cancelled', 'returned'])])
            ->withSum(['orders as spent' => fn ($o) => $o->whereNotIn('status', ['cancelled', 'returned'])], 'total');
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"));
        }
        // Segments are computed from behaviour so they never go stale.
        match ($request->query('segment')) {
            'vip' => $q->having('spent', '>=', 50000),
            'repeat' => $q->having('orders_count', '>=', 2),
            'new' => $q->where('created_at', '>=', now()->subDays(30)),
            'no_orders' => $q->having('orders_count', '=', 0),
            'marketing' => $q->where('marketing_consent', true),
            default => null,
        };
        $customers = $q->latest('id')->paginate(25)->withQueryString();

        return view('admin.customers.index', compact('customers'));
    }

    public function show(User $user)
    {
        abort_unless($user->role === 'customer', 404);
        $orders = $user->orders()->latest('placed_at')->get();
        $spent = $orders->whereNotIn('status', ['cancelled', 'returned'])->sum('total');

        return view('admin.customers.show', ['customer' => $user, 'orders' => $orders, 'spent' => $spent]);
    }

    public function update(Request $request, User $user)
    {
        abort_unless($user->role === 'customer', 404);
        $data = $request->validate(['admin_notes' => 'nullable|string|max:2000']);
        $user->admin_notes = $data['admin_notes'] ?? null;
        $user->is_active = $request->boolean('is_active');
        $user->save();
        Admin::log('customer_updated', $user, $user->email);

        return back()->with('status', 'Customer updated.');
    }
}
