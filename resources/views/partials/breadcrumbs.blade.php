<nav aria-label="Breadcrumb" class="text-xs text-mute">
    <ol class="flex flex-wrap items-center gap-1.5">
        @foreach($crumbs as $i => $c)
            <li class="flex items-center gap-1.5">
                @if($c[1])<a href="{{ $c[1] }}" class="hover:text-ink">{{ $c[0] }}</a>@else<span aria-current="page" class="text-ink">{{ $c[0] }}</span>@endif
                @unless($loop->last)<span aria-hidden="true">/</span>@endunless
            </li>
        @endforeach
    </ol>
</nav>
