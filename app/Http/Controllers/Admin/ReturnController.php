<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReturnRequest;
use App\Services\ReturnService;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReturnController extends Controller
{
    public function index(Request $request)
    {
        $q = ReturnRequest::with('order', 'items.orderItem')->latest();
        if ($s = $request->query('status')) $q->where('status', $s);
        $requests = $q->paginate(25)->withQueryString();

        return view('admin.returns.index', compact('requests'));
    }

    public function show(ReturnRequest $return)
    {
        $return->load('order.items', 'items.orderItem', 'items.exchangeVariant.product', 'user');

        return view('admin.returns.show', compact('return'));
    }

    public function photo(ReturnRequest $return, int $n)
    {
        $path = ($return->photos ?? [])[$n] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function update(Request $request, ReturnRequest $return, ReturnService $returns)
    {
        $data = $request->validate([
            'status' => 'required|in:requested,approved,rejected,received,completed',
            'admin_note' => 'nullable|string|max:1000',
            'refund_amount' => 'nullable|integer|min:0',
            'restock' => 'nullable|boolean',
        ]);

        $returns->update($return, $data, (array) $request->input('exchange', []), $request->boolean('restock', true), auth()->id());
        Admin::log('return_'.$data['status'], $return, $return->number);

        return back()->with('status', 'Request updated.');
    }
}
