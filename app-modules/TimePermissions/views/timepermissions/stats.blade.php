{{-- How many permissions: $stats = [[label, value, small text], ...] --}}
<div class="tp-stats">
    @foreach ($stats as [$label, $value, $small])
        <div class="tp-stat"><span>{{ $label }}</span><b>{{ $value }}</b><small>{{ $small }}</small></div>
    @endforeach
</div>
<style>
    .tp-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .tp-stat { padding: 12px 16px; border: 1px solid #e4e7ec; border-radius: 10px; background: #fff; }
    .tp-stat span, .tp-stat small { display: block; font-size: 13px; color: #667085; }
    .tp-stat b { display: block; margin: 2px 0; font-size: 22px; font-weight: 600; line-height: 1.25; color: #1d2939; }
</style>
