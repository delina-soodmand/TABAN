@props([
  'title' => 'آمادگی قبل از اسکن',
  'subtitle' => 'این نکات را قبل از مراجعه بخوانید تا نیازی به تماس با پذیرش نباشد.',
  'items' => [],
  'note' => null,
  'requiresReferral' => false,
  'requiresForm' => false,
  'compact' => false,
])

@php
  $prepList = is_string($items)
    ? array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $items))))
    : (is_array($items) ? $items : []);
@endphp

<div {{ $attributes->merge(['class' => 'prep-card']) }}>
  <div class="prep-card-head">
    <span class="prep-icon" aria-hidden="true">📋</span>
    <div>
      <h3 class="prep-title">{{ $title }}</h3>
      @if($subtitle && !$compact)
        <div class="prep-subtitle">{{ $subtitle }}</div>
      @endif
    </div>
  </div>

  @if(count($prepList))
    <ul class="prep-list">
      @foreach($prepList as $item)
        <li>
          <span class="prep-check" aria-hidden="true">✓</span>
          <span>{{ $item }}</span>
        </li>
      @endforeach
    </ul>
  @elseif(!empty($slot ?? null))
    {{ $slot }}
  @endif

  @if($requiresReferral || $requiresForm)
    <div class="prep-flags">
      @if($requiresReferral)
        <span class="prep-flag">📄 همراه داشتن نسخه / برگه ارجاع پزشک</span>
      @endif
      @if($requiresForm)
        <span class="prep-flag">📝 تکمیل فرم ایمنی قبل از اسکن</span>
      @endif
    </div>
  @endif

  @if($note)
    <div class="prep-note">{{ $note }}</div>
  @endif
</div>
