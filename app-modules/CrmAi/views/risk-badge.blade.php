{{-- Deal risk on the opportunity panel header. Needs $o (an open opportunity). --}}
@php $caiRisk = \AppModules\CrmAi\Services\DealRisk::of($o); @endphp
@include('crmai::styles')
<a href="{{ route('crm-ai.desk', ['tab' => 'risk']) }}" class="cai-risk-badge is-{{ $caiRisk['level'] }}" title="{{ implode(' ', $caiRisk['reasons']) ?: __('Nothing worrying found.') }}">
    <i class="fa fa-heartbeat"></i>{{ __('Risk') }} {{ $caiRisk['score'] }} · {{ __(ucfirst($caiRisk['level'])) }}
</a>
