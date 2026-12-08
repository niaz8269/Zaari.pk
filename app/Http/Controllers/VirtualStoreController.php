<?php

namespace App\Http\Controllers;

use App\Services\ShowroomService;
use Illuminate\Http\Request;

class VirtualStoreController extends Controller
{
    public function __construct(protected ShowroomService $showroom) {}

    public function show()
    {
        abort_unless(config('showroom.enabled'), 404);
        $data = $this->showroom->payload();
        // Plain-HTML list for visitors without WebGL and for search engines: only departments that really have products.
        $departments = collect($data['departments'])->map(fn ($d) => $d + ['link_url' => url($d['link'])])->all();

        return view('shop.virtual-store', ['departments' => $departments]);
    }

    /** JSON for the 3D scene: departments that have products, with real product details. */
    public function data()
    {
        abort_unless(config('showroom.enabled'), 404);

        return response()->json($this->showroom->payload())->header('Cache-Control', 'public, max-age=30');
    }

    /** Live availability for the products currently on screen. */
    public function availability(Request $request)
    {
        abort_unless(config('showroom.enabled'), 404);
        $ids = array_slice(array_filter(explode(',', (string) $request->query('ids'))), 0, 60);

        return response()->json(['items' => $this->showroom->availability($ids)])->header('Cache-Control', 'no-store');
    }
}
