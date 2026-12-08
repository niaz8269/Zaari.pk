<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadSegment;
use App\Services\LeadSegmentService;
use App\Support\Admin;
use Illuminate\Http\Request;

class LeadSegmentController extends Controller
{
    public function __construct(protected LeadSegmentService $segments) {}

    public function index(Request $request)
    {
        $filters = $this->segments->clean($request->query());
        $builder = null;
        if ($filters) {
            $q = fn () => $this->segments->apply(Lead::query(), $filters);
            $builder = [
                'filters' => $filters, 'total' => $q()->count(),
                'marketing' => $q()->where('marketing_consent', true)->whereNull('opted_out_at')->count(),
                'sample' => $q()->with('brands')->latest('id')->limit(10)->get(),
            ];
        }
        $saved = LeadSegment::orderBy('name')->get()->each(fn ($s) => $s->count = $this->segments->apply(Lead::query(), $s->filters)->count());

        return view('admin.leads.segments', ['breakdown' => $this->segments->breakdown(), 'builder' => $builder, 'saved' => $saved, 'filters' => $filters]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:120', 'unique:lead_segments,name']]);
        $filters = $this->segments->clean($request->input('filters', []));
        if (! $filters) return back()->withErrors(['name' => 'Choose at least one filter before saving a segment.']);
        $s = LeadSegment::create(['name' => $d['name'], 'filters' => $filters, 'created_by' => auth()->id()]);
        Admin::log('lead_segment_saved', $s, $s->name);

        return redirect()->route('admin.lead-segments.index', $filters)->with('status', 'Segment saved.');
    }

    public function destroy(LeadSegment $segment)
    {
        Admin::log('lead_segment_deleted', $segment, $segment->name);
        $segment->delete();

        return redirect()->route('admin.lead-segments.index')->with('status', 'Segment deleted. The leads in it are unaffected.');
    }
}
