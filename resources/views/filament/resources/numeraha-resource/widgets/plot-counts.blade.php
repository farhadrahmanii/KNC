<x-filament-widgets::widget>
    {{-- Plain CSS so the grid needs no Tailwind rebuild: 2 cards per line on mobile, 4 on desktop. --}}
    <style>
        .plot-counts-grid { display: grid; gap: 1rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (min-width: 1024px) { .plot-counts-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .plot-counts-grid + .plot-counts-grid { margin-top: 1.5rem; }
    </style>

    <div class="plot-counts-grid">
        @foreach ($totals as $stat)
            {{ $stat }}
        @endforeach
    </div>

    @if (count($cards))
        <div class="plot-counts-grid">
            @foreach ($cards as $stat)
                {{ $stat }}
            @endforeach
        </div>
    @endif
</x-filament-widgets::widget>
