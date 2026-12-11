<?php

namespace AppModules\CrmTenders\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\CrmTenders\Services\BidWork;
use AppModules\CrmTenders\Services\Library;
use AppModules\CrmTenders\Services\Scorecard;
use AppModules\CrmTenders\Services\TenderAccess;
use AppModules\CrmTenders\Services\Tenders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The working records on a tender's panel: the Bid / No-Bid scorecard, EMD and guarantees, corrigenda, pre-bid queries,
 * team tasks, the result (bidders and L1) and library documents. Who may: whoever may edit the tender; a team member
 * may tick their own task done.
 */
class BidWorkController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            abort_403(!TenderAccess::canSee());

            return $next($request);
        });
    }

    protected function tender(int $id, bool $edit = true): object
    {
        $t = Tenders::find($id);
        abort_if(!$t, 404);
        abort_403(!($edit ? TenderAccess::canEdit($t) : TenderAccess::canView($t)));

        return $t;
    }

    protected function done(array $errors, string $message)
    {
        return $errors ? $this->fieldErrors($errors) : Reply::success($message);
    }

    public function scorecard(Request $request, int $tender)
    {
        return $this->done(Scorecard::save($this->tender($tender), $request->all()), 'Scorecard saved.');
    }

    public function security(Request $request, int $tender)
    {
        return $this->done(BidWork::saveSecurity($this->tender($tender), $request->all(), (int) $request->id ?: null), 'Saved.');
    }

    public function deleteSecurity(int $tender, int $id)
    {
        $this->tender($tender);
        DB::table('crm_tender_securities')->where('tender_id', $tender)->where('id', $id)->delete();

        return Reply::success('Removed.');
    }

    public function corrigendum(Request $request, int $tender)
    {
        return $this->done(BidWork::addCorrigendum($this->tender($tender), $request->all()), 'Corrigendum recorded.');
    }

    public function query(Request $request, int $tender)
    {
        return $this->done(BidWork::saveQuery($this->tender($tender), $request->all(), (int) $request->id ?: null), 'Saved.');
    }

    public function task(Request $request, int $tender)
    {
        return $this->done(BidWork::saveTask($this->tender($tender), $request->all()), 'Task added.');
    }

    /** Done / re-open: the tender's editors, or the person the task is for. */
    public function toggleTask(int $tender, int $task)
    {
        $t = $this->tender($tender, false);
        $row = DB::table('crm_tender_tasks')->where('tender_id', $tender)->where('id', $task)->first();
        abort_if(!$row, 404);
        abort_403(!TenderAccess::canEdit($t) && (int) $row->assignee_id !== (int) user()->id);

        return Reply::success(BidWork::toggleTask($t, $task));
    }

    public function deleteTask(int $tender, int $task)
    {
        $this->tender($tender);
        DB::table('crm_tender_tasks')->where('tender_id', $tender)->where('id', $task)->delete();

        return Reply::success('Removed.');
    }

    public function bidder(Request $request, int $tender)
    {
        return $this->done(BidWork::saveBidder($this->tender($tender), $request->all(), (int) $request->id ?: null), 'Saved.');
    }

    public function deleteBidder(int $tender, int $id)
    {
        $this->tender($tender);
        DB::table('crm_tender_bidders')->where('tender_id', $tender)->where('id', $id)->delete();
        BidWork::rank($tender);

        return Reply::success('Removed.');
    }

    public function attach(Request $request, int $tender)
    {
        $t = $this->tender($tender);
        $doc = Library::query()->where('d.id', (int) $request->document_id)->where('d.is_active', 1)->first();

        if (!$doc) {
            return $this->fieldErrors(['document_id' => 'Choose a document from the library.']);
        }

        $problem = Library::attach($t, $doc);

        return $problem ? $this->fieldErrors(['document_id' => $problem]) : Reply::success($doc->name . ' attached.');
    }

    public function detach(int $tender, int $link)
    {
        $this->tender($tender);
        DB::table('crm_tender_documents')->where('tender_id', $tender)->where('id', $link)->delete();

        return Reply::success('Detached.');
    }
}
