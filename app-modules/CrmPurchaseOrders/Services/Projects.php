<?php

namespace AppModules\CrmPurchaseOrders\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Services\Numbering;
use AppModules\Crm\Support\Options;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only place the CRM writes into Work (spec 6.5): a Work project made from a PO, with the next number of its series
 * (ARO-TK26-487, AC-5.15), and its CRM side record (crm_project_details). The project row is written directly, not through
 * the Project model, so Work's observer does not send its "new project" mail to the client or read this form's fields.
 */
class Projects
{
    /** The service line's project-number prefix (TK, GS, RV), from the service line list. */
    public static function prefix(?string $line): ?string
    {
        $meta = self::meta($line);

        return !empty($meta['prefix']) ? strtoupper((string) $meta['prefix']) : null;
    }

    public static function meta(?string $line): array
    {
        if (!$line) {
            return [];
        }

        $raw = DB::table('crm_options')->where('company_id', company()->id)->where('list', 'service_line')->where('value', $line)->value('meta');

        return is_array($m = json_decode((string) $raw, true)) ? $m : [];
    }

    /** Lines that can number a project. */
    public static function lines(): array
    {
        return array_filter(Options::pairs('service_line'), fn ($label, $value) => (bool) self::prefix($value), ARRAY_FILTER_USE_BOTH);
    }

    public static function details(int $projectId): ?object
    {
        return DB::table('crm_project_details as d')->leftJoin('users as pe', 'pe.id', '=', 'd.pe_id')
            ->where('d.project_id', $projectId)->select('d.*', 'pe.name as pe_name')->first();
    }

    /** Make the project for a new PO. $p = [line, name, pe_id, priority, start_date]. Returns the project id. */
    public static function make(object $po, object $o, array $p): int
    {
        $prefix = self::prefix($p['line']);

        if (!$prefix) {
            throw new \InvalidArgumentException('The service line has no project-number prefix (CRM Settings → Lists → Service lines).');
        }

        $number = Numbering::next('project', Carbon::parse($po->received_date), $prefix);
        $types = (array) (self::meta($p['line'])['project_types'] ?? []);
        $typeId = $types ? (int) reset($types) : null;
        $currencyId = DB::table('currencies')->where('company_id', company()->id)->where('currency_code', $po->currency)->value('id')
            ?: DB::table('currencies')->where('company_id', company()->id)->where('currency_code', 'INR')->value('id');
        $review = DB::table('crm_technical_reviews')->where('opportunity_id', $o->id)->where('status', 'done')->orderByDesc('id')->first();
        $summary = trim(implode("\n\n", array_filter([$o->description ?? null, $review->scope ?? null])));

        $projectId = (int) DB::table('projects')->insertGetId([
            'company_id' => company()->id, 'project_name' => $p['name'], 'project_short_code' => $number,
            'project_summary' => $summary ? nl2br(e($summary)) : null, 'project_admin' => $p['pe_id'], 'start_date' => $p['start_date'],
            'deadline' => null, 'client_id' => $o->client_id, 'project_type_id' => $typeId ?: null, 'completion_percent' => 0,
            'calculate_task_progress' => 'manual', 'project_budget' => (float) $po->value, 'currency_id' => $currencyId,
            'hours_allocated' => $review->man_hours ?? null, 'status' => 'not started', 'public' => 0,
            'added_by' => user()->id, 'last_updated_by' => user()->id, 'hash' => md5(microtime() . $number), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('project_members')->insert(['user_id' => $p['pe_id'], 'project_id' => $projectId, 'hourly_rate' => 0,
            'added_by' => user()->id, 'last_updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);

        DB::table('crm_project_details')->insert([
            'company_id' => company()->id, 'project_id' => $projectId, 'opportunity_id' => $o->id, 'quote_id' => $po->quote_id, 'po_id' => $po->id,
            'service_line' => $p['line'], 'priority' => $p['priority'], 'pe_id' => $p['pe_id'], 'client_pm_contact_id' => $po->contact_id,
            'location' => $o->location ?? null, 'awarded_amount' => (float) $po->value, 'handoff_status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('crm_po_projects')->insert(['po_id' => $po->id, 'project_id' => $projectId, 'created_by' => user()->id, 'created_at' => now()]);
        self::prefill($projectId, $po);
        Handoff::start($projectId);
        Audit::event('po', (int) $po->id, 'project_made', $number . ' · ' . $p['name']);
        Audit::event('opportunity', (int) $o->id, 'project_made', $number);
        Audit::event('account', (int) $o->client_id, 'project_made', $number . ' · ' . $p['name']);

        Notices::send([(int) $p['pe_id']], 'po_project', 'New project ' . $number, $p['name'] . ' - the handoff checklist comes to you for acceptance.',
            route('crm.pos.handoff', $projectId));

        return $projectId;
    }

    /** Let a PO also fund an existing project of the account (one PO, several projects; or a second PO on a project). */
    public static function link(object $po, int $projectId): void
    {
        $project = DB::table('projects')->where('company_id', company()->id)->where('id', $projectId)->whereNull('deleted_at')->first();

        if (!$project || (int) $project->client_id !== (int) $po->client_id) {
            throw new \InvalidArgumentException('Choose a project of the same account.');
        }

        if (DB::table('crm_po_projects')->where('po_id', $po->id)->where('project_id', $projectId)->exists()) {
            throw new \InvalidArgumentException('The PO is already linked to this project.');
        }

        DB::table('crm_po_projects')->insert(['po_id' => $po->id, 'project_id' => $projectId, 'created_by' => user()->id, 'created_at' => now()]);

        // a project that came from outside the CRM gets its CRM side record (the handoff applies only when it has not started yet)
        if (!DB::table('crm_project_details')->where('project_id', $projectId)->exists()) {
            DB::table('crm_project_details')->insert([
                'company_id' => company()->id, 'project_id' => $projectId, 'opportunity_id' => $po->opportunity_id, 'quote_id' => $po->quote_id, 'po_id' => $po->id,
                'pe_id' => $project->project_admin, 'client_pm_contact_id' => $po->contact_id, 'awarded_amount' => (float) $po->value,
                'handoff_status' => $project->status === 'not started' ? 'open' : 'accepted', 'created_at' => now(), 'updated_at' => now(),
            ]);
            self::prefill($projectId, $po);

            if ($project->status === 'not started') {
                Handoff::start($projectId);
            }
        } else {
            DB::table('crm_project_details')->where('project_id', $projectId)->update(['awarded_amount' => DB::raw('COALESCE(awarded_amount, 0) + ' . self::share($po, $projectId)), 'updated_at' => now()]);
        }

        Handoff::syncVerified($projectId);
        Audit::event('po', (int) $po->id, 'project_linked', ($project->project_short_code ?: '#' . $projectId) . ' · ' . $project->project_name);
    }

    /** Currency, software, environment, security and budget from the PO and its opportunity (Project Delivery). */
    private static function prefill(int $projectId, object $po): void
    {
        if (class_exists(\AppModules\CrmDelivery\Services\Prefill::class)) {
            \AppModules\CrmDelivery\Services\Prefill::fromPo($projectId, $po);
        }
    }

    /** The PO's value in the project's currency. */
    private static function share(object $po, int $projectId): float
    {
        return class_exists(\AppModules\CrmDelivery\Services\Prefill::class) ? \AppModules\CrmDelivery\Services\Prefill::value($po, $projectId) : (float) $po->value;
    }

    public static function unlink(object $po, int $projectId): void
    {
        if (DB::table('crm_project_details')->where('project_id', $projectId)->value('po_id') == $po->id) {
            throw new \InvalidArgumentException('The project was made from this PO; it stays linked.');
        }

        DB::table('crm_po_projects')->where('po_id', $po->id)->where('project_id', $projectId)->delete();
        DB::table('crm_project_details')->where('project_id', $projectId)->update(['awarded_amount' => DB::raw('GREATEST(COALESCE(awarded_amount, 0) - ' . self::share($po, $projectId) . ', 0)'), 'updated_at' => now()]);
        Handoff::syncVerified($projectId);
        Audit::event('po', (int) $po->id, 'project_unlinked', (string) DB::table('projects')->where('id', $projectId)->value('project_short_code'));
    }
}
