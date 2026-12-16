{{-- "Write a message" on the Contact panel. Needs $type ('lead' | 'account'), $record, $people (name, mobile, phone, email),
     $canLog, $logUrl, $backUrl. A draft (AI, or a plain one) the person edits, then opens in WhatsApp / e-mail - nothing is sent from here. --}}
@include('crmai::styles')
@php
    use AppModules\CrmAi\Services\Messages;
    use AppModules\CrmEngage\Services\Engage;
    $caiWhy = \AppModules\CrmAi\Services\Ai::make()->why('draft');
    $caiChat = Route::has('whatsapp-chat.show') && \AppModules\WhatsappLeads\Services\Chat::ready((int) company()->id);   // sent from the CRM
    $caiRid = $type === 'lead' ? $record->id : $record->user_id;
    $caiPeople = collect($people)->map(fn ($p) => ['name' => $p['name'], 'wa' => Engage::phoneDigits($p['mobile'] ?: $p['phone']), 'email' => $p['email']])
        ->filter(fn ($p) => $p['name'] || $p['wa'] || $p['email'])->values();
@endphp
<div class="cai-box" id="cai-draft">
    <div class="cai-head">
        <i class="fa fa-magic cai-spark"></i>
        <b>{{ __('Write a message') }}</b>
        <span class="cai-mode {{ $caiWhy ? 'is-plain' : '' }}" title="{{ $caiWhy ? __($caiWhy) : '' }}">{{ $caiWhy ? __('Without AI: a ready message to edit') : __('AI') }}</span>
        <a href="javascript:;" class="cai-link ml-auto cai-open">{{ __('Open') }}</a>
    </div>
    <div class="cai-body" style="display: none">
        <div class="row">
            <div class="col-md-6 form-group mb-2">
                <label class="f-13 mb-1">{{ __('To') }}</label>
                <select class="form-control form-control-sm cai-to">
                    @foreach ($caiPeople as $i => $p)<option value="{{ $i }}">{{ $p['name'] ?: ($p['email'] ?: $p['wa']) }}</option>@endforeach
                    @if ($caiPeople->isEmpty())<option value="">--</option>@endif
                </select>
            </div>
            <div class="col-md-6 form-group mb-2">
                <label class="f-13 mb-1">{{ __('By') }}</label>
                <select class="form-control form-control-sm cai-channel">
                    <option value="whatsapp">{{ __('WhatsApp') }}</option>
                    <option value="email">{{ __('app.email') }}</option>
                </select>
            </div>
            <div class="col-md-6 form-group mb-2">
                <label class="f-13 mb-1">{{ __('About') }}</label>
                <select class="form-control form-control-sm cai-purpose">
                    @foreach (Messages::PURPOSES as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-6 form-group mb-2">
                <label class="f-13 mb-1">{{ __('Language') }}</label>
                <select class="form-control form-control-sm cai-lang" @disabled($caiWhy)>
                    @foreach (Messages::LANGUAGES as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach
                </select>
            </div>
            <div class="col-12 form-group mb-2">
                <input type="text" class="form-control form-control-sm cai-points" maxlength="1000" placeholder="{{ __('Anything to mention (optional), e.g. revised price by Friday') }}">
            </div>
        </div>
        <button type="button" class="btn btn-sm cai-btn cai-go"><i class="fa fa-magic mr-1"></i>{{ __('Write it') }}</button>
        <div class="cai-out mt-2" style="display: none">
            <input type="text" class="form-control form-control-sm mb-2 cai-subject" placeholder="{{ __('Subject') }}">
            <textarea class="form-control cai-text" rows="7"></textarea>
            <div class="crm-muted f-12 mt-1 cai-note"></div>
            <div class="cai-row">
                <a href="#" target="_blank" rel="noopener" class="btn btn-sm eg-wa cai-send-wa"><i class="fab fa-whatsapp mr-1"></i>{{ $caiChat ? __('Send on WhatsApp') : __('Open in WhatsApp') }}</a>
                <a href="#" class="btn btn-sm btn-outline-secondary cai-send-mail"><i class="fa fa-envelope mr-1"></i>{{ __('Open in e-mail') }}</a>
                <button type="button" class="btn btn-sm btn-outline-secondary cai-copy"><i class="fa fa-copy mr-1"></i>{{ __('Copy') }}</button>
            </div>
        </div>
    </div>
</div>
<script>
    $(function () {
        var $box = $('#cai-draft'), people = @json($caiPeople);
        var who = function () { return people[$box.find('.cai-to').val()] || { name: '', wa: '', email: '' }; };
        var sync = function () {
            var p = who(), email = $box.find('.cai-channel').val() === 'email';
            $box.find('.cai-subject').toggle(email);
            $box.find('.cai-send-wa').toggle(!email && !!p.wa);
            $box.find('.cai-send-mail').toggle(email && !!p.email);
        };
        $box.find('.cai-open').on('click', function () { $box.find('.cai-body').slideToggle(120); });
        $box.find('.cai-to, .cai-channel').on('change', sync);
        $box.find('.cai-go').on('click', function () {
            caiPost(@json(route('crm-ai.draft', [$type, $caiRid])), { to: who().name || '', channel: $box.find('.cai-channel').val(), purpose: $box.find('.cai-purpose').val(),
                lang: $box.find('.cai-lang').val() || 'en', points: $box.find('.cai-points').val() }, function (r) {
                $box.find('.cai-subject').val(r.subject || '');
                $box.find('.cai-text').val(r.body || '');
                $box.find('.cai-note').text(r.note || '');
                $box.find('.cai-out').show();
                sync();
            }, $(this));
        });
        // links are built when clicked, so the edited text goes
        $box.find('.cai-send-wa').on('click', function (e) {
            @if ($caiChat)
                e.preventDefault();
                try { sessionStorage.setItem('waChatText', $box.find('.cai-text').val()); } catch (x) {}
                return crmReloadPanel(@json(route('whatsapp-chat.show', [$type, $caiRid])) + '?to=' + who().wa);
            @endif
            this.href = 'https://wa.me/' + who().wa + '?text=' + encodeURIComponent($box.find('.cai-text').val()); caiLogged('whatsapp');
        });
        $box.find('.cai-send-mail').on('click', function () { this.href = 'mailto:' + who().email + '?subject=' + encodeURIComponent($box.find('.cai-subject').val()) + '&body=' + encodeURIComponent($box.find('.cai-text').val()); caiLogged('email'); });
        $box.find('.cai-copy').on('click', function () {
            var t = $box.find('.cai-text').val();
            (navigator.clipboard ? navigator.clipboard.writeText(t) : $.Deferred().reject()).then(function () { Swal.fire({ icon: 'success', text: @json(__('Copied.')), timer: 1200, showConfirmButton: false }); },
                function () { $box.find('.cai-text').trigger('select'); document.execCommand('copy'); });
        });
        function caiLogged(channel) {
            @if ($canLog)
                var url = @json($logUrl) + '?channel=' + channel + '&summary=' + encodeURIComponent(($box.find('.cai-subject').val() || $box.find('.cai-purpose option:selected').text()) + ' - ' + (who().name || ''))
                    + '&back=' + encodeURIComponent(@json($backUrl));
                setTimeout(function () { crmReloadPanel(url); }, 600);
            @endif
        }
        sync();
    });
</script>
