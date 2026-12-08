<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PurchaseRequest;
use App\Models\Bale;
use App\Models\Purchase;
use App\Models\PurchaseDocument;
use App\Models\Supplier;
use App\Services\PurchaseService;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PurchaseController extends Controller
{
    public function __construct(protected PurchaseService $purchases) {}

    protected function query(Request $r)
    {
        $q = Purchase::with('supplier')->withCount('bales')->latest('purchase_date')->latest('id');
        if (($s = trim((string) $r->query('q'))) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(fn ($w) => $w->where('lot_number', 'like', $like)->orWhereHas('supplier', fn ($x) => $x->where('name', 'like', $like)));
        }
        foreach (['status', 'payment_status', 'supplier_id', 'currency'] as $f) if ($r->filled($f)) $q->where($f, $r->query($f));
        if ($r->filled('from')) $q->whereDate('purchase_date', '>=', $r->query('from'));
        if ($r->filled('to')) $q->whereDate('purchase_date', '<=', $r->query('to'));

        return $q;
    }

    public function index(Request $request)
    {
        $purchases = $this->query($request)->paginate(25)->withQueryString();
        $suppliers = Supplier::orderBy('name')->pluck('name', 'id');
        $totals = (clone $this->query($request))->reorder()->selectRaw('count(*) n, sum(landed_cost_pkr) landed, sum(amount_paid_pkr) paid')->first();

        return view('admin.procurement.purchases.index', compact('purchases', 'suppliers', 'totals'));
    }

    public function export(Request $request)
    {
        $rows = $this->query($request)->get();

        return response()->streamDownload(function () use ($rows) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, ['Lot', 'Supplier', 'Purchase date', 'Status', 'Currency', 'Rate', 'Price (currency)', 'Price (PKR)', 'Transport', 'Customs', 'Other', 'Landed cost (PKR)', 'Paid (PKR)', 'Payment status', 'Bales', 'Expected pairs']);
            foreach ($rows as $p) {
                fputcsv($o, [$p->lot_number, $p->supplier->name, $p->purchase_date->toDateString(), $p->status, $p->currency, $p->exchange_rate, $p->purchase_price, $p->purchase_price_pkr, $p->transport_cost, $p->customs_cost, $p->other_cost, $p->landed_cost_pkr, $p->amount_paid_pkr, $p->payment_status, $p->bales_expected, $p->pairs_expected]);
            }
            fclose($o);
        }, 'zaari-purchases-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function create()
    {
        $suppliers = Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id');
        $defaults = ['lot_number' => $this->nextLotNumber(), 'purchase_date' => now()->toDateString(), 'currency' => 'PKR', 'exchange_rate' => '1'];

        return view('admin.procurement.purchases.form', ['purchase' => null, 'suppliers' => $suppliers, 'defaults' => $defaults]);
    }

    /** L{yymm}-{nn}, e.g. L2612-01, the next free one this month. */
    protected function nextLotNumber(): string
    {
        $prefix = 'L'.now()->format('ym').'-';
        $n = Purchase::where('lot_number', 'like', $prefix.'%')->count() + 1;
        while (Purchase::where('lot_number', $prefix.str_pad((string) $n, 2, '0', STR_PAD_LEFT))->exists()) $n++;

        return $prefix.str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    }

    public function store(PurchaseRequest $request)
    {
        $purchase = $this->purchases->create($request->validated(), auth()->id());

        return redirect()->route('admin.purchases.show', $purchase)->with('status', 'Purchase '.$purchase->lot_number.' created with '.$purchase->bales()->count().' bale(s).');
    }

    public function show(Purchase $purchase)
    {
        $purchase->load('supplier', 'bales', 'documents.uploader', 'creator');

        return view('admin.procurement.purchases.show', compact('purchase'));
    }

    public function edit(Purchase $purchase)
    {
        $suppliers = Supplier::orderBy('name')->pluck('name', 'id');

        return view('admin.procurement.purchases.form', ['purchase' => $purchase, 'suppliers' => $suppliers, 'defaults' => []]);
    }

    public function update(PurchaseRequest $request, Purchase $purchase)
    {
        $this->purchases->update($purchase, $request->validated());

        return redirect()->route('admin.purchases.show', $purchase)->with('status', 'Purchase updated.');
    }

    public function payment(Request $request, Purchase $purchase)
    {
        $data = $request->validate(['amount_paid_pkr' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'], 'note' => 'nullable|string|max:160']);
        $this->purchases->recordPayment($purchase, str_replace(',', '', $data['amount_paid_pkr']), $data['note'] ?? null);

        return back()->with('status', 'Payment recorded.');
    }

    public function status(Request $request, Purchase $purchase)
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(config('zaari.procurement.purchase_statuses')))]]);
        $this->purchases->changeStatus($purchase, $data['status'], auth()->id());

        return back()->with('status', 'Status updated.');
    }

    public function storeDocument(Request $request, Purchase $purchase)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(config('zaari.procurement.document_types')))],
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,csv,xlsx,doc,docx|max:8192',
        ]);
        $this->purchases->attachDocument($purchase, $request->file('file'), $data['type'], auth()->id());

        return back()->with('status', 'Document uploaded.');
    }

    public function document(Purchase $purchase, PurchaseDocument $document)
    {
        abort_unless($document->purchase_id === $purchase->id && Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    public function destroyDocument(Purchase $purchase, PurchaseDocument $document)
    {
        abort_unless($document->purchase_id === $purchase->id, 404);
        $this->purchases->deleteDocument($document);

        return back()->with('status', 'Document removed.');
    }

    public function storeBale(Request $request, Purchase $purchase)
    {
        $data = $request->validate(['pairs_expected' => 'required|integer|min:0|max:5000', 'weight_kg' => 'nullable|numeric|min:0|max:9999']);
        $this->purchases->addBale($purchase, $data);

        return back()->with('status', 'Bale added.');
    }

    public function updateBale(Request $request, Purchase $purchase, Bale $bale)
    {
        abort_unless($bale->purchase_id === $purchase->id, 404);
        $data = $request->validate(['pairs_expected' => 'required|integer|min:0|max:5000', 'weight_kg' => 'nullable|numeric|min:0|max:9999']);
        $bale->update($data);
        Admin::log('bale_updated', $bale, $bale->code.' expects '.$bale->pairs_expected);

        return back()->with('status', 'Bale updated.');
    }

    public function destroyBale(Purchase $purchase, Bale $bale)
    {
        abort_unless($bale->purchase_id === $purchase->id, 404);
        abort_if($bale->pairs_received !== null || $bale->pairs()->exists(), 422, 'A bale that has been received cannot be deleted.');
        $bale->delete();
        $purchase->update(['bales_expected' => $purchase->bales()->count()]);
        Admin::log('bale_deleted', $purchase, $bale->code);

        return back()->with('status', 'Bale removed.');
    }
}
