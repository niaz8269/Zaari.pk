<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Redirect;
use App\Services\RedirectService;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RedirectController extends Controller
{
    public function __construct(protected RedirectService $svc) {}

    public function index(Request $request)
    {
        $q = Redirect::query()->when($request->filled('q'), fn ($w) => $w->where(fn ($x) => $x->where('from_path', 'like', '%'.strtolower($request->q).'%')->orWhere('to_url', 'like', '%'.$request->q.'%')))
            ->when($request->source, fn ($w) => $w->where('source', $request->source));

        return view('admin.redirects', ['redirects' => $q->orderByDesc('updated_at')->paginate(30)->withQueryString()]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'from_path' => ['required', 'string', 'max:400', 'regex:/^\/[^\s<>"\'\\\\?#]*$/'],
            'to_url' => ['required', 'string', 'max:600', 'regex:/^(\/(?!\/)[^\s<>"\'\\\\]*|https?:\/\/[^\s<>"\'\\\\]+)$/'],
            'status_code' => ['required', 'in:301,302'], 'note' => ['nullable', 'string', 'max:200'],
        ], ['from_path.regex' => 'The old address must start with / and contain no spaces, "?" or "#". Example: /product/old-name', 'to_url.regex' => 'The new address must be a path like /shop or a full https:// address.']);
        $from = Redirect::normalise($d['from_path']);
        if ($from === '/') throw ValidationException::withMessages(['from_path' => 'The home page cannot be redirected.']);
        if (Redirect::normalise($d['to_url']) === $from && str_starts_with($d['to_url'], '/')) throw ValidationException::withMessages(['to_url' => 'The old and new address are the same.']);
        if (str_starts_with($from, '/admin')) throw ValidationException::withMessages(['from_path' => 'Admin addresses cannot be redirected.']);
        if ($this->svc->pathExists($from)) throw ValidationException::withMessages(['from_path' => 'That address already works on the site, so a redirect would never run. Redirects apply only to pages that are not found.']);
        if ($this->svc->wouldLoop($from, $d['to_url'])) throw ValidationException::withMessages(['to_url' => 'This would send visitors in a circle (the new address leads back to the old one).']);
        $r = Redirect::updateOrCreate(['from_path' => $from], ['to_url' => $d['to_url'], 'status_code' => (int) $d['status_code'], 'note' => $d['note'] ?? null, 'is_active' => true, 'source' => 'manual']);
        Admin::log('redirect_saved', $r, $from.' -> '.$d['to_url']);

        return back()->with('success', 'Redirect saved.');
    }

    public function toggle(Redirect $redirect)
    {
        $redirect->update(['is_active' => ! $redirect->is_active]);
        Admin::log('redirect_toggled', $redirect, $redirect->from_path.($redirect->is_active ? ' on' : ' off'));

        return back()->with('success', $redirect->is_active ? 'Redirect switched on.' : 'Redirect switched off.');
    }

    public function destroy(Redirect $redirect)
    {
        Admin::log('redirect_deleted', $redirect, $redirect->from_path);
        $redirect->delete();

        return back()->with('success', 'Redirect deleted.');
    }
}
