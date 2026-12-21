<x-filament-widgets::widget>
    <x-filament::section>
        <div style="display:flex;flex-wrap:wrap;align-items:end;justify-content:space-between;gap:.5rem;margin-bottom:1rem">
            <div>
                <h2 style="font-size:1.25rem;font-weight:700">Hello, {{ auth()->user()?->name }}</h2>
                <p style="font-size:.875rem;opacity:.7">{{ now(config('store.display_timezone'))->format('l, j F Y') }} · Quick access</p>
            </div>
        </div>
        <nav aria-label="Quick access" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(6.75rem,1fr));gap:.5rem">
            @foreach ($this->tiles() as $tile)
                <a href="{{ $tile['url'] }}" class="fi-quick-tile"
                   style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.5rem;text-align:center;padding:1rem .5rem;border-radius:.75rem;border:1px solid rgba(127,127,127,.2)">
                    <span style="display:flex;align-items:center;justify-content:center;width:2.5rem;height:2.5rem;border-radius:.6rem;background:{{ $tile['tone'] }}1f;color:{{ $tile['tone'] }}">
                        <x-filament::icon :icon="$tile['icon']" style="width:1.25rem;height:1.25rem" />
                    </span>
                    <span style="font-size:.8rem;font-weight:600;line-height:1.2">{{ $tile['label'] }}</span>
                </a>
            @endforeach
        </nav>
        <style>.fi-quick-tile{transition:border-color .15s,box-shadow .15s}.fi-quick-tile:hover,.fi-quick-tile:focus-visible{border-color:rgb(245 158 11);box-shadow:0 4px 14px rgba(0,0,0,.08);outline:none}</style>
    </x-filament::section>
</x-filament-widgets::widget>
