<?php

namespace AppModules\CrmEngage\Http\Controllers\Api;

use App\Http\Controllers\Api\Mobile\MobileController;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmEngage\Services\Engage;
use AppModules\CrmEngage\Services\MyDay;
use AppModules\CrmLeads\Services\Duplicates;
use AppModules\CrmLeads\Services\FitScore;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmLeads\Services\Leads;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Field sales in the employee mobile app (/api/mobile/v1/crm/...): My Day, my leads, quick-add a lead on the road,
 * log a call / site visit (with the GPS position of a site visit), move a follow-up. Same rules and access as the web:
 * the lead permissions of the signed-in person. Answers { success, message, data }.
 */
class CrmMobileController extends MobileController
{
    protected function guard(): ?\Illuminate\Http\JsonResponse
    {
        if ($soon = \App\Services\Access\ComingSoon::blocks('crm.leads.index')) {
            return $this->fail($soon . ' is coming soon.', 403);
        }

        return LeadAccess::canSeeLeads() ? null : $this->fail('Leads are not switched on for you.', 403);
    }

    protected function leadOut(object $l, array $touch = []): array
    {
        [$band, $days] = Engage::band($touch[$l->id] ?? null, $l->created_at);

        return [
            'id' => (int) $l->id, 'number' => $l->number, 'company' => $l->company_name, 'contact' => Leads::name($l), 'title' => $l->title,
            'status' => $l->status, 'status_label' => Leads::STATUSES[$l->status][0] ?? $l->status,
            'service_line' => Leads::lines()[$l->service_line] ?? $l->service_line, 'rating' => $l->rating, 'fit_score' => (int) $l->fit_score,
            'next_action' => $l->next_action, 'next_action_date' => $l->next_action_date,
            'overdue' => $l->next_action_date && $l->next_action_date < now($this->tz())->toDateString(),
            'ageing' => $band, 'days_since_touch' => $days,
            'mobile' => $l->mobile, 'phone' => $l->phone, 'email' => $l->email,
            'call' => Engage::telLink($l->mobile ?: $l->phone), 'whatsapp' => Engage::whatsappLink($l->mobile ?: $l->phone),
            'owner' => $l->owner_name ?? null,
        ];
    }

    public function myDay()
    {
        if ($fail = $this->guard()) {
            return $fail;
        }

        $d = MyDay::for((int) $this->me()->id);
        $leads = fn ($rows) => $rows->map(fn ($l) => $this->leadOut($l, $d['touch']))->values();

        return $this->ok([
            'date' => $d['today'],
            'counts' => ['overdue' => $d['overdue']->count(), 'today' => $d['dueToday']->count(), 'meetings' => $d['meetingsToday']->count(),
                'waiting' => $d['waiting']->count(), 'results_due' => $d['resultsDue']->count()],
            'waiting' => $leads($d['waiting']), 'overdue' => $leads($d['overdue']), 'today' => $leads($d['dueToday']),
            'meetings' => $d['meetingsToday']->map(fn ($m) => ['id' => (int) $m->id, 'title' => $m->title, 'mode' => $m->mode,
                'starts_at' => $this->time($m->starts_at), 'ends_at' => $this->time($m->ends_at), 'location' => $m->location, 'link' => $m->meeting_link,
                'subject_type' => $m->subject_type, 'subject_id' => (int) $m->subject_id])->values(),
            'upcoming' => $leads($d['upcoming']->take(10)),
        ]);
    }

    public function options()
    {
        if ($fail = $this->guard()) {
            return $fail;
        }

        $pairs = fn ($list) => collect(Options::pairs($list))->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values();

        return $this->ok(['service_lines' => $pairs('service_line'), 'sources' => $pairs('lead_source'), 'activity_types' => $pairs('activity_type'),
            'outcomes' => $pairs('activity_outcome'), 'ratings' => $pairs('lead_rating'), 'can_add' => LeadAccess::canAdd()]);
    }

    public function leads(Request $request)
    {
        if ($fail = $this->guard()) {
            return $fail;
        }

        $me = (int) $this->me()->id;
        $rows = Leads::query()->where(fn ($q) => $q->where('l.owner_id', $me)->orWhere('l.sdr_id', $me)->orWhere('l.handoff_to_id', $me))
            ->when($request->status !== 'all', fn ($q) => $q->whereIn('l.status', Leads::OPEN))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('l.company_name', 'like', "%$s%")->orWhere('l.number', 'like', "%$s%")
                ->orWhere('l.last_name', 'like', "%$s%")->orWhere('l.first_name', 'like', "%$s%")))
            ->orderByRaw('l.next_action_date IS NULL')->orderBy('l.next_action_date')->paginate(30);
        $touch = Engage::lastTouch($rows->getCollection()->pluck('id')->all());

        return $this->ok(['items' => $rows->getCollection()->map(fn ($l) => $this->leadOut($l, $touch))->values(),
            'page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]);
    }

    public function lead(int $lead)
    {
        if ($fail = $this->guard()) {
            return $fail;
        }

        $l = Leads::find($lead);

        if (!$l || !LeadAccess::canView($l)) {
            return $this->fail('Lead not found.', 404);
        }

        $out = $this->leadOut($l, Engage::lastTouch([$lead]));
        $out['activities'] = Activities::for('lead', $lead, 20)->map(fn ($a) => ['type' => Options::label('activity_type', $a->type) ?: $a->type,
            'summary' => $a->summary, 'outcome' => Options::label('activity_outcome', $a->outcome), 'at' => $this->time($a->happened_at), 'by' => $a->by_name])->values();
        $out['can_edit'] = LeadAccess::canEdit($l) && $l->status !== 'converted';

        return $this->ok($out);
    }

    /** Quick add on the road: company, person, a number or email, service line, source; owner = me; follow up tomorrow. */
    public function storeLead(Request $request)
    {
        if ($fail = $this->guard()) {
            return $fail;
        }

        if (!LeadAccess::canAdd()) {
            return $this->fail('You cannot add leads.', 403);
        }

        $name = preg_split('/\s+/', trim((string) $request->contact_name), 2);
        $in = $request->only(['company_name', 'email', 'mobile', 'phone', 'title', 'service_line', 'source', 'latitude', 'longitude', 'city', 'description']) + [
            'first_name' => count($name) > 1 ? $name[0] : null, 'last_name' => count($name) > 1 ? $name[1] : ($name[0] ?? ''),
            'owner_id' => $this->me()->id, 'next_action' => $request->next_action ?: 'Follow up the visit',
            'next_action_date' => $request->next_action_date ?: MyDay::nextWorkingDay(),
        ];
        [$v, $e] = Leads::validate($in);

        if ($e) {
            return $this->fail(reset($e), 422, $e);
        }

        $dup = Duplicates::check($v);

        if ($dup['block']) {
            return $this->fail($dup['block'], 422, ['email' => $dup['block']]);
        }

        $id = Leads::save(null, $v, [], $dup['account']->user_id ?? null, $dup['warnings'] ? 'Added from the mobile app: ' . implode(' ', $dup['warnings']) : null);

        return $this->ok($this->leadOut(Leads::find($id)), 'Lead added' . ($dup['warnings'] ? ' (it may be a duplicate: ' . implode(' ', $dup['warnings']) . ')' : '.'), 201);
    }

    /** Log a call / visit / meeting; a site visit may carry the GPS position, kept on the activity as a map link. */
    public function logActivity(Request $request, int $lead)
    {
        if ($fail = $this->guard()) {
            return $fail;
        }

        $l = Leads::find($lead);

        if (!$l || !LeadAccess::canEdit($l) || $l->status === 'converted') {
            return $this->fail('You cannot log on this lead.', 403);
        }

        $now = now($this->tz());
        $summary = trim((string) $request->summary);
        $lat = is_numeric($request->latitude) ? round((float) $request->latitude, 6) : null;
        $lng = is_numeric($request->longitude) ? round((float) $request->longitude, 6) : null;

        if ($lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180) {
            $summary .= "\nLocation: https://maps.google.com/?q={$lat},{$lng}";
        }

        [$v, $e] = Activities::validate(['type' => $request->type ?: 'call', 'summary' => $summary, 'outcome' => $request->outcome,
            'next_action' => $request->next_action, 'next_action_date' => $request->next_action_date, 'date' => $now->toDateString(), 'time' => $now->format('H:i')]);

        if (in_array($l->status, Leads::OPEN, true) && !$v['next_action_date'] && !isset($e['next_action_date'])) {
            $e['next_action_date'] = 'An open lead needs its next step: what and when.';
        }

        if ($e) {
            return $this->fail(reset($e), 422, $e);
        }

        Activities::add('lead', $lead, $l->client_id ? (int) $l->client_id : null, $v);

        if ($v['next_action_date']) {
            DB::table('crm_leads')->where('id', $lead)->update(['next_action' => $v['next_action'], 'next_action_date' => $v['next_action_date'],
                'updated_by' => $this->me()->id, 'updated_at' => now()]);
            Audit::changes('lead', $lead, $l, ['next_action_date' => $v['next_action_date']], ['next_action_date'], 'Logged from the mobile app');
        }

        FitScore::refresh($lead);

        return $this->ok($this->leadOut(Leads::find($lead), Engage::lastTouch([$lead])), 'Logged.');
    }

    public function snooze(Request $request, int $lead)
    {
        if ($fail = $this->guard()) {
            return $fail;
        }

        $l = Leads::find($lead);

        if (!$l || !LeadAccess::canEdit($l) || !in_array($l->status, Leads::OPEN, true)) {
            return $this->fail('You cannot move this follow-up.', 403);
        }

        try {
            $date = Carbon::parse($request->date ?: MyDay::nextWorkingDay(), $this->tz())->toDateString();
        } catch (\Throwable $e) {
            return $this->fail('Give a valid date.', 422, ['date' => 'Give a valid date.']);
        }

        if ($date < now($this->tz())->toDateString()) {
            return $this->fail('The follow-up cannot be in the past.', 422, ['date' => 'The follow-up cannot be in the past.']);
        }

        DB::table('crm_leads')->where('id', $lead)->update(['next_action_date' => $date, 'next_action' => $l->next_action ?: 'Follow up', 'updated_at' => now()]);
        Audit::changes('lead', $lead, $l, ['next_action_date' => $date], ['next_action_date'], 'Moved from the mobile app');

        return $this->ok(['next_action_date' => $date], 'Follow-up moved.');
    }
}
