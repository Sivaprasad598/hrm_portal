@extends('layouts.app')

@section('content')
@include('crm::partials.styles')
<div class="content-wrapper" data-swap-links>
    <div class="crm-card">
        <div class="crm-card-head d-flex flex-wrap align-items-center" style="gap: 10px">
            <div class="mr-auto">
                <h5>{{ __('Message templates') }}</h5>
                <p>{{ __('The WhatsApp and email texts behind the one-click Contact on leads and accounts. Fields in {braces} are filled in for each person.') }}</p>
            </div>
            <a href="{{ route('crm.settings.index') }}" class="btn btn-secondary rounded f-14"><i class="fa fa-arrow-left mr-1"></i>{{ __('CRM Settings') }}</a>
            <a href="{{ route('crm.templates.create', ['channel' => 'whatsapp']) }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('WhatsApp template') }}</a>
            <a href="{{ route('crm.templates.create', ['channel' => 'email']) }}" class="btn btn-primary rounded f-14 openRightModal"><i class="fa fa-plus mr-1"></i>{{ __('Email template') }}</a>
        </div>
        <div class="table-responsive">
            <table class="crm-table">
                <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Channel') }}</th><th>{{ __('Service line') }}</th><th>{{ __('Message') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($templates as $t)
                        <tr>
                            <td class="f-w-500">{{ $t->name }}</td>
                            <td>@if ($t->channel === 'whatsapp')<i class="fab fa-whatsapp text-success mr-1"></i>{{ __('WhatsApp') }} @else<i class="fa fa-envelope mr-1"></i>Email @endif</td>
                            <td>{{ $t->service_line ? ($lines[$t->service_line] ?? $t->service_line) : __('Any') }}</td>
                            <td class="crm-muted" style="max-width: 460px">@if ($t->subject)<b>{{ $t->subject }}</b><br>@endif{{ \Illuminate\Support\Str::limit($t->body, 140) }}</td>
                            <td>{!! $t->is_active ? '<span class="crm-badge" data-v="active">On</span>' : '<span class="crm-badge is-off">Off</span>' !!}</td>
                            <td class="text-right text-nowrap">
                                <a href="{{ route('crm.templates.edit', $t->id) }}" class="btn btn-outline-secondary btn-sm openRightModal"><i class="fa fa-edit"></i></a>
                                <button type="button" class="btn btn-outline-danger btn-sm" onclick="crmDelete('{{ route('crm.templates.destroy', $t->id) }}', '{{ __('The template is removed.') }}')"><i class="fa fa-trash-alt"></i></button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center crm-muted py-4">{{ __('No templates yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
