@props([
  'label',
  'value',
  'meta' => null,
  'accent' => false,
  'href' => null,
])

@php $tag = $href ? 'a' : 'div'; @endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif class="kpi-card {{ $accent ? 'is-accent' : '' }}">
  <div class="kpi-label">{{ $label }}</div>
  <div class="kpi-value">{{ $value }}</div>
  @if($meta)
    <div class="kpi-meta">{{ $meta }}</div>
  @endif
</{{ $tag }}>
