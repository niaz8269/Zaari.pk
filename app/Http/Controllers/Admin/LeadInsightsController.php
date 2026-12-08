<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\LeadInsightsService;
use Illuminate\Http\Request;

class LeadInsightsController extends Controller
{
    public function __construct(protected LeadInsightsService $insights) {}

    public function demand(Request $request)
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        [$a, $b, $pa, $pb] = $this->insights->range($request->query('from'), $request->query('to'));

        return view('admin.leads.insights', ['d' => $this->insights->demand($a, $b, $pa, $pb), 'from' => $a, 'to' => $b, 'pfrom' => $pa, 'pto' => $pb]);
    }

    public function conversion(Request $request)
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        [$a, $b] = $this->insights->range($request->query('from'), $request->query('to'));

        return view('admin.leads.conversion', ['c' => $this->insights->conversion($a, $b), 'from' => $a, 'to' => $b]);
    }
}
