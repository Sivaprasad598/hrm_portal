<?php

namespace AppModules\ArowanaAssist\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use App\Models\AiSetting;
use AppModules\ArowanaAssist\Services\AssistAccess;
use AppModules\ArowanaAssist\Services\Assistant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Dashboard -> Arowana Assist: the chat page, a past conversation, and one question.
 * Only for people holding the menu entry (Assign Menus); the Executive Dashboard opens the same chat
 * in a drawer (arowanaassist::launcher).
 */
class AssistController extends AccountBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Arowana Assist';

        $this->middleware(function ($request, $next) {
            abort_403(!AssistAccess::allowed());

            return $next($request);
        });
    }

    public function index()
    {
        $this->chats = self::recent();
        $this->notReady = Assistant::notReady();

        return view('arowanaassist::page', $this->data);
    }

    /** A past conversation, as question / answer pairs. */
    public function chat(int $chat)
    {
        $row = DB::table('arowana_assist_chats')->where('id', $chat)->where('user_id', user()->id)->first();

        if (!$row) {
            return Reply::error(__('That conversation was not found.'));
        }

        $turns = DB::table('arowana_assist_questions')->where('chat_id', $row->id)->where('status', 'ok')->orderBy('id')
            ->get(['question', 'answer'])
            ->map(fn ($t) => ['q' => e($t->question), 'a' => self::html((string) $t->answer)])->all();

        return Reply::dataOnly(['status' => 'success', 'chat_id' => (int) $row->id, 'title' => $row->title, 'turns' => $turns]);
    }

    public function ask(Request $request)
    {
        $request->validate(['question' => 'required|string|max:2000', 'chat_id' => 'nullable|integer']);

        if ($why = Assistant::notReady()) {
            return Reply::error($why);
        }

        if (Assistant::askedToday() >= Assistant::dailyLimit()) {
            return Reply::error(__('You have reached today\'s limit of :n questions. It resets at midnight.', ['n' => Assistant::dailyLimit()]));
        }

        @set_time_limit(300);

        try {
            $result = (new Assistant(AiSetting::forCompany(company()->id)))
                ->ask($request->filled('chat_id') ? (int) $request->chat_id : null, trim($request->question));
        } catch (\Throwable $e) {
            report($e);

            return Reply::error($e->getMessage());
        }

        return Reply::dataOnly(['status' => 'success', 'chat_id' => $result['chat_id'], 'title' => $result['title'],
            'html' => self::html($result['answer']) . (class_exists(\AppModules\CrmAi\Services\AssistActions::class) ? \AppModules\CrmAi\Services\AssistActions::cards() : '')]);
    }

    /** The answer's markdown as safe HTML: no raw HTML, no script links; links open in a new tab. */
    public static function html(string $markdown): string
    {
        $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);

        return str_replace('<a href=', '<a target="_blank" rel="noopener" href=', $html);
    }

    /** This person's last conversations. */
    public static function recent(int $limit = 15)
    {
        return DB::table('arowana_assist_chats')->where('user_id', user()->id)->orderByDesc('updated_at')->limit($limit)->get(['id', 'title', 'updated_at']);
    }
}
