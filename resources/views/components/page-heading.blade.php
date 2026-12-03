@props(['title', 'subtitle' => '', 'eyebrow' => null])
<div class="page-heading">
    <div>
        @if ($eyebrow)
            <span class="eyebrow">{{ $eyebrow }}</span>
        @endif
        <h1>{{ $title }}</h1>
        @if ($subtitle)
            <p>{{ $subtitle }}</p>
        @endif
    </div>{{ $slot }}
</div>
