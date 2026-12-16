{{-- Arowana Assist chat: the page (arowanaassist::page) and the Executive Dashboard drawer (arowanaassist::launcher).
     $aaMode = 'page' | 'drawer'; $aaChats = recent conversations; $aaNotReady = why it cannot answer, or null. --}}
@php
    $aaSuggestions = [
        __('How is the company doing this quarter?'),
        __('Sales against target this quarter, by person'),
        __('Which tenders are due in the next 2 weeks?'),
        __('Opportunities expected to close this month'),
        __('Who is on leave or not in today?'),
        __('Payroll cost for the last 6 months'),
        __('Overdue invoices and who owes the most'),
        __('Projects past deadline'),
    ];
@endphp
<div class="aa aa-{{ $aaMode }}" data-aa data-ask="{{ route('arowana-assist.ask') }}" data-chat-url="{{ route('arowana-assist.chat', 0) }}">
    <div class="aa-head">
        <span class="aa-logo"><i class="bi bi-stars"></i></span>
        <div class="aa-title">
            <b>{{ __('Arowana Assist') }}</b>
            <small data-aa-sub>{{ __('Ask about sales, people and money') }}</small>
        </div>
        <div class="aa-head-actions">
            @if (count($aaChats))
                <div class="dropdown">
                    <button type="button" class="aa-icon-btn" data-toggle="dropdown" title="{{ __('Earlier chats') }}"><i class="bi bi-clock-history"></i></button>
                    <div class="dropdown-menu dropdown-menu-right aa-history">
                        @foreach ($aaChats as $c)
                            <a href="#" class="dropdown-item text-truncate" data-aa-open="{{ $c->id }}">{{ $c->title }}
                                <small class="d-block text-lightest">{{ \Carbon\Carbon::parse($c->updated_at)->timezone(company()->timezone)->translatedFormat('d M, h:i a') }}</small></a>
                        @endforeach
                    </div>
                </div>
            @endif
            <button type="button" class="aa-icon-btn" data-aa-new title="{{ __('New chat') }}"><i class="bi bi-plus-lg"></i></button>
            @if ($aaMode === 'drawer')
                <button type="button" class="aa-icon-btn" data-aa-close title="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
            @endif
        </div>
    </div>

    <div class="aa-body" data-aa-body>
        @if ($aaNotReady)
            <div class="aa-warn"><i class="fa fa-exclamation-triangle mr-1"></i>{{ $aaNotReady }}</div>
        @endif
        <div class="aa-welcome" data-aa-welcome>
            <div class="aa-welcome-icon"><i class="bi bi-stars"></i></div>
            <h4>{{ __('Hello, :name', ['name' => \Illuminate\Support\Str::of(user()->name)->before(' ') ?: user()->name]) }}</h4>
            <p>{{ __('Ask me anything about sales, tenders, opportunities, people, attendance, payroll, projects or invoices. I read the live figures and never change anything.') }}</p>
            <div class="aa-chips">
                @foreach ($aaSuggestions as $s)
                    <button type="button" class="aa-chip" data-aa-suggest>{{ $s }}</button>
                @endforeach
            </div>
        </div>
    </div>

    <form class="aa-input" data-aa-form autocomplete="off">
        <textarea rows="1" maxlength="2000" data-aa-q placeholder="{{ __('Ask a question…') }}" @disabled($aaNotReady)></textarea>
        <button type="submit" class="aa-send" title="{{ __('Send') }}" @disabled($aaNotReady)><i class="bi bi-send-fill"></i></button>
    </form>
    <div class="aa-foot">{{ \AppModules\ArowanaAssist\Services\Assistant::usesOpenAi() ? __('Answers come from OpenAI reading the portal\'s figures. Check important numbers on the page itself.') : __('Answers come from Claude (Anthropic) reading the portal\'s figures. Check important numbers on the page itself.') }}</div>
</div>

<style>
    .aa { display: flex; flex-direction: column; background: #fff; min-height: 0; }
    .aa-page { height: calc(100vh - 150px); min-height: 480px; border: 1px solid #e4e7ec; border-radius: 12px; overflow: hidden; }
    .aa-drawer { height: 100%; }
    .aa-head { display: flex; align-items: center; gap: 10px; padding: 12px 14px; border-bottom: 1px solid #eaecf0; background: #fcfcfd; }
    .aa-logo { width: 34px; height: 34px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; color: #fff;
        background: linear-gradient(135deg, var(--epic-blue, #cb6b4f), #e0956f); font-size: 16px; flex: none; }
    .aa-title { flex: 1; min-width: 0; line-height: 1.2; }
    .aa-title b { display: block; font-size: 15px; color: #101828; }
    .aa-title small { color: #667085; font-size: 12px; display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .aa-head-actions { display: flex; gap: 6px; }
    .aa-icon-btn { width: 32px; height: 32px; border-radius: 8px; border: 1px solid #e4e7ec; background: #fff; color: #344054; display: inline-flex;
        align-items: center; justify-content: center; font-size: 14px; }
    .aa-icon-btn:hover { background: #f2f4f7; }
    .aa-history { max-width: 300px; max-height: 360px; overflow-y: auto; }
    .aa-history .dropdown-item { font-size: 13px; white-space: normal; }
    .aa-body { flex: 1; overflow-y: auto; padding: 16px; background: #f9fafb; min-height: 0; }
    .aa-warn { background: #fffaeb; border: 1px solid #fedf89; color: #93370d; border-radius: 8px; padding: 10px 12px; font-size: 13px; margin-bottom: 12px; }
    .aa-welcome { text-align: center; padding: 18px 6px; color: #475467; }
    .aa-welcome-icon { width: 52px; height: 52px; margin: 0 auto 10px; border-radius: 14px; display: flex; align-items: center; justify-content: center;
        font-size: 24px; color: var(--epic-blue, #cb6b4f); background: #fbeee9; }
    .aa-welcome h4 { font-size: 18px; color: #101828; margin-bottom: 4px; }
    .aa-welcome p { font-size: 13px; max-width: 460px; margin: 0 auto 14px; }
    .aa-chips { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; }
    .aa-chip { border: 1px solid #e4e7ec; background: #fff; color: #344054; border-radius: 999px; padding: 6px 12px; font-size: 12.5px; text-align: left; }
    .aa-chip:hover { border-color: var(--epic-blue, #cb6b4f); color: var(--epic-blue, #cb6b4f); }
    .aa-msg { display: flex; margin-bottom: 12px; }
    .aa-msg.is-me { justify-content: flex-end; }
    .aa-bubble { max-width: 88%; border-radius: 12px; padding: 10px 13px; font-size: 13.5px; line-height: 1.5; overflow-wrap: anywhere; }
    .is-me .aa-bubble { background: var(--epic-blue, #cb6b4f); color: #fff; border-bottom-right-radius: 4px; white-space: pre-wrap; }
    .is-bot .aa-bubble { background: #fff; color: #1d2939; border: 1px solid #eaecf0; border-bottom-left-radius: 4px; max-width: 100%; }
    .is-bot .aa-bubble.is-error { background: #fef3f2; border-color: #fecdca; color: #b42318; }
    .aa-bubble p { margin: 0 0 8px; } .aa-bubble p:last-child { margin-bottom: 0; }
    .aa-bubble ul, .aa-bubble ol { margin: 4px 0 8px; padding-left: 20px; }
    .aa-bubble h1, .aa-bubble h2, .aa-bubble h3, .aa-bubble h4 { font-size: 14px; font-weight: 600; margin: 10px 0 6px; }
    .aa-bubble table { border-collapse: collapse; margin: 6px 0 10px; font-size: 12.5px; display: block; overflow-x: auto; max-width: 100%; }
    .aa-bubble th, .aa-bubble td { border: 1px solid #eaecf0; padding: 5px 8px; white-space: nowrap; }
    .aa-bubble th { background: #f9fafb; font-weight: 600; }
    .aa-bubble a { color: var(--epic-blue, #cb6b4f); text-decoration: underline; }
    .aa-bubble code { background: #f2f4f7; padding: 1px 4px; border-radius: 4px; }
    .aa-typing { display: inline-flex; gap: 8px; align-items: center; color: #667085; }
    .aa-dots span { display: inline-block; width: 6px; height: 6px; margin-right: 3px; border-radius: 50%; background: #98a2b3; animation: aa-b 1.2s infinite; }
    .aa-dots span:nth-child(2) { animation-delay: .2s; } .aa-dots span:nth-child(3) { animation-delay: .4s; }
    @keyframes aa-b { 0%, 80%, 100% { opacity: .3; } 40% { opacity: 1; } }
    .aa-input { display: flex; gap: 8px; align-items: flex-end; padding: 10px 12px; border-top: 1px solid #eaecf0; background: #fff; }
    .aa-input textarea { flex: 1; resize: none; border: 1px solid #d0d5dd; border-radius: 10px; padding: 9px 12px; font-size: 14px; max-height: 140px; outline: none; }
    .aa-input textarea:focus { border-color: var(--epic-blue, #cb6b4f); box-shadow: 0 0 0 3px rgba(203, 107, 79, .12); }
    .aa-send { width: 40px; height: 40px; border-radius: 10px; border: 0; background: var(--epic-blue, #cb6b4f); color: #fff; flex: none; }
    .aa-send:disabled { opacity: .5; }
    .aa-foot { font-size: 11px; color: #98a2b3; padding: 0 12px 8px; background: #fff; }
</style>

<script>
    $(function () {
        $('[data-aa]').not('[data-aa-ready]').each(function () {
            const root = $(this).attr('data-aa-ready', 1);
            const body = root.find('[data-aa-body]');
            const box = root.find('[data-aa-q]');
            let chatId = null;
            let busy = false;

            const scroll = () => body.scrollTop(body[0].scrollHeight);
            const mine = (text) => $('<div class="aa-msg is-me"><div class="aa-bubble"></div></div>').find('.aa-bubble').text(text).end();
            const bot = (html, error) => $('<div class="aa-msg is-bot"><div class="aa-bubble' + (error ? ' is-error' : '') + '"></div></div>')
                .find('.aa-bubble').html(html).end();
            const textOf = (s) => $('<div>').text(s).html();

            const reset = () => {
                chatId = null;
                body.find('.aa-msg').remove();
                root.find('[data-aa-welcome]').show();
                root.find('[data-aa-sub]').text(@json(__('Ask about sales, people and money')));
                box.val('').trigger('input').focus();
            };

            const ask = (question) => {
                question = $.trim(question);
                if (!question || busy) {
                    return;
                }
                busy = true;
                root.find('[data-aa-welcome]').hide();
                body.append(mine(question));
                const wait = $('<div class="aa-msg is-bot"><div class="aa-bubble"><span class="aa-typing"><span class="aa-dots"><span></span><span></span><span></span></span>'
                    + textOf(@json(__('Looking at the figures…'))) + '</span></div></div>');
                body.append(wait);
                scroll();
                box.val('').trigger('input');
                root.find('.aa-send').prop('disabled', true);

                $.ajax({
                    url: root.data('ask'), type: 'POST', dataType: 'json', timeout: 300000,
                    data: {_token: '{{ csrf_token() }}', question: question, chat_id: chatId || ''},
                }).done(function (r) {
                    wait.remove();
                    if (r && r.status === 'success') {
                        chatId = r.chat_id;
                        root.find('[data-aa-sub]').text(r.title || '');
                        body.append(bot(r.html));
                    } else {
                        body.append(bot(textOf((r && r.message) || @json(__('Something went wrong. Try again.'))), true));
                    }
                }).fail(function (x) {
                    wait.remove();
                    const m = x.responseJSON && (x.responseJSON.message || (x.responseJSON.errors && Object.values(x.responseJSON.errors)[0][0]));
                    body.append(bot(textOf(m || @json(__('Could not get an answer. Check the connection and try again.'))), true));
                }).always(function () {
                    busy = false;
                    root.find('.aa-send').prop('disabled', false);
                    scroll();
                    box.focus();
                });
            };

            root.on('submit', '[data-aa-form]', function (e) {
                e.preventDefault();
                ask(box.val());
            });
            box.on('keydown', function (e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    ask(box.val());
                }
            }).on('input', function () {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 140) + 'px';
            });
            root.on('click', '[data-aa-suggest]', function (e) {
                e.preventDefault();
                ask($(this).text());
            });
            root.on('click', '[data-aa-new]', function (e) {
                e.preventDefault();
                if (!busy) {
                    reset();
                }
            });
            root.on('click', '[data-aa-open]', function (e) {
                e.preventDefault();
                if (busy) {
                    return;
                }
                const url = root.data('chat-url').replace(/\/0$/, '/' + $(this).data('aa-open'));
                $.getJSON(url, function (r) {
                    if (!r || r.status !== 'success') {
                        return;
                    }
                    reset();
                    chatId = r.chat_id;
                    root.find('[data-aa-welcome]').hide();
                    root.find('[data-aa-sub]').text(r.title || '');
                    r.turns.forEach(function (t) {
                        body.append($('<div class="aa-msg is-me"><div class="aa-bubble"></div></div>').find('.aa-bubble').html(t.q).end());
                        body.append(bot(t.a));
                    });
                    scroll();
                });
            });
        });
    });
</script>
