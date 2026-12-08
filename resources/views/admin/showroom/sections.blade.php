@extends('admin.layout')
@section('title', 'Showroom departments')
@section('content')
<div class="flex flex-wrap items-center justify-between gap-3"><h1 class="text-4xl">Showroom departments</h1><a href="{{ route('admin.showroom.sections.create') }}" class="btn-dark !px-5 !py-2.5">New department</a></div>
<p class="mt-1 text-sm text-mute">Each department is a wall in the virtual store. Fill it by a rule (brand, new arrivals, sale…), by hand-picked products, or both. A department with nothing in stock is hidden from visitors.</p>
<div class="mt-5">@include('admin.showroom._nav')</div>
<div class="overflow-x-auto border border-line bg-white"><table class="w-full min-w-[760px] text-sm"><thead class="bg-beige text-left text-xs uppercase tracking-wider"><tr><th class="p-3">Order</th><th class="p-3">Department</th><th class="p-3">Filled by</th><th class="p-3">Pinned</th><th class="p-3">Showing now</th><th class="p-3">State</th></tr></thead><tbody>
@forelse($sections as $s)
<tr class="border-t border-line"><td class="p-3 tabular-nums">{{ $s->position }}</td>
    <td class="p-3"><a class="font-medium underline" href="{{ route('admin.showroom.sections.edit', $s) }}">{{ $s->title }}</a><span class="ml-2 inline-block h-3 w-3 align-middle" style="background: {{ $s->accent }}"></span><br><span class="text-xs text-mute">{{ $s->tagline }}</span></td>
    <td class="p-3">{{ ['rules' => 'Rule', 'manual' => 'Hand-picked only', 'mixed' => 'Hand-picked, then rule'][$s->kind] }}@if($s->kind !== 'manual' && ($s->rule['type'] ?? null)): <span class="text-mute">{{ $s->rule['type'] }}@if(($s->rule['brand'] ?? null)) · {{ $s->rule['brand'] }}@endif @if(!empty($s->rule['words'])) · {{ implode(', ', $s->rule['words']) }}@endif</span>@endif</td>
    <td class="p-3">{{ $s->products_count }}</td><td class="p-3">{{ $s->shown }} / {{ $s->slot_limit }}</td>
    <td class="p-3">{{ $s->is_active ? ($s->shown ? 'Visible' : 'Hidden: nothing in stock') : 'Switched off' }}</td></tr>
@empty<tr><td colspan="6" class="p-8 text-center text-mute">No departments yet.</td></tr>@endforelse
</tbody></table></div>
@endsection
