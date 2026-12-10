<?php

namespace AppModules\CrmEngage\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Support\CrmSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Vendor registration / empanelment with clients (SRS 4.4): one record per registration with an account - its status
 * steps, vendor ID, compliance and certificate expiry, renewal - and a progress entry for every status update, so the
 * whole registration history shows. Reminders (crm:engage-automations): renewal reminder date reached, certificate
 * expiring within the reminder days (default 30), follow-ups due - to the BD owner, in the bell.
 * Access follows the account: view / edit CRM accounts.
 */
class Empanelments
{
    /** status => [label, colour] */
    public const STATUSES = [
        'target' => ['Target identified', '#98a2b3'],
        'documents' => ['Documents in preparation', '#0ba5ec'],
        'submitted' => ['Submitted', '#7a5af8'],
        'under_review' => ['Under review', '#f79009'],
        'vendor_id' => ['Vendor ID received', '#12b76a'],
        'rejected' => ['Rejected', '#f04438'],
        'expired' => ['Expired', '#667085'],
    ];

    public const OPEN = ['target', 'documents', 'submitted', 'under_review'];

    public const TYPES = ['new' => 'New registration', 'renewal' => 'Renewal', 're_registration' => 'Re-registration'];

    public const CATEGORIES = ['GIS', 'IT services', 'Engineering', 'Construction', 'Consultancy'];

    public const COMPLIANCE = ['pending' => 'Pending', 'verified' => 'Verified', 'rejected' => 'Rejected'];

    public const RENEWAL = ['not_due' => 'Not due', 'due' => 'Due', 'in_progress' => 'In progress', 'renewed' => 'Renewed', 'lapsed' => 'Lapsed'];

    public static function query()
    {
        return DB::table('crm_empanelments as e')
            ->join('client_details as cd', 'cd.user_id', '=', 'e.client_id')
            ->leftJoin('users as o', 'o.id', '=', 'e.bd_owner_id')
            ->where('e.company_id', company()->id)->whereNull('e.deleted_at')
            ->select('e.*', 'cd.company_name', 'cd.client_code', 'cd.account_owner_id', 'o.name as owner_name');
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('e.id', $id)->first();
    }

    /** @return array{0: array, 1: array<string, string>} */
    public static function validate(array $in, ?object $current = null): array
    {
        $e = [];
        $s = fn ($k, $len = 191) => ($t = trim((string) ($in[$k] ?? ''))) === '' ? null : mb_substr($t, 0, $len);
        $date = function ($k, bool $required = false) use ($in, &$e) {
            $raw = trim((string) ($in[$k] ?? ''));

            if ($raw === '') {
                if ($required) {
                    $e[$k] = 'Give the date.';
                }

                return null;
            }

            try {
                return Carbon::parse($raw)->toDateString();
            } catch (\Throwable $x) {
                $e[$k] = 'Give a valid date.';

                return null;
            }
        };

        $v = [
            'client_id' => (int) ($in['client_id'] ?? 0) ?: null,
            'registration_type' => $in['registration_type'] ?? '',
            'vendor_categories' => implode(',', array_values(array_intersect(self::CATEGORIES, (array) ($in['vendor_categories'] ?? [])))) ?: null,
            'portal_url' => $s('portal_url', 500), 'reference_no' => $s('reference_no', 100),
            'target_date' => $date('target_date', true),
            'status' => $in['status'] ?? ($current->status ?? 'target'),
            'vendor_code' => $s('vendor_code', 100), 'approved_on' => $date('approved_on'),
            'rejection_reason' => $s('rejection_reason', 500),
            'bd_owner_id' => (int) ($in['bd_owner_id'] ?? 0) ?: null,
            'contact_id' => (int) ($in['contact_id'] ?? 0) ?: null,
            'contact_email' => $s('contact_email'), 'contact_phone' => $s('contact_phone', 30),
            'compliance_status' => $in['compliance_status'] ?? 'pending',
            'certificate_expiry' => $date('certificate_expiry'), 'renewal_due' => $date('renewal_due'), 'renewal_reminder' => $date('renewal_reminder'),
            'renewal_status' => $in['renewal_status'] ?? 'not_due',
            'next_action' => $s('next_action'), 'next_action_date' => $date('next_action_date'),
            'remarks' => $s('remarks', 4000),
        ];

        if (!$v['client_id'] || !DB::table('client_details')->where('company_id', company()->id)->where('user_id', $v['client_id'])->exists()) {
            $e['client_id'] = 'Choose the account.';
        }

        if (!array_key_exists($v['registration_type'], self::TYPES)) {
            $e['registration_type'] = 'Choose the registration type.';
        }

        if (!array_key_exists($v['status'], self::STATUSES)) {
            $e['status'] = 'Choose a status.';
        }

        if (!$v['bd_owner_id'] || !DB::table('users')->where('id', $v['bd_owner_id'])->where('status', 'active')->exists()) {
            $e['bd_owner_id'] = 'Choose the BD owner driving the registration.';
        }

        if ($v['contact_email'] && !filter_var($v['contact_email'], FILTER_VALIDATE_EMAIL)) {
            $e['contact_email'] = 'Give a valid email.';
        }

        if ($v['portal_url'] && !filter_var($v['portal_url'], FILTER_VALIDATE_URL)) {
            $e['portal_url'] = 'Paste the full link (https://...).';
        }

        if (!array_key_exists($v['compliance_status'], self::COMPLIANCE)) {
            $v['compliance_status'] = 'pending';
        }

        if (!array_key_exists($v['renewal_status'], self::RENEWAL)) {
            $v['renewal_status'] = 'not_due';
        }

        // the SRS rules per status
        if (in_array($v['status'], ['submitted', 'under_review', 'vendor_id'], true) && !$v['reference_no']) {
            $e['reference_no'] = 'The application / acknowledgement number is needed once it is submitted.';
        }

        if ($v['status'] === 'vendor_id') {
            if (!$v['vendor_code']) {
                $e['vendor_code'] = 'Give the vendor ID / supplier code received.';
            }

            if (!$v['approved_on']) {
                $e['approved_on'] = 'Give the approval date.';
            }
        }

        if ($v['status'] === 'rejected' && !$v['rejection_reason']) {
            $e['rejection_reason'] = 'Give the rejection reason.';
        }

        if (in_array($v['status'], self::OPEN, true) && !$v['next_action_date']) {
            $e['next_action_date'] = 'Set the next follow-up while the registration is open.';
        }

        if ($v['next_action_date'] && !$v['next_action']) {
            $e['next_action'] = 'Say what the next action is.';
        }

        // the renewal reminder defaults to N days before the renewal is due
        if ($v['renewal_due'] && !$v['renewal_reminder']) {
            $v['renewal_reminder'] = Carbon::parse($v['renewal_due'])->subDays((int) CrmSettings::get('empanelment.reminder_days', 30))->toDateString();
        }

        return [$v, $e];
    }

    public static function save(?object $current, array $v, ?array $progress = null): int
    {
        return DB::transaction(function () use ($current, $v, $progress) {
            if ($current) {
                DB::table('crm_empanelments')->where('id', $current->id)->update($v + ['updated_by' => user()->id, 'updated_at' => now()]);
                $id = (int) $current->id;
                Audit::changes('empanelment', $id, $current, (object) $v, ['status', 'vendor_code', 'bd_owner_id', 'compliance_status', 'certificate_expiry',
                    'renewal_due', 'renewal_status', 'next_action_date']);
            } else {
                $id = (int) DB::table('crm_empanelments')->insertGetId($v + ['company_id' => company()->id, 'created_by' => user()->id,
                    'updated_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);
            }

            // a progress entry whenever the status is set or changes
            if (!$current || $current->status !== $v['status'] || $progress) {
                DB::table('crm_empanelment_progress')->insert([
                    'empanelment_id' => $id, 'status' => $v['status'],
                    'pending_with' => mb_substr(trim((string) ($progress['pending_with'] ?? '')), 0, 100) ?: null,
                    'action_taken' => mb_substr(trim((string) ($progress['action_taken'] ?? '')), 0, 500) ?: ($current ? null : 'Registration added'),
                    'next_action' => $v['next_action'], 'next_action_date' => $v['next_action_date'],
                    'remarks' => mb_substr(trim((string) ($progress['remarks'] ?? '')), 0, 500) ?: null,
                    'created_by' => user()->id, 'created_at' => now(),
                ]);
            }

            return $id;
        });
    }

    public static function progress(int $id): \Illuminate\Support\Collection
    {
        return DB::table('crm_empanelment_progress as p')->leftJoin('users as u', 'u.id', '=', 'p.created_by')
            ->where('p.empanelment_id', $id)->orderByDesc('p.id')->get(['p.*', 'u.name as by_name']);
    }

    /** Certificates expiring within N days, for the register's chips. */
    public static function expiringWithin(int $days)
    {
        return self::query()->whereNotNull('e.certificate_expiry')
            ->whereBetween('e.certificate_expiry', [now()->toDateString(), now()->addDays($days)->toDateString()]);
    }
}
