{{-- Bid / no-bid help on the tender scorecard tab. Needs $t (the tender). Suggests a rating and a reason per criterion;
     the bid owner checks, changes and saves the scorecard as before. --}}
@include('crmai::styles')
@php $caiWhy = \AppModules\CrmAi\Services\Ai::make()->why('bid'); @endphp
<div class="cai-box" id="cai-bid">
    <div class="cai-head">
        <i class="fa fa-magic cai-spark"></i>
        <b>{{ __('Suggest the ratings') }}</b>
        <span class="cai-mode {{ $caiWhy ? 'is-plain' : '' }}" title="{{ $caiWhy ? __($caiWhy) : '' }}">{{ $caiWhy ? __('Without AI: from our past tenders and work') : __('AI') }}</span>
        <a href="javascript:;" class="cai-link ml-auto cai-open">{{ __('Add the tender text') }}</a>
        <button type="button" class="btn btn-sm cai-btn cai-go"><i class="fa fa-magic mr-1"></i>{{ __('Suggest') }}</button>
    </div>
    <div class="cai-body" style="display: none">
        <textarea class="form-control cai-text" rows="4" placeholder="{{ __('Paste the eligibility / pre-qualification and scope from the tender (optional)') }}"></textarea>
        <div class="cai-row">
            <input type="file" class="cai-file" accept=".pdf,.txt" @disabled($caiWhy)>
            @include('crmai::sample', ['sample' => 'tender'])
            <span class="crm-muted f-12">{{ __('or the tender PDF (needs AI)') }}</span>
        </div>
    </div>
    <div class="cai-done" style="display: none"></div>
</div>
<script>
    $(function () {
        var $box = $('#cai-bid'), esc = function (s) { return $('<div>').text(s == null ? '' : String(s)).html(); };
        $box.find('.cai-open').on('click', function () { $box.find('.cai-body').slideToggle(120); });
        $box.find('.cai-go').on('click', function () {
            var fd = new FormData(), file = $box.find('.cai-file')[0].files[0];
            fd.append('text', $box.find('.cai-text').val().replace(/</g, '‹').replace(/>/g, '›'));
            if (file) { fd.append('file', file); }
            caiPost(@json(route('crm-ai.bid', $t->id)), fd, function (r) {
                var $f = $('#tn-score'), set = 0;
                $f.find('.cai-why').remove();
                $.each(r.ratings, function (k, v) {
                    var $radios = $f.find('[name="rating[' + k + ']"]');
                    if (!$radios.filter(':checked').length) { $radios.filter('[value="' + v + '"]').prop('checked', true).closest('label').addClass('cai-hit'); set++; }
                    $radios.first().closest('td').append('<span class="cai-why">' + esc(@json(__('Suggested'))) + ' ' + v + ': ' + esc(r.reasons[k] || '') + '</span>');
                });
                if (r.summary && !$.trim($('#sc-notes').val())) { $('#sc-notes').val(r.summary).addClass('cai-hit'); }
                $box.find('.cai-done').html('<i class="fa fa-check text-success mr-1"></i>' + esc(r.summary || '') + ' <span class="crm-muted">(' + esc(@json(__('Ratings you already chose are kept.'))) + ' ' + set + ' ' + esc(@json(__('filled.'))) + ')</span>'
                    + (r.note ? '<div class="crm-muted f-12 mt-1">' + esc(r.note) + '</div>' : '')).show();
            }, $(this));
        });
    });
</script>
