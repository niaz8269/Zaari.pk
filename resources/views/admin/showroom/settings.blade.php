@extends('admin.layout')
@section('title', 'Virtual store')
@section('content')
<h1 class="text-4xl">Virtual store</h1>
<p class="mt-1 text-sm text-mute">The optional 3D showroom. Customers can always shop normally; nothing here changes the normal shop.</p>
<div class="mt-5">@include('admin.showroom._nav')</div>
<div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
<form method="post" action="{{ route('admin.showroom.update') }}" enctype="multipart/form-data" class="space-y-5 border border-line bg-white p-6">@csrf @method('PUT')
    <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="enabled" value="1" class="mt-1" @checked(old('enabled', \App\Support\Showroom::enabled()))><span><strong>Virtual store is on.</strong> When off, the page, the homepage entrance and its data all disappear (visitors get the normal shop).</span></label>
    <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="audio" value="1" class="mt-1" @checked(old('audio', \App\Support\Showroom::audio()))><span><strong>Offer optional sound.</strong> Sound is always off until a visitor turns it on. Untick to remove the sound controls completely.</span></label>
    <div><label class="label" for="t">Entrance headline</label><input id="t" name="title" class="field" maxlength="80" value="{{ old('title', \App\Support\Showroom::title()) }}" required></div>
    <div><label class="label" for="s">Entrance text</label><textarea id="s" name="subtitle" rows="3" class="field" maxlength="240" required>{{ old('subtitle', \App\Support\Showroom::subtitle()) }}</textarea></div>
    <div><label class="label" for="x">Text on the big screen inside the store</label><input id="x" name="screen_text" class="field" maxlength="40" value="{{ old('screen_text', \App\Support\Showroom::screenText()) }}" required><p class="mt-1 text-xs text-mute">Shown under the ZAARI wordmark on the digital wall, for example “NEW ARRIVALS EVERY FRIDAY”.</p></div>
    <div><label class="label" for="q">Starting quality</label>
        <select id="q" name="quality" class="field">@foreach(['auto' => 'Automatic (recommended): chosen from the visitor\'s device', 'high' => 'High', 'balanced' => 'Balanced', 'performance' => 'Performance mode'] as $k => $l)<option value="{{ $k }}" @selected(old('quality', \App\Support\Showroom::quality()) === $k)>{{ $l }}</option>@endforeach</select>
        <p class="mt-1 text-xs text-mute">Visitors can still change quality themselves, and the choice they make is remembered.</p></div>
    <fieldset><legend class="label">Lighting</legend>
        <div class="mt-2 space-y-2">@foreach(\App\Support\Showroom::LIGHTING as $k => [$name, $desc])
            <div class="flex items-start justify-between gap-3 border border-line p-3 text-sm has-[:checked]:border-ink"><label class="flex cursor-pointer items-start gap-2"><input type="radio" name="lighting" value="{{ $k }}" class="mt-1" @checked(old('lighting', \App\Support\Showroom::lighting()) === $k)><span><strong>{{ $name }}</strong><br><span class="text-xs text-mute">{{ $desc }}</span></span></label>
                <a href="{{ route('virtual-store', ['preview' => 1, 'lighting' => $k, 'enter' => 1]) }}" target="_blank" rel="noopener" class="shrink-0 text-xs underline">Try it ↗</a></div>@endforeach</div>
        <p class="mt-1 text-xs text-mute">"Try it" opens the store as a staff preview with that lighting, without saving. Pick one and Save to make it live for visitors.</p></fieldset>
    <div><label class="label" for="b">Entrance banner (optional background image)</label>
        @if($b = \App\Support\Showroom::banner())<img src="{{ $b }}" alt="" class="mb-2 h-24 w-auto border border-line"><label class="mb-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_banner" value="1"> Remove this banner</label>@endif
        <input id="b" type="file" name="banner" accept="image/jpeg,image/png,image/webp" class="field"><p class="mt-1 text-xs text-mute">JPG, PNG or WebP up to 6 MB. It sits faintly behind the entrance text.</p></div>
    <div><label class="label" for="m">Store music (optional)</label>
        @if($m = \App\Support\Showroom::music())<audio controls preload="none" src="{{ $m }}" class="mb-2 w-full"></audio><label class="mb-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_music" value="1"> Remove this music (go back to the built-in ambient sound)</label>@endif
        <input id="m" type="file" name="music" accept="audio/mpeg,audio/ogg,audio/mp4,audio/wav,.mp3,.ogg,.m4a,.wav" class="field"><p class="mt-1 text-xs text-mute">MP3, OGG, M4A or WAV up to 8 MB. It loops quietly while sound is on. Only upload music you own or have a licence to use publicly. Visitors still start it themselves with the sound button, and the “Offer optional sound” box above must be ticked.</p></div>
    <button class="btn-dark !px-6 !py-2.5">Save settings</button>
</form>
<aside class="space-y-4">
    <div class="border border-line bg-white p-5 text-sm"><h2 class="text-2xl">What visitors see now</h2>
        <ul class="mt-3 divide-y divide-line">@forelse($live as [$t, $n])<li class="flex justify-between py-1.5"><span>{{ $t }}</span><span class="text-mute">{{ $n }} product(s)</span></li>@empty<li class="py-2 text-mute">No department has an available product, so the Enter button is replaced by a “restocking” message.</li>@endforelse</ul>
        <p class="mt-3 text-xs text-mute">{{ $active }} of {{ $sections }} department(s) active · {{ $models }} 3D model(s). Departments with nothing in stock are hidden automatically. This list is refreshed about every minute.</p></div>
    <div class="border border-line bg-white p-5 text-sm"><h2 class="text-2xl">Quick links</h2>
        <ul class="mt-2 space-y-1.5"><li><a class="underline" href="{{ route('admin.showroom.sections') }}">Manage departments and pin products</a></li><li><a class="underline" href="{{ route('admin.showroom.models') }}">Upload 3D models</a></li><li><a class="underline" href="{{ route('admin.showroom.report') }}">See how it is used</a></li></ul></div>
</aside>
</div>
@endsection
