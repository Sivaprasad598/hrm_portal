<?php

namespace AppModules\CrmDelivery\Services;

use AppModules\Crm\Services\Audit;
use AppModules\Crm\Services\Notices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * What a completed project starts (SRS 5.15, 5.17): Finance is told to invoice, the client's feedback is asked for (a page
 * with a private link), and the account owner gets an account review. A bad rating puts the account At risk (4.6).
 */
class Completion
{
    public static function done(object $p): void
    {
        $name = $p->project_short_code ?: $p->project_name;
        $told = Prompts::milestones($p, ['completion', 'ifc', 'ifa', 'submission'], 'the project is completed');
        $left = round(Delivery::contractValue($p) * Delivery::rate($p) - \AppModules\Finance\Services\ProjectShares::money((int) $p->id)['before_tax'], 2);

        if (!$told && $left > 1) {
            Notices::send(Prompts::finance((int) $p->company_id), 'project_invoice', 'Completed, to invoice: ' . $name, $p->project_name . ' - ₹' . \AppModules\Crm\Support\Money::num($left, 2) . ' is not invoiced yet.',
                route('invoices.create', $p->po_id ? ['po' => $p->po_id] : ['project' => $p->id]));
        }

        self::feedbackFor((int) $p->id);
        $owner = (int) $p->account_owner_id ?: (int) $p->pe_id;
        $review = now(company()->timezone)->addDays(7)->toDateString();

        if ($p->client_id && Schema::hasColumn('client_details', 'next_review_date')) {
            DB::table('client_details')->where('user_id', $p->client_id)->where(fn ($q) => $q->whereNull('next_review_date')->orWhere('next_review_date', '>', $review)
                ->orWhere('next_review_date', '<', Delivery::today()))->update(['next_review_date' => $review]);
        }

        Notices::send([$owner], 'project_completed', 'Completed: ' . $name, $p->project_name . ' - send the client the feedback link and plan the account review (by '
            . \Carbon\Carbon::parse($review)->format('d M') . ').', route('crm.delivery.show', $p->id) . '?tab=feedback');
    }

    public static function feedbackFor(int $projectId): object
    {
        $row = DB::table('crm_project_feedback')->where('project_id', $projectId)->first();
        if (!$row) {
            DB::table('crm_project_feedback')->insertOrIgnore(['company_id' => company()->id, 'project_id' => $projectId, 'token' => Str::random(48), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('crm_project_feedback')->where('project_id', $projectId)->first();
        }

        return $row;
    }

    /** @return array<string, string> errors */
    public static function rate(object $p, object $f, array $in, bool $byClient): array
    {
        $rating = (int) ($in['rating'] ?? 0);
        $name = mb_substr(trim((string) ($in['given_by'] ?? '')), 0, 120);
        $comments = mb_substr(trim((string) ($in['comments'] ?? '')), 0, 3000);
        $e = [];
        if ($rating < 1 || $rating > 5) {
            $e['rating'] = 'Choose a rating from 1 to 5.';
        }
        if ($name === '') {
            $e['given_by'] = $byClient ? 'Your name, please.' : 'Who at the client gave it?';
        }
        if ($f->rating && $byClient) {
            $e['rating'] = 'Thank you, we have your feedback already.';
        }
        if ($e) {
            return $e;
        }

        DB::transaction(function () use ($p, $f, $rating, $name, $comments, $byClient) {
            DB::table('crm_project_feedback')->where('id', $f->id)->update(['rating' => $rating, 'comments' => $comments ?: null, 'given_by' => $name, 'given_at' => now(),
                'recorded_by' => $byClient ? null : user()->id, 'updated_at' => now()]);
            Audit::event('project', (int) $p->id, 'Client feedback', $rating . ' / 5 · ' . $name);
            $people = array_filter([(int) $p->account_owner_id, (int) $p->pe_id]);

            if ($rating <= 2) {
                $people = array_merge($people, Notices::roleHolders('bd_master', (int) $p->company_id));
                $now = DB::table('client_details')->where('user_id', $p->client_id)->value('lifecycle_status');
                if (in_array($now, ['active', 'reactivated'], true)) {
                    DB::table('client_details')->where('user_id', $p->client_id)->update(['lifecycle_status' => 'at_risk', 'updated_at' => now()]);
                    Audit::changes('account', (int) $p->client_id, ['lifecycle_status' => $now], ['lifecycle_status' => 'at_risk'], ['lifecycle_status'],
                        'Bad feedback on ' . ($p->project_short_code ?: $p->project_name) . ' (' . $rating . ' / 5)');
                }
            }

            Notices::send(array_diff($people, [(int) (user()->id ?? 0)]), 'project_feedback', 'Feedback ' . $rating . '/5: ' . ($p->client_name ?: $p->project_name),
                $name . ($comments ? ' - ' . mb_substr($comments, 0, 140) : ''), route('crm.delivery.show', $p->id) . '?tab=feedback');
        });

        return [];
    }
}
