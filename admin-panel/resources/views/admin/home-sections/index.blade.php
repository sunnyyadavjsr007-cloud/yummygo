@extends('layouts.admin')

@section('title', 'Home Section Management')
@section('header', 'Home Section Management')
@section('subtitle', 'Configure homepage sections for each service and drag to reorder.')

@section('content')
@php
    use App\Models\HomeSection;
    use App\Services\MediaStorage;

    $serviceType = $serviceType ?? 'grocery';
    $services = $services ?? collect();
    $activeService = $services->firstWhere('slug', $serviceType);
    $accentColor = $activeService?->header_color ?: '#4F46E5';
    $typeLabels = HomeSection::TYPES;
    $layoutLabels = [
        'grid' => 'Grid',
        'category_grid' => 'Card Grid',
        'subcategory_chips' => 'Chips',
        'product_rail' => 'Product Rail',
        'store_rail' => 'Store Rail',
        'banner' => 'Banner',
        'hero' => 'Hero',
        'combo_offer' => 'Combo Offer',
        'scroller' => 'Scroller',
    ];

    $serviceTabs = $services->map(fn ($service) => [
        'name' => $service->header_label ?: $service->name,
        'slug' => $service->slug,
        'color' => $service->header_color ?: '#4F46E5',
        'active' => $serviceType === $service->slug,
        'enabled' => (bool) $service->is_active,
        'url' => route('admin.home-sections.index', ['service_type' => $service->slug]),
    ])->values();

    $sectionCards = collect($sections ?? [])->map(function ($section) use ($serviceType, $typeLabels, $layoutLabels) {
        $model = $section['model'] ?? null;
        $configuration = $model?->configuration ?? [];
        $style = $section['style'] ?? [];
        $layout = $style['layout_variant'] ?? ($configuration['layout_variant'] ?? 'grid');
        $type = $section['type'] ?? 'custom_section';
        $source = $section['source'] ?? 'dynamic';

        return [
            'token' => $section['token'],
            'model' => $model,
            'sort_order' => (int) ($section['sort_order'] ?? 0),
            'title' => $section['title'] ?: 'Untitled section',
            'subtitle' => $section['subtitle'] ?: '',
            'type_label' => $typeLabels[$type] ?? ucwords(str_replace('_', ' ', $type)),
            'layout_label' => $layoutLabels[$layout] ?? ucwords(str_replace('_', ' ', (string) $layout)),
            'source' => $source,
            'is_active' => (bool) ($section['is_active'] ?? false),
            'edit_url' => $source === 'dynamic' && $model
                ? route('admin.home-sections.edit', $model)
                : route('admin.home-sections.built-in.edit', ['token' => $section['token'], 'service_type' => $serviceType]),
            'toggle_url' => $source === 'dynamic' && $model
                ? route('admin.home-sections.toggle', $model)
                : route('admin.home-sections.built-in.toggle', $section['token']),
            'destroy_url' => $source === 'dynamic' && $model
                ? route('admin.home-sections.destroy', $model)
                : null,
        ];
    })->values();
@endphp

<style>
    .hs-page { --hs-accent: {{ $accentColor }}; }

    .hs-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 16px;
    }
    .hs-tab {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 7px 14px;
        border-radius: 999px;
        border: 1px solid var(--border, rgba(15, 23, 42, .12));
        background: #fff;
        color: #475569;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
        transition: all .15s ease;
    }
    .hs-tab:hover { border-color: var(--hs-accent); color: var(--hs-accent); }
    .hs-tab.active {
        background: var(--hs-accent);
        border-color: var(--hs-accent);
        color: #fff;
    }
    .hs-tab .hs-tab-off {
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
        opacity: .7;
    }

    .hs-toolbar {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
        justify-content: flex-end;
        margin-bottom: 16px;
    }

    .hs-stats {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 12px;
        margin-bottom: 18px;
    }
    @media (max-width: 720px) { .hs-stats { grid-template-columns: repeat(2, 1fr); } }
    .hs-stat {
        border: 1px solid var(--border, rgba(15, 23, 42, .08));
        border-radius: 14px;
        background: #fff;
        padding: 14px 16px;
    }
    .hs-stat__label { font-size: 12px; color: #64748b; font-weight: 600; }
    .hs-stat__value { font-size: 24px; font-weight: 800; line-height: 1.1; margin-top: 2px; }

    .hs-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .hs-item {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        border: 1px solid var(--border, rgba(15, 23, 42, .1));
        border-radius: 14px;
        background: #fff;
        padding: 14px 16px;
    }
    .hs-item.is-dragging { opacity: .45; }
    .hs-item.is-drop-target { border-color: var(--hs-accent); box-shadow: 0 0 0 2px color-mix(in srgb, var(--hs-accent) 22%, transparent); }
    .hs-item__grip { color: #94a3b8; cursor: grab; padding-top: 2px; }
    .hs-item__body { flex: 1 1 auto; min-width: 0; }
    .hs-item__badges { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 6px; }
    .hs-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 2px 8px;
        border-radius: 999px;
        background: #f1f5f9;
        color: #475569;
        font-size: 11px;
        font-weight: 700;
    }
    .hs-badge.is-order { background: color-mix(in srgb, var(--hs-accent) 14%, #fff); color: var(--hs-accent); }
    .hs-badge.is-live { background: #dcfce7; color: #15803d; }
    .hs-badge.is-hidden { background: #fef3c7; color: #b45309; }
    .hs-badge.is-builtin { background: #e2e8f0; color: #334155; }
    .hs-badge.is-custom { background: color-mix(in srgb, var(--hs-accent) 16%, #fff); color: var(--hs-accent); }
    .hs-item__title { font-weight: 700; color: #0f172a; }
    .hs-item__subtitle { font-size: 12.5px; color: #64748b; margin-top: 1px; }

    .hs-item__actions { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
    .hs-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        border-radius: 9px;
        border: 1px solid var(--border, rgba(15, 23, 42, .14));
        background: #fff;
        color: #475569;
        cursor: pointer;
        text-decoration: none;
        transition: all .15s ease;
    }
    .hs-action:hover { border-color: var(--hs-accent); color: var(--hs-accent); }
    .hs-action--danger:hover { border-color: #ef4444; color: #ef4444; }
    .hs-action--edit { width: auto; padding: 0 12px; gap: 6px; font-size: 12.5px; font-weight: 700; }

    .hs-switch {
        position: relative;
        width: 42px;
        height: 24px;
        border-radius: 999px;
        border: none;
        background: #cbd5e1;
        cursor: pointer;
        padding: 0;
        transition: background .15s ease;
    }
    .hs-switch::after {
        content: "";
        position: absolute;
        top: 3px;
        left: 3px;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: #fff;
        transition: transform .15s ease;
    }
    .hs-switch.is-on { background: #16a34a; }
    .hs-switch.is-on::after { transform: translateX(18px); }

    .hs-empty { text-align: center; color: #94a3b8; padding: 48px 16px; }

    .hs-save-bar {
        margin-top: 16px;
        padding-top: 16px;
        border-top: 1px solid var(--border, rgba(15, 23, 42, .1));
    }
</style>

<div class="hs-page">

    <div class="hs-tabs" aria-label="Service modules">
        @foreach($serviceTabs as $service)
            <a class="hs-tab {{ $service['active'] ? 'active' : '' }}" href="{{ $service['url'] }}" style="--hs-accent: {{ $service['color'] }};">
                <i class="fas {{ $service['active'] ? 'fa-circle-check' : 'fa-circle' }}"></i>
                {{ $service['name'] }}
                @unless($service['enabled'])
                    <span class="hs-tab-off">Off</span>
                @endunless
            </a>
        @endforeach
    </div>

    <div class="hs-toolbar">
        <a href="{{ route('admin.home-promos.index', ['service_type' => $serviceType]) }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-bolt me-1"></i>Promo Index
        </a>
        <a href="{{ route('admin.settings.homepage') }}" class="btn btn-outline-secondary btn-sm">Homepage Content</a>
        <a href="{{ route('admin.home-sections.create', ['service_type' => $serviceType]) }}" class="btn btn-primary btn-sm" style="background: {{ $accentColor }}; border-color: {{ $accentColor }};">
            <i class="fas fa-plus me-1"></i>Add Section
        </a>
    </div>

    <div class="hs-stats">
        <div class="hs-stat">
            <div class="hs-stat__label">Total Sections</div>
            <div class="hs-stat__value">{{ $summary['total'] }}</div>
        </div>
        <div class="hs-stat">
            <div class="hs-stat__label">Live</div>
            <div class="hs-stat__value text-success">{{ $summary['active'] }}</div>
        </div>
        <div class="hs-stat">
            <div class="hs-stat__label">Built-in</div>
            <div class="hs-stat__value">{{ $summary['built_in'] }}</div>
        </div>
        <div class="hs-stat">
            <div class="hs-stat__label">Custom</div>
            <div class="hs-stat__value">{{ $summary['dynamic'] }}</div>
        </div>
    </div>

    <div class="table-card p-3">
        <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
                <h5 class="mb-1 fw-bold">{{ $activeService?->name ?? ucfirst($serviceType) }} Sections</h5>
                <p class="small text-muted mb-0">Drag to reorder, then save. Use Edit to configure each section's content.</p>
            </div>
        </div>

        <div class="hs-list" id="sectionOrderList">
            @forelse($sectionCards as $card)
                <div class="hs-item" draggable="true" data-token="{{ $card['token'] }}">
                    <span class="hs-item__grip" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span>
                    <div class="hs-item__body">
                        <div class="hs-item__badges">
                            <span class="hs-badge is-order">#{{ $card['sort_order'] }}</span>
                            <span class="hs-badge"><i class="fas fa-layer-group"></i>{{ $card['type_label'] }}</span>
                            <span class="hs-badge"><i class="fas fa-border-all"></i>{{ $card['layout_label'] }}</span>
                            <span class="hs-badge {{ $card['source'] === 'built_in' ? 'is-builtin' : 'is-custom' }}">{{ ucfirst(str_replace('_', ' ', $card['source'])) }}</span>
                            <span class="hs-badge {{ $card['is_active'] ? 'is-live' : 'is-hidden' }}">{{ $card['is_active'] ? 'Live' : 'Hidden' }}</span>
                        </div>
                        <div class="hs-item__title">{{ $card['title'] }}</div>
                        <div class="hs-item__subtitle">{{ $card['subtitle'] ?: 'No subtitle set.' }}</div>
                    </div>
                    <div class="hs-item__actions">
                        <a href="{{ $card['edit_url'] }}" class="hs-action hs-action--edit" title="Edit section">
                            <i class="fas fa-pen-to-square"></i><span>Edit</span>
                        </a>
                        <form method="POST" action="{{ $card['toggle_url'] }}" class="m-0">
                            @csrf
                            <input type="hidden" name="service_type" value="{{ $serviceType }}">
                            <button type="submit" class="hs-switch {{ $card['is_active'] ? 'is-on' : '' }}" title="{{ $card['is_active'] ? 'Hide section' : 'Show section' }}" aria-label="{{ $card['is_active'] ? 'Hide section' : 'Show section' }}"></button>
                        </form>
                        @if($card['destroy_url'])
                            <form method="POST" action="{{ $card['destroy_url'] }}" class="m-0" onsubmit="return confirm('Delete this home section?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="hs-action hs-action--danger" title="Delete section" aria-label="Delete section">
                                    <i class="fas fa-trash-can"></i>
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @empty
                <div class="hs-empty">
                    <i class="fas fa-layer-group fs-1 mb-3 d-block"></i>
                    No sections configured for this service yet.
                </div>
            @endforelse
        </div>

        <div class="hs-save-bar">
            <form method="POST" action="{{ route('admin.home-sections.reorder') }}" id="reorderForm">
                @csrf
                <input type="hidden" name="service_type" value="{{ $serviceType }}">
                <div id="orderedTokensFields"></div>
                <button type="submit" class="btn btn-primary" style="background: {{ $accentColor }}; border-color: {{ $accentColor }};">
                    <i class="fas fa-floppy-disk me-2"></i>Save Section Order
                </button>
            </form>
        </div>
    </div>

    {{--
      Widget Elements palette and the live phone preview panel are disabled for now.
      Kept here (commented out) so they can be reinstated later without rebuilding
      the page. The preview also needs the $starterWidgets / preview-normalisation
      @php block and the preview JS/CSS that previously lived in this file.

      <aside class="builder-panel">
          <div class="builder-panel__head">
              <h5 class="mb-1 fw-bold">Widget Elements</h5>
              <p class="small text-muted mb-0">Start a section with the right layout.</p>
          </div>
          <div class="widget-palette">
              @foreach(($starterWidgets ?? []) as $widget)
                  <a class="widget-tile" href="{{ route('admin.home-sections.create', ['service_type' => $serviceType, 'section_type' => $widget['section_type'], 'layout_variant' => $widget['layout_variant'], 'data_source' => $widget['data_source']]) }}">
                      <span class="widget-tile__icon"><i class="fas {{ $widget['icon'] }}"></i></span>
                      <span>
                          <span class="d-block fw-bold">{{ $widget['label'] }}</span>
                          <small class="text-muted">{{ $widget['hint'] }}</small>
                      </span>
                      <i class="fas fa-plus text-muted"></i>
                  </a>
              @endforeach
          </div>
      </aside>

      <aside class="phone-preview-wrap">
          <div class="phone-preview" id="mobilePreviewSections"></div>
      </aside>
    --}}

</div>
@endsection

@section('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const list = document.getElementById('sectionOrderList');
    const reorderForm = document.getElementById('reorderForm');
    const orderedTokensFields = document.getElementById('orderedTokensFields');
    if (!list) return;

    let draggedItem = null;

    list.querySelectorAll('.hs-item[draggable="true"]').forEach((item) => {
        item.addEventListener('dragstart', () => {
            draggedItem = item;
            item.classList.add('is-dragging');
        });

        item.addEventListener('dragend', () => {
            item.classList.remove('is-dragging');
            list.querySelectorAll('.hs-item').forEach((el) => el.classList.remove('is-drop-target'));
            draggedItem = null;
        });

        item.addEventListener('dragover', (event) => {
            event.preventDefault();
            if (draggedItem && draggedItem !== item) item.classList.add('is-drop-target');
        });

        item.addEventListener('dragleave', () => item.classList.remove('is-drop-target'));

        item.addEventListener('drop', (event) => {
            event.preventDefault();
            item.classList.remove('is-drop-target');
            if (!draggedItem || draggedItem === item) return;

            const items = Array.from(list.children);
            const from = items.indexOf(draggedItem);
            const to = items.indexOf(item);
            if (from < to) {
                item.after(draggedItem);
            } else {
                item.before(draggedItem);
            }
        });
    });

    reorderForm?.addEventListener('submit', function () {
        orderedTokensFields.innerHTML = '';
        Array.from(list.querySelectorAll('[data-token]')).forEach((item) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'ordered_tokens[]';
            input.value = item.dataset.token;
            orderedTokensFields.appendChild(input);
        });
    });
});
</script>
@endsection
