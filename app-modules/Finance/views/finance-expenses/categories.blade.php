{{-- Expense categories (side panel, ExpenseController::categories). Direct ones count against the project an expense
     is entered for; shared ones are overheads the project profit spreads over the projects. Admin / Manager Admin / CFO change them. --}}
@include('recruitment.partials.styles')
@include('finance-expenses.styles')
@php use AppModules\Finance\Services\Expenses; @endphp
<div class="add-client bg-white rounded rc-form">
    <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ __('Expense categories') }}</h4>
    <div class="p-20">
        @if ($canPay)
            <div class="fx-box mt-0 mb-3" id="fx-cat-box">
                <h6 id="fx-cat-title">{{ __('Add a category') }}</h6>
                <input type="hidden" id="fx-cat-id" value="">
                <div class="row">
                    <div class="col-md-6"><div class="form-group"><label data-label>{{ __('Name') }}<sup>*</sup></label>
                        <input type="text" id="fx-cat-name" class="form-control f-14" maxlength="191" placeholder="{{ __('e.g. Travel') }}"></div></div>
                    <div class="col-md-6"><div class="form-group"><label data-label>{{ __('Counts as') }}</label>
                        <select id="fx-cat-type" class="form-control f-14">@foreach (Expenses::COST_TYPES as $k => $l)<option value="{{ $k }}">{{ __t($l) }}</option>@endforeach</select></div></div>
                </div>
                <div class="fx-actions">
                    <button type="button" class="btn btn-primary" id="fx-cat-save"><i class="fa fa-check mr-1"></i>{{ __('Save') }}</button>
                    <button type="button" class="btn btn-secondary d-none" id="fx-cat-new">{{ __('New instead') }}</button>
                </div>
            </div>
        @endif

        <div class="table-responsive">
            <table class="table iv-table mb-0">
                <thead><tr><th>{{ __('Category') }}</th><th>{{ __('Counts as') }}</th><th class="text-right">{{ __('Used') }}</th>@if ($canPay)<th></th>@endif</tr></thead>
                <tbody>
                    @forelse ($catRows as $c)
                        <tr>
                            <td><b>{{ __t($c->category_name) }}</b></td>
                            <td><span class="iv-pill {{ $c->cost_type === 'shared' ? 'iv-pill--amber' : 'iv-pill--blue' }}">{{ $c->cost_type === 'shared' ? __('Overhead') : __('Direct') }}</span></td>
                            <td class="text-right">{{ $c->used }}</td>
                            @if ($canPay)
                                <td class="text-right text-nowrap">
                                    <a href="javascript:;" class="iv-icon" title="{{ __('Edit') }}" data-fx-cat='@json(['id' => $c->id, 'name' => $c->category_name, 'type' => $c->cost_type ?: 'direct'])'><i class="fa fa-pen"></i></a>
                                    @unless ($c->used)<a href="javascript:;" class="iv-icon" title="{{ __('Delete') }}" data-fx-cat-del="{{ route('finance.expenses.categories.delete', $c->id) }}"><i class="fa fa-trash"></i></a>@endunless
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-4"><x-cards.no-record icon="tags" message="{{ __('No categories yet.') }}" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @unless ($canPay)<p class="fx-muted mt-3 mb-0">{{ __('Admin, Manager Admin or the CFO add and change categories.') }}</p>@endunless
    </div>
</div>

@include('recruitment.partials.submit-js')
<script>
    $(function () {
        function fresh() { $('#fx-cat-id').val(''); $('#fx-cat-name').val(''); $('#fx-cat-type').val('direct'); $('#fx-cat-title').text('Add a category'); $('#fx-cat-new').addClass('d-none'); }
        $('[data-fx-cat]').on('click', function () {
            var c = $(this).data('fx-cat');
            $('#fx-cat-id').val(c.id); $('#fx-cat-name').val(c.name).focus(); $('#fx-cat-type').val(c.type);
            $('#fx-cat-title').text('Edit “' + c.name + '”'); $('#fx-cat-new').removeClass('d-none');
        });
        $('#fx-cat-new').on('click', fresh);
        $('#fx-cat-save').on('click', function () {
            $.easyAjax({ url: @json(route('finance.expenses.categories.save')), type: 'POST', blockUI: true, disableButton: true, buttonSelector: '#fx-cat-save',
                data: { _token: '{{ csrf_token() }}', id: $('#fx-cat-id').val(), name: $('#fx-cat-name').val(), cost_type: $('#fx-cat-type').val() },
                success: function (r) { if (r.status === 'success') { reopen(); } } });
        });
        $('[data-fx-cat-del]').on('click', function () {
            var url = $(this).data('fx-cat-del');
            Swal.fire({ title: {!! json_encode(__('Delete this category?')) !!}, icon: 'warning', showCancelButton: true, confirmButtonText: {!! json_encode(__('Delete')) !!}, cancelButtonText: {!! json_encode(__('Cancel')) !!},
                customClass: { confirmButton: 'btn btn-primary mr-3', cancelButton: 'btn btn-secondary' }, buttonsStyling: false })
                .then(function (res) { if (res.isConfirmed) {
                    $.easyAjax({ url: url, type: 'POST', blockUI: true, data: { _token: '{{ csrf_token() }}', _method: 'DELETE' },
                        success: function (r) { if (r.status === 'success') { reopen(); } } });
                } });
        });
        // the list is in this panel: show it again in place (the page under it is unchanged)
        function reopen() {
            if ($(RIGHT_MODAL).hasClass('in')) {
                $.easyAjax({ url: @json(route('finance.expenses.categories')), type: 'GET', blockUI: true,
                    success: function (r) { if (r.status === 'success') { $(RIGHT_MODAL_CONTENT).html(r.html); } } });
            } else { PageSwap.reload(); }
        }
    });
</script>
