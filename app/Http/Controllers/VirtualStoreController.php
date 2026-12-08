<?php

namespace App\Http\Controllers;

use App\Services\ShowroomService;
use Illuminate\Http\Request;

class VirtualStoreController extends Controller
{
    public function __construct(protected ShowroomService $showroom) {}

    public function show()
    {
        abort_unless(\App\Support\Showroom::enabled(), 404);
        $data = $this->showroom->payload();
        // Plain-HTML list for visitors without WebGL and for search engines: only departments that really have products.
        $departments = collect($data['departments'])->map(fn ($d) => $d + ['link_url' => url($d['link'])])->all();

        return view('shop.virtual-store', ['departments' => $departments, 'stats' => $this->showroom->stats()]);
    }

    /** JSON for the 3D scene: departments that have products, with real product details. */
    public function data()
    {
        abort_unless(\App\Support\Showroom::enabled(), 404);

        return response()->json($this->showroom->payload())->header('Cache-Control', 'public, max-age=30');
    }

    /** Anonymous usage events (batched). Nothing personal is accepted or stored. */
    public function events(Request $request)
    {
        abort_unless(\App\Support\Showroom::enabled(), 404);
        $d = $request->validate([
            'visit' => ['required', 'string', 'min:8', 'max:36', 'regex:/^[A-Za-z0-9-]+$/'],
            'tier' => ['nullable', 'in:high,balanced,performance'], 'device' => ['nullable', 'in:mobile,desktop'],
            'events' => ['required', 'array', 'min:1', 'max:20'],
            'events.*.e' => ['required', 'in:'.implode(',', \App\Models\ShowroomEvent::EVENTS)],
            'events.*.product' => ['nullable', 'integer', 'min:1'], 'events.*.section' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
        ]);
        $now = now();
        foreach ($d['events'] as $e) {
            \App\Models\ShowroomEvent::create(['visit' => $d['visit'], 'event' => $e['e'], 'product_id' => $e['product'] ?? null, 'section' => $e['section'] ?? null, 'tier' => $d['tier'] ?? null, 'device' => $d['device'] ?? null, 'created_at' => $now]);
        }

        return response()->json(['ok' => true]);
    }

    /** Live availability for the products currently on screen. */
    public function availability(Request $request)
    {
        abort_unless(\App\Support\Showroom::enabled(), 404);
        $ids = array_slice(array_filter(explode(',', (string) $request->query('ids'))), 0, 60);

        return response()->json(['items' => $this->showroom->availability($ids, $request->user()?->id)])->header('Cache-Control', 'no-store');
    }
}
