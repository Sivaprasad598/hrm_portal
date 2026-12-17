<?php

namespace AppModules\Crm\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Services\Meetings;
use AppModules\Crm\Services\Sheet;
use AppModules\Crm\Services\Subjects;
use Illuminate\Http\Request;

/** Meetings on any CRM record, and Sales -> Meetings: what is coming up (mine, or all for a manager). */
class MeetingController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            abort_403(!\AppModules\Crm\Services\CrmAccess::canSeeAccounts() && \AppModules\Crm\Services\CrmAccess::level('view_crm_leads') === 'none');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->pageTitle = 'Meetings';
        $types = Subjects::types();
        $me = (int) user()->id;
        $all = \AppModules\Crm\Services\CrmAccess::accounts('edit') === 'all';
        $scope = $request->scope === 'all' && $all ? 'all' : 'mine';
        $when = in_array($request->when, ['upcoming', 'past', 'cancelled'], true) ? $request->when : 'upcoming';

        $query = Meetings::query()->whereIn('m.subject_type', $types)
            ->when($scope === 'mine', fn ($q) => $q->where(fn ($w) => $w->where('m.organiser_id', $me)->orWhereRaw("JSON_CONTAINS(COALESCE(m.attendee_ids, '[]'), ?)", [json_encode($me)])))
            ->when($when === 'upcoming', fn ($q) => $q->where('m.status', 'planned')->orderBy('m.starts_at'))
            ->when($when === 'past', fn ($q) => $q->where('m.status', 'done')->orderByDesc('m.starts_at'))
            ->when($when === 'cancelled', fn ($q) => $q->where('m.status', 'cancelled')->orderByDesc('m.starts_at'));

        $named = function ($m) {
            $handler = Subjects::type($m->subject_type);
            $record = $handler?->find((int) $m->subject_id);
            $m->record_label = $record ? $handler->label($record) : ucfirst($m->subject_type) . ' #' . $m->subject_id;
            $m->record_url = $record && $handler->canView($record) ? $handler->url($record) : null;

            return $m;
        };

        if (Sheet::asked($request)) {
            return $this->listFile($query->get()->map($named), $request->format);
        }

        $this->meetings = $query->paginate(25)->withQueryString();
        $this->meetings->getCollection()->transform($named);
        $this->scope = $scope;
        $this->when = $when;
        $this->canSeeAll = $all;

        return view('crm::meetings.index', $this->data);
    }

    protected function listFile($rows, string $format)
    {
        $tz = company()->timezone;

        return Sheet::download('meetings', ['Date', 'Time', 'Minutes', 'Meeting', 'For', 'Where', 'Link', 'From the client', 'Organiser', 'Status', 'Result', 'Notes'], $rows->map(function ($m) use ($tz) {
            $at = \Carbon\Carbon::parse($m->starts_at)->timezone($tz);

            return [$at->toDateString(), $at->format('H:i'), (int) $at->diffInMinutes(\Carbon\Carbon::parse($m->ends_at)), $m->title, $m->record_label, $m->location, $m->meeting_link, $m->client_attendees, $m->organiser_name, ucfirst($m->status), \AppModules\Crm\Support\Options::label('activity_outcome', $m->outcome) ?: $m->outcome, $m->result_notes];
        })->all(), $format);
    }

    public function store(Request $request)
    {
        [$handler, $record] = Subjects::resolve((string) $request->subject_type, (int) $request->subject_id, true);
        [$v, $errors] = Meetings::validate($request->all());

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        Meetings::schedule((string) $request->subject_type, (int) $request->subject_id, $handler->clientId($record), $v, $handler->label($record), $handler->url($record));

        return Reply::success('Meeting scheduled. Everyone invited gets a reminder ' . Meetings::reminderMinutes() . ' minutes before.');
    }

    public function complete(Request $request, int $meeting)
    {
        $m = $this->meeting($meeting);
        abort_if($m->status !== 'planned', 422, 'This meeting is already ' . $m->status . '.');
        [$ok, $errors] = Meetings::complete($m, $request->all());

        return $ok ? Reply::success('Result saved and logged as an activity.') : $this->fieldErrors($errors);
    }

    public function move(Request $request, int $meeting)
    {
        $m = $this->meeting($meeting);
        abort_if($m->status !== 'planned', 422);
        $errors = Meetings::move($m, $request->all());

        return $errors ? $this->fieldErrors($errors) : Reply::success(__('Meeting changed; the invited people are told.'));
    }

    public function cancel(Request $request, int $meeting)
    {
        $m = $this->meeting($meeting);
        abort_if($m->status !== 'planned', 422);

        if (trim((string) $request->reason) === '') {
            return $this->fieldErrors(['reason' => 'Give the reason.']);
        }

        Meetings::cancel($m, trim((string) $request->reason));

        return Reply::success('Meeting cancelled; the invited people are told.');
    }

    protected function meeting(int $id): object
    {
        $m = Meetings::find($id);
        abort_if(!$m, 404);
        Subjects::resolve($m->subject_type, (int) $m->subject_id, true);

        return $m;
    }
}
