<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\LeadMatchingService;
use Illuminate\Http\Request;

class ProductMatchController extends Controller
{
    public function __construct(protected LeadMatchingService $matching) {}

    public function show(Request $request, int $id)
    {
        $product = Product::withTrashed()->with(['categories', 'variants.optionValues.type'])->findOrFail($id);
        $c = $this->matching->counts($product);
        $q = $this->matching->query($product, $c['profile'])->with(['brands', 'categories'])->latest('id');
        if ($request->query('reach') === 'marketing') $q = $this->matching->reach($q);

        return view('admin.leads.matches', ['product' => $product, 'counts' => $c, 'leads' => $q->paginate(25)->withQueryString(), 'onlyMarketing' => $request->query('reach') === 'marketing']);
    }
}
