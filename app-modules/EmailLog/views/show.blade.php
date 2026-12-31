{{-- Admin -> Email Log -> one email (side panel): who, when, status, files, and the email as it was sent. --}}
@php
    use AppModules\EmailLog\Http\Controllers\EmailLogController as EL;
    use Carbon\Carbon;
    $tz = company()->timezone ?: 'Asia/Kolkata';
    $at = Carbon::parse($email->created_at, 'UTC')->timezone($tz);
    [$label, $colour] = EL::STATUSES[$email->status] ?? [$email->status, '#667085'];
    $files = json_decode((string) $email->attachments, true) ?: [];
    // the logo inside the email was attached to it (cid:); here the company logo stands in
    $body = $email->body ? preg_replace('/src=(["\'])cid:[^"\']*\1/i', 'src="' . e(config('app.logo')) . '"', $email->body) : null;
@endphp
<style>
    .el-show dl { display: grid; grid-template-columns: 130px 1fr; gap: 8px 14px; margin: 0 0 16px; font-size: 13.5px; }
    .el-show dt { color: #667085; font-weight: 500; }
    .el-show dd { margin: 0; color: #101828; word-break: break-word; }
    .el-show .el-tag { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; color: var(--c); }
    .el-show .el-tag::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--c); }
    .el-show iframe { width: 100%; height: 560px; border: 1px solid #e4e7ec; border-radius: 10px; background: #fff; }
    .el-show .el-hidden { padding: 14px; border-radius: 10px; background: #f4f5f7; font-size: 13.5px; color: #475467; }
</style>
<div class="add-client bg-white rounded rc-form el-show">
    <h4 class="mb-0 p-20 f-21 font-weight-normal border-bottom-grey">{{ $email->subject ?: __('(no subject)') }}</h4>
    <div class="p-20">
        <dl>
            <dt>{{ __('Status') }}</dt>
            <dd><span class="el-tag" style="--c: {{ $colour }}">{{ __($label) }}</span>
                @if ($email->status !== 'sent' && $email->error)<div class="text-danger f-13 mt-1">{{ __($email->error) }}</div>@endif</dd>
            <dt>{{ __('Date') }}</dt><dd>{{ $at->translatedFormat(company()->date_format) }} {{ $at->format('h:i:s A') }}</dd>
            <dt>{{ __('From') }}</dt><dd>{{ $email->from_email ?: '--' }}</dd>
            <dt>{{ __('To') }}</dt><dd>{{ $email->to_emails ?: '--' }}</dd>
            @if ($email->cc_emails)<dt>{{ __('Cc') }}</dt><dd>{{ $email->cc_emails }}</dd>@endif
            <dt>{{ __('Type') }}</dt><dd>{{ __t(EL::typeLabel($email->type, (bool) $email->manual, $email->channel ?? 'email')) }}</dd>
            <dt>{{ __('Sent by') }}</dt><dd>{{ $email->by_name ?: __('System') }}</dd>
            @if ($files)<dt>{{ __('Attachments') }}</dt><dd>@foreach ($files as $f)<div><i class="fa fa-paperclip"></i> {{ $f['name'] }} <span class="crm-muted">({{ number_format(($f['size'] ?? 0) / 1024, 0) }} KB)</span></div>@endforeach</dd>@endif
            @if ($email->message_id)<dt>{{ __('Message ID') }}</dt><dd class="crm-muted f-12">{{ $email->message_id }}</dd>@endif
        </dl>
        @if ($email->body_hidden)
            <div class="el-hidden"><i class="fa fa-lock mr-1"></i>{{ __('The text of this email is not kept because it holds a password, a code or a private link.') }}</div>
        @elseif ($body)
            {{-- shown in a closed frame: the email's own styles and links cannot reach the portal page --}}
            <iframe sandbox="allow-popups allow-popups-to-escape-sandbox" srcdoc="{{ $body }}" title="{{ __('Email text') }}"></iframe>
        @else
            <div class="el-hidden">{{ __('This email has no text.') }}</div>
        @endif
    </div>
</div>
@include('recruitment.partials.submit-js')
