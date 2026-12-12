@include('crm::partials.styles')
@include('crmai::styles')
{{-- "Brief me": where a lead / opportunity / account stands, its risks, next steps and talking points.
     $type, $f (facts from Brief::facts), $b (Brief::write), $self (this panel's url). --}}
<div class="crm-panel cai-brief" id="cai-brief">
    <div class="crm-panel-head">
        <h4><i class="fa fa-magic cai-spark mr-1"></i>{{ __('Brief') }}: {{ $f['title'] }}</h4>
        <span class="cai-mode {{ $b['mode'] === 'ai' ? '' : 'is-plain' }}">{{ $b['mode'] === 'ai' ? __('AI') : __('Without AI') }}</span>
        <span class="ml-auto d-inline-flex" style="gap: 6px">
            @if ($b['mode'] === 'ai')
                <a href="{{ $self }}?fresh=1" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-sync-alt mr-1"></i>{{ __('Refresh') }}</a>
            @endif
            @if ($f['back'] && $type !== 'account')
                <a href="{{ $f['back'] }}" class="btn btn-outline-secondary btn-sm" onclick="event.preventDefault(); crmReloadPanel(this.href)"><i class="fa fa-arrow-left mr-1"></i>{{ __('Back') }}</a>
            @endif
        </span>
    </div>

    <div class="cai-headline">{{ $b['headline'] }}</div>
    @if (!empty($b['note']))<div class="crm-muted f-12 mt-1"><i class="fa fa-info-circle mr-1"></i>{{ __($b['note']) }}</div>@endif

    @if ($b['stands'])
        <h5>{{ __('Where it stands') }}</h5>
        <ul>@foreach ($b['stands'] as $s)<li>{{ $s }}</li>@endforeach</ul>
    @endif
    @if ($b['risks'])
        <h5><i class="fa fa-exclamation-triangle mr-1"></i>{{ __('Watch out') }}</h5>
        <ul class="cai-risk">@foreach ($b['risks'] as $s)<li>{{ $s }}</li>@endforeach</ul>
    @endif
    @if ($b['next'])
        <h5><i class="fa fa-flag mr-1"></i>{{ __('Next steps') }}</h5>
        <ul class="cai-next">@foreach ($b['next'] as $s)<li>{{ $s }}</li>@endforeach</ul>
    @endif
    @if ($b['talk'])
        <h5><i class="fa fa-comments mr-1"></i>{{ __('Talking points') }}</h5>
        <ul>@foreach ($b['talk'] as $s)<li>{{ $s }}</li>@endforeach</ul>
    @endif
    @if (!$b['risks'] && !$b['next'] && !$b['stands'])
        <p class="crm-muted mt-3">{{ __('Nothing needs attention.') }}</p>
    @endif

    {{-- the facts it was written from: open by default without AI (they are the brief then) --}}
    <h5><a href="javascript:;" class="text-dark" onclick="$('#cai-facts').slideToggle(120)"><i class="fa fa-list mr-1"></i>{{ $b['mode'] === 'ai' ? __('The facts used') : __('Facts') }} <i class="fa fa-angle-down"></i></a></h5>
    <div id="cai-facts" @if ($b['mode'] === 'ai') style="display: none" @endif>
        <dl class="cai-facts">
            @foreach ($f['facts'] as $k => $v)<dt>{{ __($k) }}</dt><dd>{{ $v }}</dd>@endforeach
        </dl>
        @foreach ($f['lists'] as $k => $rows)
            <h5>{{ __($k) }}</h5>
            <ul>@foreach ($rows as $row)<li>{{ $row }}</li>@endforeach</ul>
        @endforeach
    </div>
</div>
<script>
    $(function () { @if (request()->ajax()) $(RIGHT_MODAL_TITLE).text(@json(__('Brief me'))); @endif });
</script>
