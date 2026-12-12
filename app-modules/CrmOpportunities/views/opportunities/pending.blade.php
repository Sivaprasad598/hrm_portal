{{-- Converted leads / awarded tenders whose opportunity is still to be made (from before Opportunities was switched on). --}}
@if (!empty($pending))
    <div class="op-banner is-info">
        <i class="fa fa-info-circle"></i>
        <span><b>{{ count($pending) }}</b> {{ __('converted lead(s) / awarded tender(s) are waiting for their opportunity:') }}</span>
        @foreach ($pending as $p)
            <a href="#" class="crm-chip" onclick="event.preventDefault(); opMake('{{ $p->kind }}', {{ $p->id }})"><i class="fa fa-plus"></i>{{ $p->label }}</a>
        @endforeach
    </div>
    <script>
        window.opMake = function (kind, id) {
            var data = { _token: '{{ csrf_token() }}' }; data[kind] = id;
            $.easyAjax({ url: '{{ route('crm.opportunities.make') }}', type: 'POST', blockUI: true, data: data,
                success: function (r) { if (r.status === 'success') { PageSwap.reload(); } } });
        };
    </script>
@endif
