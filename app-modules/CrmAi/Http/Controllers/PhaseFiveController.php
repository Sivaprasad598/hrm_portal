<?php

namespace AppModules\CrmAi\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Subjects;
use AppModules\CrmAi\Services\Ai;
use AppModules\CrmAi\Services\TenderReader;
use Illuminate\Http\Request;
use RuntimeException;

/** CRM AI phase 5 (2026-12-17): the tender document reader and its bid tasks. */
class PhaseFiveController extends CrmBaseController
{
    public function readTender(Request $request, int $tender)
    {
        [, $t] = Subjects::resolve('tender', $tender, true);
        try {
            $up = Ai::upload($request->file('file'));
            $text = trim(mb_substr(str_replace(['‹', '›'], ['<', '>'], (string) $request->text), 0, 30000) . ($up['text'] !== '' ? "\n\n" . $up['text'] : ''));
            TenderReader::read($t, $text, $up['file']);
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'fail', 'message' => __($e->getMessage())], 422);
        }

        return Reply::success(__('The tender is read. Check the list below.'));
    }

    public function tenderTasks(Request $request, int $tender)
    {
        [, $t] = Subjects::resolve('tender', $tender, true);
        $picked = (array) $request->input('docs', []);
        if (!$picked) {
            return response()->json(['status' => 'fail', 'message' => __('Tick the documents to prepare.')], 422);
        }
        [$made, $problems] = TenderReader::makeTasks($t, $picked, (int) $request->assignee_id, $request->filled('due_date') ? (string) $request->due_date : null);
        if (!$made && $problems) {
            return response()->json(['status' => 'fail', 'message' => __t($problems[0])], 422);
        }

        return Reply::success(__(':n bid tasks made.', ['n' => $made]) . ($problems ? ' ' . __t($problems[0]) : ''));
    }
}
