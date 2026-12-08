<nav class="mb-5 flex flex-wrap gap-2 text-sm" aria-label="Showroom">
    @foreach([['Settings', 'admin.showroom.settings', 'admin/showroom'], ['Departments', 'admin.showroom.sections', 'admin/showroom/sections*'], ['3D models', 'admin.showroom.models', 'admin/showroom/models*'], ['Report', 'admin.showroom.report', 'admin/showroom/report*']] as [$l, $r, $p])
    <a href="{{ route($r) }}" class="px-4 py-2 {{ request()->is($p) ? 'bg-ink text-ivory' : 'border border-line bg-white hover:border-ink' }}">{{ $l }}</a>
    @endforeach
    <a href="{{ route('virtual-store') }}" target="_blank" class="ml-auto px-2 py-2 text-mute underline">Open the virtual store ↗</a>
</nav>
