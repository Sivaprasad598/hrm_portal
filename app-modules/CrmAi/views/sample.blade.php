{{-- A made-up document to try an AI reader with (public/samples/ai, 2026-12-17). Needs $sample: lead | tender | opportunity | po | empanelment | corrigendum | bill. --}}
@php
    $sampleFile = ['lead' => 'lead-enquiry-email.txt', 'tender' => 'tender-notice.pdf', 'opportunity' => 'rfq-scope.pdf', 'po' => 'purchase-order.pdf',
        'empanelment' => 'vendor-registration-notice.pdf', 'corrigendum' => 'corrigendum.pdf', 'bill' => 'supplier-bill.pdf'][$sample] ?? null;
@endphp
@if ($sampleFile && is_file(public_path('samples/ai/' . $sampleFile)))
    <a href="{{ asset('samples/ai/' . $sampleFile) }}" download class="cai-link f-12 text-nowrap" title="{{ __('A made-up document of this kind, to see what the AI reads') }}"><i class="fa fa-download mr-1"></i>{{ __('Sample file') }}</a>
@endif
