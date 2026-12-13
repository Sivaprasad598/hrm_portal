{{-- My Day: today's AI suggestions waiting, with a link to the AI desk. --}}
@php $caiN = \Illuminate\Support\Facades\Schema::hasTable('crm_ai_suggestions') ? \Illuminate\Support\Facades\DB::table('crm_ai_suggestions')->where('company_id', company()->id)->where('user_id', user()->id)->where('status', 'open')->count() : 0; @endphp
@if ($caiN)
    @include('crmai::styles')
    <a href="{{ route('crm-ai.desk') }}" class="cai-box d-flex align-items-center mb-3 text-dark" style="gap: 10px; text-decoration: none">
        <i class="fa fa-magic cai-spark"></i>
        <span><b>{{ __(':n suggested next steps are waiting for you on the AI desk.', ['n' => $caiN]) }}</b> <span class="crm-muted">{{ __('Accept, change or remove each one.') }}</span></span>
        <span class="cai-link ml-auto">{{ __('Open') }} <i class="fa fa-arrow-right"></i></span>
    </a>
@endif
