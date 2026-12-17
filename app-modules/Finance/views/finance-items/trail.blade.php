{{-- On an invoice's page: who changed its status, amounts and tax, and when. --}}
@php $trail = \AppModules\Finance\Services\InvoiceTrail::of((int) $invoice->id); @endphp
@if ($trail->count())
    <details class="iv-trail">
        <summary><i class="fa fa-history mr-1"></i>{{ __('Change history') }} <span>({{ $trail->count() }})</span></summary>
        <div class="table-responsive"><table>
            <thead><tr><th>{{ __('When') }}</th><th>{{ __('Who') }}</th><th>{{ __('What') }}</th><th>{{ __('From') }}</th><th>{{ __('To') }}</th></tr></thead>
            <tbody>
                @foreach ($trail as $t)
                    <tr><td class="text-nowrap">{{ \Carbon\Carbon::parse($t->when)->timezone(company()->timezone)->translatedFormat(company()->date_format . ' H:i') }}</td>
                        <td>{{ $t->who ?: __('Automatic') }}</td>
                        @if ($t->event)<td colspan="3"><b>{{ __t($t->event) }}</b>{{ $t->note ? ': ' . $t->note : '' }}</td>
                        @else<td>{{ __t($t->what) }}</td><td>{{ $t->from }}</td><td>{{ $t->to }}</td>@endif</tr>
                @endforeach
            </tbody>
        </table></div>
    </details>
    <style>
        .iv-trail { max-width: 900px; margin: 16px auto 0; background: #fff; border-radius: 10px; box-shadow: 0 1px 4px rgba(16, 24, 40, .1); padding: 12px 16px; font-size: 13.5px; color: #344054; }
        .iv-trail summary { cursor: pointer; font-weight: 600; } .iv-trail summary span { color: #667085; font-weight: 400; }
        .iv-trail table { width: 100%; min-width: 560px; margin-top: 8px; font-size: 13px; }
        .iv-trail th { font-size: 11.5px; font-weight: 600; color: #667085; padding: 5px 6px; border-bottom: 1px solid #eaecf0; white-space: nowrap; }
        .iv-trail td { padding: 6px; border-bottom: 1px solid #f2f4f7; overflow-wrap: break-word; }
    </style>
@endif
