<?php

namespace AppModules\CrmAi\Services;

use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Subjects;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmLeads\Services\Leads;
use AppModules\CrmOpportunities\Services\OppAccess;
use AppModules\CrmOpportunities\Services\Opportunities;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Arowana Assist with actions (phase 3). Extra tools for Assist: find a CRM record, and PREPARE a change - set the next
 * step, log a call / note, move a lead or deal to another owner. A prepared change is only written down
 * (crm_ai_actions, "pending"); the answer shows it as a card with Confirm / Cancel, and only the person's Confirm
 * makes it, after checking their own access again. Assist never changes anything by itself. Added 2026-12-13.
 */
class AssistActions
{
    public const TYPES = ['lead', 'opportunity'];

    /** @var int[] actions prepared in this request, shown under the answer */
    public static array $prepared = [];

    public static function definitions(): array
    {
        $rec = ['record_type' => ['type' => 'string', 'enum' => self::TYPES], 'record_id' => ['type' => 'integer', 'description' => 'The id from crm_find.']];

        return [
            ['name' => 'crm_find', 'input_schema' => ['type' => 'object', 'required' => ['query'], 'properties' => [
                'query' => ['type' => 'string', 'description' => 'Company, person, lead / deal number or deal name.'],
            ]], 'description' => 'Find CRM leads and deals (opportunities) the person can see, by name or number: id, type, owner, status / stage, next step. Use it to get the id before preparing a change.'],
            ['name' => 'prepare_next_step', 'input_schema' => ['type' => 'object', 'required' => ['record_type', 'record_id', 'next_step', 'date'], 'properties' => $rec + [
                'next_step' => ['type' => 'string', 'description' => 'Short action starting with a verb.'], 'date' => ['type' => 'string', 'description' => 'YYYY-MM-DD, today or later.'],
            ]], 'description' => 'PREPARE setting the next step and its date on a lead or deal. Nothing changes until the person presses Confirm under your answer.'],
            ['name' => 'prepare_log', 'input_schema' => ['type' => 'object', 'required' => ['record_type', 'record_id', 'activity_type', 'summary'], 'properties' => $rec + [
                'activity_type' => ['type' => 'string', 'enum' => array_keys(Options::pairs('activity_type'))], 'summary' => ['type' => 'string'],
                'outcome' => ['type' => 'string', 'enum' => array_keys(Options::pairs('activity_outcome'))],
            ]], 'description' => 'PREPARE logging a call, meeting, e-mail or note (as happened now) on a lead or deal. Nothing is logged until the person presses Confirm.'],
            ['name' => 'prepare_reassign', 'input_schema' => ['type' => 'object', 'required' => ['record_type', 'record_id', 'new_owner'], 'properties' => $rec + [
                'new_owner' => ['type' => 'string', 'description' => 'The sales person\'s name.'],
            ]], 'description' => 'PREPARE moving a lead or deal to another owner (managers only). Nothing changes until the person presses Confirm.'],
        ];
    }

    public static function handles(string $name): bool
    {
        return in_array($name, array_column(self::definitions(), 'name'), true);
    }

    public static function run(string $name, array $in): array
    {
        try {
            return match ($name) {
                'crm_find' => self::find((string) ($in['query'] ?? '')),
                'prepare_next_step' => self::prepareNextStep($in),
                'prepare_log' => self::prepareLog($in),
                'prepare_reassign' => self::prepareReassign($in),
            };
        } catch (HttpExceptionInterface) {
            return ['error' => 'The person cannot change this record.'];
        } catch (\InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
    }

    private static function find(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return ['error' => 'Give at least 2 letters.'];
        }
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
        $out = [];
        if (LeadAccess::canSeeLeads()) {
            $leads = Leads::query()->whereNull('l.deleted_at')->where(fn ($w) => $w->where('l.company_name', 'like', $like)->orWhere('l.number', 'like', $like)
                ->orWhere('l.first_name', 'like', $like)->orWhere('l.last_name', 'like', $like));
            LeadAccess::scope($leads);
            foreach ($leads->limit(8)->get() as $l) {
                $out[] = ['record_type' => 'lead', 'record_id' => (int) $l->id, 'number' => $l->number, 'name' => $l->company_name, 'contact' => Leads::name($l),
                    'status' => $l->status, 'owner' => $l->owner_name ?? null, 'next_step' => $l->next_action, 'next_step_date' => $l->next_action_date];
            }
        }
        if (OppAccess::canSee()) {
            $opps = Opportunities::query()->where(fn ($w) => $w->where('o.name', 'like', $like)->orWhere('o.number', 'like', $like)->orWhere('cd.company_name', 'like', $like));
            OppAccess::scope($opps);
            foreach ($opps->limit(8)->get() as $o) {
                $out[] = ['record_type' => 'opportunity', 'record_id' => (int) $o->id, 'number' => $o->number, 'name' => $o->name, 'client' => $o->client_name,
                    'stage' => $o->stage, 'owner' => $o->owner_name, 'next_step' => $o->next_step, 'next_step_date' => $o->next_step_date];
            }
        }

        return ['found' => $out, 'note' => $out ? null : 'Nothing found that this person can see.'];
    }

    /** @return array{0: string, 1: object} */
    private static function record(array $in): array
    {
        $type = (string) ($in['record_type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('record_type must be lead or opportunity.');
        }
        [, $r] = Subjects::resolve($type, (int) ($in['record_id'] ?? 0), true);

        return [$type, $r];
    }

    private static function label(string $type, object $r): string
    {
        return $r->number . ' · ' . ($type === 'lead' ? $r->company_name : $r->name);
    }

    private static function prepareNextStep(array $in): array
    {
        [$type, $r] = self::record($in);
        $step = mb_substr(trim((string) ($in['next_step'] ?? '')), 0, 191);
        $date = (string) ($in['date'] ?? '');
        if ($step === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < now(company()->timezone)->toDateString()) {
            throw new \InvalidArgumentException('Give the next step and a date from today on (YYYY-MM-DD).');
        }

        return self::keep('next_step', $type, $r, ['next_step' => $step, 'date' => $date],
            __('Set the next step on :record: ":step" by :date.', ['record' => self::label($type, $r), 'step' => $step, 'date' => Carbon::parse($date)->format(company()->date_format)]));
    }

    private static function prepareLog(array $in): array
    {
        [$type, $r] = self::record($in);
        $kind = (string) ($in['activity_type'] ?? '');
        $summary = mb_substr(trim((string) ($in['summary'] ?? '')), 0, 2000);
        $outcome = isset($in['outcome']) && Options::valid('activity_outcome', (string) $in['outcome']) ? (string) $in['outcome'] : null;
        if (!Options::valid('activity_type', $kind) || $summary === '') {
            throw new \InvalidArgumentException('Give the activity type from the list and what happened.');
        }

        return self::keep('log_note', $type, $r, ['type' => $kind, 'summary' => $summary, 'outcome' => $outcome],
            __('Log a :type on :record: ":summary".', ['type' => mb_strtolower(Options::label('activity_type', $kind)), 'record' => self::label($type, $r), 'summary' => mb_strimwidth($summary, 0, 140, '…')]));
    }

    private static function prepareReassign(array $in): array
    {
        [$type, $r] = self::record($in);
        if (!($type === 'lead' ? LeadAccess::isManager() : OppAccess::isManager())) {
            throw new \InvalidArgumentException('Only a sales manager can move records to another owner.');
        }
        $name = trim((string) ($in['new_owner'] ?? ''));
        $users = DB::table('users')->where('status', 'active')->where('company_id', company()->id)->where('name', 'like', '%' . $name . '%')->limit(3)->get(['id', 'name']);
        if (mb_strlen($name) < 2 || $users->count() !== 1) {
            throw new \InvalidArgumentException($users->count() > 1 ? 'More than one person matches: ' . $users->pluck('name')->implode(', ') . '. Ask which one.' : 'No active person matches that name.');
        }
        $u = $users->first();

        return self::keep('reassign', $type, $r, ['owner_id' => (int) $u->id], __('Move :record to :name.', ['record' => self::label($type, $r), 'name' => $u->name]));
    }

    private static function keep(string $kind, string $type, object $r, array $payload, string $summary): array
    {
        $id = (int) DB::table('crm_ai_actions')->insertGetId(['company_id' => company()->id, 'user_id' => user()->id, 'kind' => $kind, 'subject_type' => $type,
            'subject_id' => $r->id, 'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'summary' => mb_substr($summary, 0, 500), 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now()]);
        self::$prepared[] = $id;

        return ['prepared' => true, 'action_id' => $id, 'summary' => $summary,
            'tell_the_person' => 'This change is ready but NOT made. A card with Confirm and Cancel appears under your answer; it happens only when they press Confirm.'];
    }

    /** Confirm: make the change now, with the person's own access checked again. */
    public static function confirm(object $a): string
    {
        [, $r] = Subjects::resolve($a->subject_type, (int) $a->subject_id, true);
        $p = json_decode($a->payload, true) ?: [];
        $table = $a->subject_type === 'lead' ? 'crm_leads' : 'crm_opportunities';
        if ($a->kind === 'next_step') {
            $set = $a->subject_type === 'lead' ? ['next_action' => $p['next_step'], 'next_action_date' => $p['date']] : ['next_step' => $p['next_step'], 'next_step_date' => $p['date']];
            DB::table($table)->where('id', $r->id)->update($set + ['updated_at' => now()]);
            Audit::changes($a->subject_type, (int) $r->id, $r, $set, array_keys($set), 'From Arowana Assist');
        } elseif ($a->kind === 'log_note') {
            Activities::add($a->subject_type, (int) $r->id, $r->client_id ? (int) $r->client_id : null, ['type' => $p['type'], 'summary' => $p['summary'],
                'outcome' => $p['outcome'] ?? null, 'outcome_note' => null, 'next_action' => null, 'next_action_date' => null, 'happened_at' => now(), 'contact_ids' => []]);
        } elseif ($a->kind === 'reassign') {
            if (!($a->subject_type === 'lead' ? LeadAccess::isManager() : OppAccess::isManager())) {
                throw new \InvalidArgumentException(__('Only a sales manager can move records to another owner.'));
            }
            DB::table($table)->where('id', $r->id)->update(['owner_id' => $p['owner_id'], 'updated_at' => now()]);
            Audit::changes($a->subject_type, (int) $r->id, $r, ['owner_id' => $p['owner_id']], ['owner_id'], 'From Arowana Assist');
        }
        DB::table('crm_ai_actions')->where('id', $a->id)->update(['status' => 'done', 'result' => 'done', 'done_at' => now(), 'updated_at' => now()]);

        return __('Done: :what', ['what' => $a->summary]);
    }

    /** The cards for the actions prepared in this answer (HTML added under it). */
    public static function cards(): string
    {
        if (!self::$prepared) {
            return '';
        }

        return view('crmai::assist-cards', ['actions' => DB::table('crm_ai_actions')->whereIn('id', self::$prepared)->where('status', 'pending')->get()])->render();
    }
}
