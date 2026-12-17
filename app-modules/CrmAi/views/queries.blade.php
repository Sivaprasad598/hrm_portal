{{-- Suggested pre-bid queries on a tender's Corrigenda & queries tab. Needs $t (the tender). "Use" puts a query in the
     "Query to the authority" box below; nothing is saved until the person presses "Add query". Added 2026-12-14. --}}
@include('crmai::styles')
@php $caiWhy = \AppModules\CrmAi\Services\Ai::make()->why('bid'); @endphp
<div class="cai-box cai-queries" id="cai-queries">
    <div class="cai-head">
        <i class="fa fa-magic cai-spark"></i>
        <b>{{ __('Suggest pre-bid queries') }}</b>
        <span class="cai-mode {{ $caiWhy ? 'is-plain' : '' }}" title="{{ $caiWhy ? __($caiWhy) : '' }}">{{ $caiWhy ? __('Without AI: the standard queries') : __('AI') }}</span>
        <a href="javascript:;" class="cai-link ml-auto cai-open">{{ __('Open') }}</a>
    </div>
    <div class="cai-body" style="display: none">
        <textarea class="form-control cai-text" rows="3" placeholder="{{ __('Paste the scope, eligibility and terms from the tender (AI reads them for unclear points)...') }}"></textarea>
        <div class="cai-row">
            <input type="file" class="cai-file" accept=".pdf,.txt">
            @include('crmai::sample', ['sample' => 'tender'])
            <span class="crm-muted f-12">{{ __('or the tender PDF (needs AI)') }}</span>
            <button type="button" class="btn btn-sm cai-btn ml-auto cai-go"><i class="fa fa-magic mr-1"></i>{{ __('Suggest') }}</button>
        </div>
        <div class="cai-done" style="display: none"></div>
    </div>
</div>
<script>
    $(function () {
        var $box = $('#cai-queries'), esc = function (v) { return $('<div>').text(v == null ? '' : String(v)).html(); };
        $box.find('.cai-open').on('click', function () { $box.find('.cai-body').slideToggle(120); });
        $box.find('.cai-go').on('click', function () {
            var fd = new FormData(), file = $box.find('.cai-file')[0].files[0];
            fd.append('text', $box.find('.cai-text').val().replace(/</g, '‹').replace(/>/g, '›'));
            if (file) { fd.append('file', file); }
            caiPost(@json(route('crm-ai.queries', $t->id)), fd, function (r) {
                var html = r.queries.length ? r.queries.map(function (q, i) {
                    return '<div class="cai-q d-flex align-items-start py-1" style="gap: 8px; border-top: 1px solid #f2f4f7"><div class="f-13 flex-grow-1">' + esc(q.question)
                        + (q.why ? '<div class="crm-muted f-12">' + esc(q.why) + '</div>' : '') + '</div>'
                        + '<button type="button" class="btn btn-outline-secondary btn-sm cai-use" data-i="' + i + '">' + @json(__('Use')) + '</button></div>';
                }).join('') : '<i class="fa fa-info-circle mr-1"></i>' + esc(@json(__('No more queries to suggest.')));
                $box.find('.cai-done').html(html + (r.note ? '<div class="crm-muted f-12 mt-1">' + esc(r.note) + '</div>' : '')).data('q', r.queries).show();
            }, $(this));
        });
        $box.on('click', '.cai-use', function () {
            var q = $box.find('.cai-done').data('q')[$(this).data('i')], $f = $('#tn-query [name="question"]');
            $f.val(q.question).addClass('cai-hit').trigger('focus');
            $(this).prop('disabled', true).text(@json(__('In the box below')));
        });
    });
</script>
