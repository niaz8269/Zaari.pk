<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\User;
use App\Services\LeadSegmentService;
use App\Services\LeadService;
use App\Support\Admin;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    public function __construct(protected LeadService $leads, protected LeadSegmentService $segments) {}

    protected function query(Request $r)
    {
        return $this->segments->apply(Lead::query()->with(['brands', 'assignee:id,name']), $r->query())->latest('id');
    }

    /** Staff who can work leads (assignees). */
    protected function staffList()
    {
        return User::whereIn('role', collect(config('zaari.roles'))->filter(fn ($p) => in_array('*', $p) || in_array('leads', $p))->keys()->all())->where('is_active', true)->orderBy('name')->pluck('name', 'id');
    }

    public function index(Request $request)
    {
        $leads = $this->query($request)->paginate(25)->withQueryString();
        $sources = Lead::whereNotNull('source')->distinct()->orderBy('source')->pluck('source');

        return view('admin.leads.index', [
            'leads' => $leads, 'overview' => $this->segments->overview(), 'staff' => $this->staffList(), 'sources' => $sources,
            'matching' => $leads->total(), 'canExport' => $request->user()->allows('leads_marketing'),
        ]);
    }

    public function show(Lead $lead)
    {
        $lead->load(['brands', 'categories', 'submissions' => fn ($q) => $q->latest('id')->limit(20), 'activities' => fn ($q) => $q->limit(100), 'activities.user:id,name', 'user:id,name,email', 'assignee:id,name']);

        return view('admin.leads.show', ['lead' => $lead, 'staff' => $this->staffList()]);
    }

    public function update(Request $request, Lead $lead)
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'gender' => ['nullable', Rule::in(array_keys(config('leads.genders')))],
            'size_uk' => ['nullable', Rule::in(array_merge(config('leads.uk_sizes'), ['other']))],
            'budget_band' => ['nullable', Rule::in(array_keys(config('leads.budgets')))],
            'categories' => ['nullable', 'array'], 'categories.*' => [Rule::in(array_keys(config('leads.categories')))],
            'brands' => ['nullable', 'array'], 'brands.*' => [Rule::in(array_keys(config('leads.brands')))],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $e164 = Phone::e164($d['phone'], $lead->country_code ?: 'PK');
        if (! $e164) return back()->withErrors(['phone' => 'Enter a valid WhatsApp number.'])->withInput();
        if (Lead::withTrashed()->where('phone_e164', $e164)->where('id', '!=', $lead->id)->exists()) return back()->withErrors(['phone' => 'Another lead already has this number.'])->withInput();

        $before = $lead->only(['name', 'phone_e164', 'gender', 'size_uk', 'budget_band']) + ['categories' => $lead->category_keys, 'brands' => $lead->brand_keys];
        $lead->update(['name' => $d['name'], 'phone_e164' => $e164, 'gender' => $d['gender'] ?? null, 'size_uk' => $d['size_uk'] ?? null, 'budget_band' => $d['budget_band'] ?? null, 'internal_notes' => $d['internal_notes'] ?? null]);
        $this->sync($lead, 'categories', $d['categories'] ?? []);
        $this->sync($lead, 'brands', $d['brands'] ?? []);
        if ($before['phone_e164'] !== $e164) $this->leads->linkUser($lead);
        $lead->load(['categories', 'brands']);
        $after = $lead->only(['name', 'phone_e164', 'gender', 'size_uk', 'budget_band']) + ['categories' => $lead->category_keys, 'brands' => $lead->brand_keys];
        $changed = array_keys(array_filter($after, fn ($v, $k) => ($k === 'categories' || $k === 'brands') ? array_diff($v, $before[$k]) || array_diff($before[$k], $v) : $v !== $before[$k], ARRAY_FILTER_USE_BOTH));
        if ($changed) {
            $this->leads->log($lead, 'edited', 'Preferences edited: '.implode(', ', $changed));
            Admin::log('lead_edited', $lead, $lead->lead_code.' ('.implode(', ', $changed).')');
        }

        return back()->with('status', 'Lead updated.');
    }

    public function status(Request $request, Lead $lead)
    {
        $d = $request->validate(['status' => ['required', Rule::in(array_keys(config('leads.statuses')))], 'note' => ['nullable', 'string', 'max:500']]);
        $this->setStatus($lead, $d['status'], $d['note'] ?? null);

        return back()->with('status', 'Status changed to '.config("leads.statuses.{$d['status']}.label").'.');
    }

    public function note(Request $request, Lead $lead)
    {
        $d = $request->validate(['note' => ['required', 'string', 'min:2', 'max:2000']]);
        $this->leads->log($lead, 'note', $d['note'], ['text' => $d['note']]);

        return back()->with('status', 'Note added.');
    }

    public function assign(Request $request, Lead $lead)
    {
        $d = $request->validate(['assigned_to' => ['nullable', Rule::in($this->staffList()->keys()->all())]]);
        $this->assignTo($lead, $d['assigned_to'] ?? null);

        return back()->with('status', $lead->assigned_to ? 'Lead assigned.' : 'Lead unassigned.');
    }

    public function followUp(Request $request, Lead $lead)
    {
        $d = $request->validate(['next_follow_up_at' => ['nullable', 'date', 'after_or_equal:today'], 'note' => ['nullable', 'string', 'max:500']]);
        $when = ! empty($d['next_follow_up_at']) ? \Illuminate\Support\Carbon::parse($d['next_follow_up_at'])->startOfDay()->addHours(9) : null;
        $lead->update(['next_follow_up_at' => $when]);
        $this->leads->log($lead, 'follow_up', $when ? 'Follow-up set for '.$when->format('d M Y') : 'Follow-up cleared', ['text' => $d['note'] ?? null]);

        return back()->with('status', $when ? 'Follow-up date saved.' : 'Follow-up cleared.');
    }

    /** Staff reached out (WhatsApp, call): record it. This never sends anything itself. */
    public function contacted(Request $request, Lead $lead)
    {
        $d = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $lead->update(['last_contacted_at' => now()]);
        $this->leads->log($lead, 'contacted', 'Contacted'.(! empty($d['note']) ? ': '.$d['note'] : ''), ['text' => $d['note'] ?? null]);
        if ($lead->status === 'new') $this->setStatus($lead, 'contacted');

        return back()->with('status', 'Contact recorded.');
    }

    public function bulk(Request $request)
    {
        $d = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'], 'action' => ['required', Rule::in(['status', 'assign'])],
            'status' => ['nullable', Rule::in(array_keys(config('leads.statuses')))], 'assigned_to' => ['nullable', Rule::in($this->staffList()->keys()->all())]]);
        if ($d['action'] === 'status' && empty($d['status'])) return back()->withErrors(['status' => 'Choose a status.']);
        $n = 0;
        foreach (Lead::whereIn('id', $d['ids'])->get() as $lead) {
            $d['action'] === 'status' ? $this->setStatus($lead, $d['status']) : $this->assignTo($lead, $d['assigned_to'] ?? null);
            $n++;
        }
        Admin::log('lead_bulk', null, "{$d['action']} on $n lead(s)");

        return back()->with('status', "$n lead(s) updated.");
    }

    public function export(Request $request)
    {
        abort_unless($request->user()->allows('leads_marketing'), 403, 'You do not have permission to export leads.');
        $rows = $this->query($request)->with('categories')->get();
        Admin::log('lead_export', null, $rows->count().' lead(s) exported');
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;

        return response()->streamDownload(function () use ($rows, $safe) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, ['Lead ID', 'Name', 'WhatsApp', 'Gender', 'UK size', 'Categories', 'Brands', 'Budget', 'Status', 'Source', 'Campaign', 'Marketing consent', 'Opted out', 'Registered', 'Last contacted', 'Next follow-up', 'Converted']);
            foreach ($rows as $l) {
                fputcsv($o, array_map($safe, [$l->lead_code, $l->name, $l->phone_e164, $l->gender, $l->size_uk, implode('; ', $l->category_keys), implode('; ', $l->brand_keys), $l->budget_label, $l->status_label, $l->source, $l->utm_campaign,
                    $l->marketing_consent ? 'yes' : 'no', $l->opted_out_at ? 'yes' : 'no', $l->created_at->toDateTimeString(), $l->last_contacted_at?->toDateTimeString(), $l->next_follow_up_at?->toDateString(), $l->converted_at?->toDateString()]));
            }
            fclose($o);
        }, 'zaari-leads-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    protected function setStatus(Lead $lead, string $status, ?string $note = null): void
    {
        if ($lead->status === $status) return;
        $from = $lead->status;
        $lead->status = $status;
        if ($status === 'converted' && ! $lead->converted_at) $lead->converted_at = now();
        $lead->save();
        $this->leads->log($lead, 'status', config("leads.statuses.$from.label").' → '.config("leads.statuses.$status.label").($note ? ": $note" : ''), ['from' => $from, 'to' => $status, 'text' => $note]);
        Admin::log('lead_status', $lead, $lead->lead_code.": $from → $status");
    }

    protected function assignTo(Lead $lead, $userId): void
    {
        $lead->update(['assigned_to' => $userId]);
        $name = $userId ? User::find($userId)?->name : null;
        $this->leads->log($lead, 'assigned', $name ? "Assigned to $name" : 'Unassigned', ['user_id' => $userId]);
    }

    protected function sync(Lead $lead, string $relation, array $values): void
    {
        $values = array_values(array_unique(array_filter($values)));
        $lead->$relation()->whereNotIn('key', $values)->delete();
        $have = $lead->$relation()->pluck('key')->all();
        foreach (array_diff($values, $have) as $v) $lead->$relation()->create(['key' => $v]);
    }
}
