@php
    use App\Domain\Appearance\Support\Sections;
    use App\Filament\Pages\Appearance\SectionsPage;
    $sections = $this->sections;
    $shown = count(array_filter($sections, fn ($s) => $s['data']['enabled'] ?? true));
    $card = 'border-radius:.75rem;border:1px solid rgba(127,127,127,.2);background:var(--fi-section-bg, white);';
    $badge = 'display:inline-block;border:1px solid rgba(127,127,127,.35);border-radius:.375rem;padding:0 .4rem;font-size:.68rem;opacity:.8;white-space:nowrap';
    $tz = (string) config('store.display_timezone');
@endphp
<div style="display:grid;gap:1rem;max-width:72rem">
    <section aria-labelledby="add-section" style="{{ $card }}padding:1rem">
        <h2 id="add-section" style="font-size:.875rem;font-weight:600;margin-bottom:.75rem">Add a section</h2>
        <div style="display:grid;gap:.5rem;grid-template-columns:repeat(auto-fill,minmax(8.5rem,1fr))">
            @foreach (Sections::TYPES as $type => [$label])
                <button type="button" wire:click="mountAction('addSection', { type: '{{ $type }}' })"
                    title="{{ $label }}"
                    style="display:flex;flex-direction:column;align-items:center;gap:.4rem;border-radius:.5rem;border:1px solid rgba(127,127,127,.25);padding:.75rem .5rem;text-align:center"
                    >
                    <x-filament::icon :icon="SectionsPage::ICONS[$type] ?? 'heroicon-o-rectangle-stack'" style="width:1.1rem;height:1.1rem;color:var(--primary-600)" />
                    <span style="font-size:.72rem;line-height:1.2">{{ SectionsPage::typeLabel($type) }}</span>
                </button>
            @endforeach
        </div>
    </section>

    <section aria-labelledby="homepage-layout" style="{{ $card }}padding:1rem">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin-bottom:.75rem">
            <h2 id="homepage-layout" style="font-size:.875rem;font-weight:600;display:flex;align-items:center;gap:.5rem">
                <x-filament::icon icon="heroicon-o-rectangle-stack" style="width:1rem;height:1rem;color:var(--primary-600)" />
                Homepage layout
                <span style="font-size:.75rem;font-weight:400;opacity:.65">{{ $shown }} of {{ count($sections) }} showing</span>
            </h2>
            <x-filament::button tag="a" :href="rtrim((string) config('store.storefront_url'), '/').'/'" target="_blank" color="gray" size="sm" icon="heroicon-o-arrow-top-right-on-square">
                View site
            </x-filament::button>
        </div>

        @if ($sections === [])
            <p style="padding:2rem 0;text-align:center;font-size:.875rem;opacity:.65">No sections yet. Add one above.</p>
        @else
            <ol style="display:grid;gap:.5rem">
                @foreach ($sections as $i => $section)
                    @php
                        $d = $section['data'];
                        $on = $d['enabled'] ?? true;
                        $variants = Sections::TYPES[$section['type']][1] ?? [];
                    @endphp
                    <li wire:key="section-{{ $d['id'] ?? $i }}" style="display:flex;align-items:center;gap:.5rem;padding:.6rem .75rem;border-radius:.5rem;border:1px solid rgba(127,127,127,.2);{{ $on ? '' : 'background:rgba(127,127,127,.06)' }}">
                        <div style="display:flex;flex-direction:column">
                            <x-filament::icon-button icon="heroicon-m-arrow-up" size="xs" color="gray" label="Move up" wire:click="moveSection({{ $i }}, -1)" :disabled="$i === 0" />
                            <x-filament::icon-button icon="heroicon-m-arrow-down" size="xs" color="gray" label="Move down" wire:click="moveSection({{ $i }}, 1)" :disabled="$i === count($sections) - 1" />
                        </div>
                        <span style="width:1.25rem;text-align:right;font-size:.7rem;opacity:.6;font-variant-numeric:tabular-nums">{{ $i + 1 }}</span>
                        <span style="display:grid;place-items:center;width:2.25rem;height:2.25rem;border-radius:.5rem;flex:none;background:color-mix(in oklab, var(--primary-500) 12%, transparent);{{ $on ? '' : 'opacity:.5;' }}">
                            <x-filament::icon :icon="SectionsPage::ICONS[$section['type']] ?? 'heroicon-o-rectangle-stack'" style="width:1rem;height:1rem;color:var(--primary-600)" />
                        </span>
                        <button type="button" wire:click="mountAction('editSection', { index: {{ $i }} })" style="flex:1;min-width:0;text-align:left;{{ $on ? '' : 'opacity:.6' }}">
                            <span style="display:block;font-size:.875rem;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $d['title'] ?: SectionsPage::typeLabel($section['type']) }}</span>
                            <span style="display:block;font-size:.75rem;opacity:.65;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                                {{ SectionsPage::typeLabel($section['type']) }}@if (count($variants) > 1) · {{ ucfirst($d['variant'] ?? $variants[0]) }}@endif
                                @if (($d['visible_on'] ?? 'all') !== 'all') · {{ Sections::VISIBLE_ON[$d['visible_on']] }}@endif
                                @if ($d['starts_at'] ?? null) · from {{ \Illuminate\Support\Carbon::parse($d['starts_at'])->timezone($tz)->format('j M, H:i') }}@endif
                                @if ($d['ends_at'] ?? null) · until {{ \Illuminate\Support\Carbon::parse($d['ends_at'])->timezone($tz)->format('j M, H:i') }}@endif
                            </span>
                        </button>
                        @unless ($on)
                            <span style="{{ $badge }}">Hidden</span>
                        @endunless
                        <button type="button" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $on ? 'Hide section' : 'Show section' }}" wire:click="toggleSection({{ $i }})"
                            style="position:relative;width:2.25rem;height:1.25rem;border-radius:999px;flex:none;transition:background .15s;background:{{ $on ? 'var(--primary-600)' : 'rgba(127,127,127,.35)' }}">
                            <span style="position:absolute;top:.125rem;{{ $on ? 'left:1.125rem' : 'left:.125rem' }};width:1rem;height:1rem;border-radius:999px;background:white;box-shadow:0 1px 2px rgba(0,0,0,.2);transition:left .15s"></span>
                        </button>
                        <x-filament::icon-button icon="heroicon-o-pencil-square" color="gray" label="Edit" wire:click="mountAction('editSection', { index: {{ $i }} })" />
                        <x-filament::icon-button icon="heroicon-o-document-duplicate" color="gray" label="Duplicate" wire:click="duplicateSection({{ $i }})" />
                        <x-filament::icon-button icon="heroicon-o-trash" color="danger" label="Delete" wire:click="mountAction('deleteSection', { index: {{ $i }} })" />
                    </li>
                @endforeach
            </ol>
        @endif
        <p style="margin-top:.75rem;font-size:.75rem;opacity:.65">Changes save to the draft. Use Preview draft to check, then Publish to make them live.</p>
    </section>
</div>
