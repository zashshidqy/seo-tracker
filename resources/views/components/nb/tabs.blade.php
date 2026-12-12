@props([
    'items' => [],
    'label' => 'Navigasi tab',
])

<nav {{ $attributes->class(['nb-tabs-wrap']) }} aria-label="{{ $label }}">
    <div class="nb-tabs" role="tablist">
        @foreach ($items as $item)
            @php
                $isActive = (bool) ($item['active'] ?? false);
            @endphp
            <a
                href="{{ $item['href'] }}"
                role="tab"
                aria-selected="{{ $isActive ? 'true' : 'false' }}"
                class="nb-tab {{ $isActive ? 'is-active' : '' }}"
            >
                @if (! empty($item['icon']))
                    <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i>
                @endif
                <span>{{ $item['label'] }}</span>
                @if (isset($item['count']) && $item['count'] !== null)
                    <span class="nb-tab-count">{{ $item['count'] }}</span>
                @endif
            </a>
        @endforeach
    </div>
</nav>
