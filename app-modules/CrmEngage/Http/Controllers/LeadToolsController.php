<?php

namespace AppModules\CrmEngage\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\CrmEngage\Services\LeadMerge;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Lead list tools: saved views (own, or shared by a Sales Manager), and merging duplicate leads. */
class LeadToolsController extends CrmBaseController
{
    /** The list filters a view may keep. */
    public const VIEW_KEYS = ['status', 'owner', 'line', 'source', 'rating', 'budget', 'search', 'due', 'queue', 'per_page'];

    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            abort_403(!LeadAccess::canSeeLeads());

            return $next($request);
        });
    }

    public function saveView(Request $request)
    {
        $name = mb_substr(trim((string) $request->name), 0, 60);
        parse_str(ltrim((string) $request->query_string, '?'), $query);
        $query = array_filter(array_intersect_key($query, array_flip(self::VIEW_KEYS)), fn ($v) => is_scalar($v) && $v !== '');

        if ($name === '') {
            return $this->fieldErrors(['name' => 'Name the view.']);
        }

        if (!$query) {
            return $this->fieldErrors(['name' => 'Choose some filters first; the view keeps them.']);
        }

        if (DB::table('crm_saved_views')->where('user_id', user()->id)->where('page', 'leads')->count() >= 20) {
            return $this->fieldErrors(['name' => 'You have 20 saved views; remove one first.']);
        }

        DB::table('crm_saved_views')->updateOrInsert(
            ['company_id' => company()->id, 'user_id' => user()->id, 'page' => 'leads', 'name' => $name],
            ['query' => json_encode($query), 'is_shared' => LeadAccess::isManager() && $request->boolean('shared') ? 1 : 0, 'updated_at' => now(), 'created_at' => now()]
        );

        return Reply::success('View "' . $name . '" saved.');
    }

    public function deleteView(int $view)
    {
        $row = DB::table('crm_saved_views')->where('company_id', company()->id)->where('id', $view)->first();
        abort_if(!$row, 404);
        abort_403((int) $row->user_id !== (int) user()->id && !LeadAccess::isManager());
        DB::table('crm_saved_views')->where('id', $view)->delete();

        return Reply::success('View removed.');
    }

    /** The saved views a person sees on the lead list: their own and the shared ones. */
    public static function viewsFor(int $userId): \Illuminate\Support\Collection
    {
        return DB::table('crm_saved_views')->where('company_id', company()->id)->where('page', 'leads')
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_shared', 1))->orderBy('name')->get()
            ->map(function ($v) {
                $v->params = json_decode($v->query, true) ?: [];

                return $v;
            });
    }

    public function mergeForm(Request $request, int $lead)
    {
        abort_403(!LeadAccess::isManager());
        $row = Leads::find($lead);
        abort_if(!$row, 404);

        $this->lead = $row;
        $this->candidates = LeadMerge::candidates($row);

        if ($request->filled('find')) {
            $s = trim((string) $request->find);
            $this->candidates = Leads::query()->where('l.id', '!=', $lead)->where('l.status', '!=', 'converted')
                ->where(fn ($q) => $q->where('l.number', 'like', "%$s%")->orWhere('l.company_name', 'like', "%$s%")->orWhere('l.email', 'like', "%$s%"))
                ->orderByDesc('l.id')->limit(20)->get();
        }

        return $this->panel('crmengage::leads.merge', __('Merge into :v1', ['v1' => $row->number]));
    }

    public function merge(Request $request, int $lead)
    {
        abort_403(!LeadAccess::isManager());
        $keep = Leads::find($lead);
        $other = Leads::find((int) $request->other_id);
        abort_if(!$keep, 404);

        if (!$other) {
            return $this->fieldErrors(['other_id' => 'Choose the lead to merge into this one.']);
        }

        if ($problem = LeadMerge::problems($keep, $other)) {
            return $this->fieldErrors(['other_id' => $problem]);
        }

        LeadMerge::merge($keep, $other);

        return Reply::success($other->number . ' merged into ' . $keep->number . '.');
    }
}
