{{-- "Call first" priority on the lead panel header. Needs $l (an open lead). Added 2026-12-14. --}}
@php $caiPri = \AppModules\CrmAi\Services\LeadPriority::of($l); @endphp
@include('crmai::styles')
<a href="{{ route('crm-ai.desk', ['tab' => 'leads']) }}" class="cai-risk-badge is-{{ ['today' => 'high', 'week' => 'medium', 'later' => 'low'][$caiPri['level']] }}" title="{{ implode(' ', $caiPri['reasons']) ?: '--' }}">
    <i class="fa fa-phone"></i>{{ __(\AppModules\CrmAi\Services\LeadPriority::LEVELS[$caiPri['level']]) }} · {{ $caiPri['score'] }}
</a>
