<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pair;
use App\Models\PairSale;
use App\Services\PairListingService;
use App\Services\PairSaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Publishing pairs to the storefront, holding them for customers and recording selling expenses. Money-level: procurement permission. */
class PairListingController extends Controller
{
    public function __construct(protected PairListingService $listing, protected PairSaleService $sales) {}

    public function publish(Pair $pair)
    {
        $this->listing->publish($pair, auth()->id());

        return back()->with('status', $pair->sku.' is now on the storefront.');
    }

    public function unpublish(Pair $pair)
    {
        $this->listing->unpublish($pair, auth()->id());

        return back()->with('status', $pair->sku.' was taken off sale.');
    }

    /** Publish or unpublish many pairs; each one is checked separately and the ones that cannot be done are listed. */
    public function bulk(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer', 'action' => 'required|in:publish,unpublish']);
        $done = 0; $failed = [];
        foreach (Pair::whereIn('id', $data['ids'])->orderBy('id')->get() as $pair) {
            try {
                $data['action'] === 'publish' ? $this->listing->publish($pair, auth()->id()) : $this->listing->unpublish($pair, auth()->id());
                $done++;
            } catch (ValidationException $e) {
                $failed[] = collect($e->errors())->flatten()->first();
            }
        }
        $back = back()->with('status', "{$done} pair(s) ".($data['action'] === 'publish' ? 'published' : 'taken off sale').($failed ? ', '.count($failed).' could not be done.' : '.'));

        return $failed ? $back->withErrors(array_slice($failed, 0, 8)) : $back;
    }

    public function reserve(Request $request, Pair $pair)
    {
        $data = $request->validate(['note' => 'required|string|min:3|max:200', 'until' => 'nullable|date']);
        $this->sales->manualReserve($pair, $data['note'], isset($data['until']) ? Carbon::parse($data['until']) : null, auth()->id());

        return back()->with('status', $pair->sku.' is reserved.');
    }

    public function release(Request $request, Pair $pair)
    {
        $this->sales->releaseManual($pair, auth()->id(), $request->input('note'));

        return back()->with('status', 'Reservation released.');
    }

    public function expenses(Request $request, Pair $pair, PairSale $sale)
    {
        abort_unless($sale->pair_id === $pair->id, 404);
        $data = $request->validate(['packaging_cost' => 'nullable|string|max:20', 'payment_fee' => 'nullable|string|max:20', 'other_expense' => 'nullable|string|max:20']);
        $this->sales->recordExpenses($sale, $data, auth()->id());

        return back()->with('status', 'Selling expenses saved. Contribution profit updated.');
    }
}
