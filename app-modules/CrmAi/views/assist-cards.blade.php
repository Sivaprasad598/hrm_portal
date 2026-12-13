{{-- Changes Arowana Assist prepared in this answer: nothing happens until Confirm. $actions = crm_ai_actions rows. --}}
<div class="cai-assist-cards">
    @foreach ($actions as $a)
        <div class="cai-card" data-cai-action="{{ $a->id }}" style="border: 1px solid #e9d7fe; background: #fcfaff; border-radius: 10px; padding: 10px 12px; margin-top: 8px; font-size: 13px">
            <div><i class="fa fa-magic mr-1" style="color: #7f56d9"></i><b>{{ __('Ready to do - waiting for you') }}</b></div>
            <div class="mt-1">{{ $a->summary }}</div>
            <div class="mt-2 d-flex flex-wrap" style="gap: 6px">
                <button type="button" class="btn btn-sm btn-primary" data-cai-act="{{ route('crm-ai.actions.confirm', $a->id) }}"><i class="fa fa-check mr-1"></i>{{ __('Confirm') }}</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-cai-act="{{ route('crm-ai.actions.cancel', $a->id) }}">{{ __('Cancel') }}</button>
            </div>
        </div>
    @endforeach
</div>
<script>
    if (!window.caiActBound) {
        window.caiActBound = true;
        $(document).on('click', '[data-cai-act]', function () {
            var $b = $(this), $card = $b.closest('[data-cai-action]');
            $card.find('button').prop('disabled', true);
            $.ajax({ url: $b.data('cai-act'), type: 'POST', dataType: 'json', data: { _token: '{{ csrf_token() }}' }, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .done(function (r) { $card.find('.mt-2').replaceWith($('<div class="mt-2 f-13"></div>').html((r.status === 'success' ? '<i class="fa fa-check-circle text-success mr-1"></i>' : '<i class="fa fa-info-circle text-warning mr-1"></i>') + $('<div>').text(r.message || '').html())); })
                .fail(function (x) { $card.find('button').prop('disabled', false); $card.append($('<div class="text-danger f-12 mt-1"></div>').text((x.responseJSON && x.responseJSON.message) || @json(__('Something went wrong. Try again.')))); });
        });
    }
</script>
