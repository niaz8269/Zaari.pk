<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Setting;
use App\Models\ShowroomEvent;
use App\Models\ShowroomModel;
use App\Models\ShowroomSection;
use App\Services\ShowroomService;
use App\Support\Admin;
use App\Support\Showroom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ShowroomAdminController extends Controller
{
    public function settings()
    {
        return view('admin.showroom.settings', ['sections' => ShowroomSection::count(), 'active' => ShowroomSection::where('is_active', true)->count(), 'models' => ShowroomModel::count(),
            'live' => collect(app(ShowroomService::class)->payload()['departments'])->map(fn ($d) => [$d['title'], count($d['products'])])->all()]);
    }

    public function update(Request $request)
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:80'], 'subtitle' => ['required', 'string', 'max:240'], 'screen_text' => ['required', 'string', 'max:40'],
            'quality' => ['required', 'in:auto,high,balanced,performance'],
            'banner' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            'music' => ['nullable', 'file', 'mimes:mp3,ogg,m4a,wav', 'max:8192'],
            'lighting' => ['sometimes', 'in:'.implode(',', array_keys(Showroom::LIGHTING))],
        ]);
        Setting::put('showroom_enabled', $request->boolean('enabled') ? '1' : '0');
        Setting::put('showroom_audio', $request->boolean('audio') ? '1' : '0');
        if (isset($d['lighting'])) Setting::put('showroom_lighting', $d['lighting']);
        foreach (['title', 'subtitle', 'screen_text', 'quality'] as $k) Setting::put('showroom_'.$k, $d[$k]);
        if ($request->hasFile('banner')) {
            if ($old = Setting::get('showroom_banner')) Storage::disk('public')->delete($old);
            Setting::put('showroom_banner', Admin::storeImage($request->file('banner'), 'showroom'));
        } elseif ($request->boolean('remove_banner') && ($old = Setting::get('showroom_banner'))) {
            Storage::disk('public')->delete($old); Setting::put('showroom_banner', '');
        }
        if ($request->hasFile('music')) {
            if ($old = Setting::get('showroom_music')) Storage::disk('public')->delete($old);
            Setting::put('showroom_music', $request->file('music')->store('showroom/music', 'public'));
        } elseif ($request->boolean('remove_music') && ($old = Setting::get('showroom_music'))) {
            Storage::disk('public')->delete($old); Setting::put('showroom_music', '');
        }
        ShowroomService::forget();
        Admin::log('showroom_settings', null, 'enabled='.(Showroom::enabled() ? 'yes' : 'no').', audio='.(Showroom::audio() ? 'yes' : 'no'));

        return back()->with('status', 'Showroom settings saved.');
    }

    /** How the showroom is used: unique visits through the funnel, departments, popular products, and orders that began there. */
    public function report(Request $request)
    {
        $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $to = $request->filled('to') ? \Illuminate\Support\Carbon::parse($request->query('to'))->endOfDay() : now()->endOfDay();
        $from = $request->filled('from') ? \Illuminate\Support\Carbon::parse($request->query('from'))->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        $q = fn () => ShowroomEvent::whereBetween('created_at', [$from, $to]);
        $unique = fn (string $e) => (int) $q()->where('event', $e)->distinct()->count('visit');
        $f = ['views' => $unique('view'), 'enters' => $unique('enter'), 'select' => $unique('select'), 'view_product' => $unique('view_product'), 'add_to_cart' => $unique('add_to_cart'), 'checkout_click' => $unique('checkout_click')];
        $orders = Order::whereBetween('created_at', [$from, $to])->where('source', 'showroom')->whereNotIn('status', ['cancelled', 'returned']);

        return view('admin.showroom.report', [
            'from' => $from, 'to' => $to, 'f' => $f,
            'rate' => $f['views'] ? round($f['enters'] * 100 / $f['views'], 1) : null,
            'sections' => $q()->where('event', 'section')->whereNotNull('section')->select('section', DB::raw('count(*) n'), DB::raw('count(distinct visit) v'))->groupBy('section')->orderByDesc('n')->get(),
            'products' => $q()->where('event', 'select')->whereNotNull('product_id')->select('product_id', DB::raw('count(*) n'))->groupBy('product_id')->orderByDesc('n')->limit(10)->get()->map(fn ($r) => [\App\Models\Product::withTrashed()->find($r->product_id)?->name ?? ('#'.$r->product_id), $r->n]),
            'devices' => $q()->where('event', 'enter')->select('device', DB::raw('count(distinct visit) n'))->groupBy('device')->pluck('n', 'device')->all(),
            'tiers' => $q()->where('event', 'enter')->select('tier', DB::raw('count(distinct visit) n'))->groupBy('tier')->pluck('n', 'tier')->all(),
            'orderCount' => (clone $orders)->count(), 'orderRevenue' => (int) (clone $orders)->sum('total'),
            'allOrders' => Order::whereBetween('created_at', [$from, $to])->whereNotIn('status', ['cancelled', 'returned'])->count(),
        ]);
    }
}
