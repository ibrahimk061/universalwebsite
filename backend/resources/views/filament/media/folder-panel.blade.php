@php
    $tree = $this->folderTree();
    $current = $this->folder;
    $user = auth()->user();
    $canUpdate = $user?->can('update', new \App\Domain\Media\Models\MediaFolder) ?? false;
    $canDelete = $user?->can('delete', new \App\Domain\Media\Models\MediaFolder) ?? false;
    $item = function (string $key, string $label, int $count, int $depth = 1) use ($current) {
        $active = $current === $key;
        return [
            'key' => $key, 'label' => $label, 'count' => $count, 'active' => $active,
            'style' => 'padding-left:'.(0.5 + ($depth - 1) * 0.9).'rem;'.($active ? 'background:color-mix(in oklab, var(--primary-500) 12%, transparent);color:var(--primary-600);font-weight:600;' : ''),
        ];
    };
@endphp
<nav aria-label="Media folders" class="fi-section" style="border-radius:.75rem;border:1px solid rgba(127,127,127,.2);background:var(--fi-section-bg, white);padding:.75rem">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:.5rem">
        <p style="font-size:.75rem;font-weight:600;text-transform:uppercase;letter-spacing:.05em;opacity:.7">Folders</p>
        @if ($this->newFolderAction->isVisible())
            {{ $this->newFolderAction->iconButton()->size('sm')->tooltip('New folder') }}
        @endif
    </div>
    <ul style="display:grid;gap:.125rem;font-size:.875rem">
        @foreach ([$item('all', 'All files', $tree['all']), $item('none', 'No folder', $tree['none'])] as $row)
            <li>
                <button type="button" wire:click="selectFolder('{{ $row['key'] }}')" aria-current="{{ $row['active'] ? 'true' : 'false' }}"
                    style="display:flex;width:100%;align-items:center;justify-content:space-between;gap:.5rem;border-radius:.375rem;padding-top:.375rem;padding-bottom:.375rem;padding-right:.5rem;{{ $row['style'] }}">
                    <span style="display:flex;align-items:center;gap:.5rem">
                        <x-filament::icon :icon="$row['key'] === 'all' ? \Filament\Support\Icons\Heroicon::OutlinedSquares2x2 : \Filament\Support\Icons\Heroicon::OutlinedInbox" style="width:1rem;height:1rem" />
                        {{ $row['label'] }}
                    </span>
                    <span style="font-size:.75rem;opacity:.6">{{ $row['count'] }}</span>
                </button>
            </li>
        @endforeach
        @foreach ($tree['folders'] as $folder)
            @php($row = $item((string) $folder['id'], $folder['name'], $folder['count'], $folder['depth']))
            <li style="display:flex;align-items:center;gap:.125rem">
                <button type="button" wire:click="selectFolder('{{ $row['key'] }}')" aria-current="{{ $row['active'] ? 'true' : 'false' }}"
                    style="display:flex;flex:1;min-width:0;align-items:center;justify-content:space-between;gap:.5rem;border-radius:.375rem;padding-top:.375rem;padding-bottom:.375rem;padding-right:.5rem;{{ $row['style'] }}">
                    <span style="display:flex;align-items:center;gap:.5rem;min-width:0">
                        <x-filament::icon :icon="$row['active'] ? \Filament\Support\Icons\Heroicon::OutlinedFolderOpen : \Filament\Support\Icons\Heroicon::OutlinedFolder" style="width:1rem;height:1rem;flex:none" />
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $row['label'] }}</span>
                    </span>
                    <span style="font-size:.75rem;opacity:.6">{{ $row['count'] }}</span>
                </button>
                @if ($canUpdate)
                    {{ ($this->renameFolderAction)(['folder' => $folder['id']])->iconButton()->size('xs')->color('gray')->tooltip('Rename '.$folder['name']) }}
                @endif
                @if ($canDelete)
                    {{ ($this->deleteFolderAction)(['folder' => $folder['id']])->iconButton()->size('xs')->tooltip('Delete '.$folder['name']) }}
                @endif
            </li>
        @endforeach
    </ul>
    @if ($tree['folders'] === [])
        <p style="margin-top:.5rem;font-size:.75rem;opacity:.6">No folders yet. Create one to group banners, products and more.</p>
    @endif
</nav>
