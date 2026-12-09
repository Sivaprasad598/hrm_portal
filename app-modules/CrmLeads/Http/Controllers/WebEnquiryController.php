<?php

namespace AppModules\CrmLeads\Http\Controllers;

use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Duplicates;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The public side of the website enquiry form (no login): /enquiry/<secret key>. Plain controller - the portal's
 * account controllers expect a signed-in user. Settings: WebFormController. See WebFormController for the rules.
 */
class WebEnquiryController extends Controller
{
    // ----- the public form -----

    public function show(string $key)
    {
        $companyId = $this->companyFor($key);

        return $this->asCompany($companyId, fn () => view('crmleads::webform.form', [
            'key' => $key, 'title' => CrmSettings::get('webform.title', 'Tell us about your project', $companyId),
            'lines' => Options::pairs('service_line'), 'stamp' => Crypt::encryptString((string) time()),
            'company' => DB::table('companies')->where('id', $companyId)->first(['company_name', 'logo']), 'done' => false,
        ]));
    }

    public function submit(Request $request, string $key)
    {
        $companyId = $this->companyFor($key);

        // bots: the hidden field, and a form sent too fast or too late
        $age = null;

        try {
            $age = time() - (int) Crypt::decryptString((string) $request->stamp);
        } catch (\Throwable $e) {
        }

        if (trim((string) $request->website_url) !== '' || $age === null || $age < 3 || $age > 7200) {
            return $this->thanks($companyId, $key);   // look the same to a bot, save nothing
        }

        return $this->asCompany($companyId, function () use ($request, $companyId, $key) {
            $in = [
                'name' => mb_substr(trim((string) $request->name), 0, 150), 'company' => mb_substr(trim((string) $request->company), 0, 191),
                'email' => mb_strtolower(trim((string) $request->email)), 'phone' => mb_substr(trim((string) $request->phone), 0, 30),
                'line' => (string) $request->service_line, 'message' => mb_substr(trim((string) $request->message), 0, 3000),
                'country' => mb_substr(trim((string) $request->country), 0, 120),
            ];
            $errors = [];
            if ($in['name'] === '') { $errors['name'] = 'Your name, please.'; }
            if ($in['company'] === '') { $errors['company'] = 'Your company, please.'; }
            if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) { $errors['email'] = 'A valid email, please.'; }
            if (!array_key_exists($in['line'], Options::pairs('service_line'))) { $errors['service_line'] = 'Choose a service.'; }
            if ($in['message'] === '') { $errors['message'] = 'Tell us a little about the project.'; }

            if ($errors) {
                return view('crmleads::webform.form', ['key' => $key, 'title' => CrmSettings::get('webform.title', 'Tell us about your project', $companyId),
                    'lines' => Options::pairs('service_line'), 'stamp' => Crypt::encryptString((string) (time() - 3)), 'errors_list' => $errors, 'old' => $in,
                    'company' => DB::table('companies')->where('id', $companyId)->first(['company_name', 'logo']), 'done' => false]);
            }

            $this->receive($companyId, $in);

            return $this->thanks($companyId, $key);
        });
    }

    /** The enquiry onto an open lead with that email, or a new lead. */
    protected function receive(int $companyId, array $in): void
    {
        $summary = 'Website enquiry' . ($in['phone'] ? ' · ' . $in['phone'] : '') . ($in['country'] ? ' · ' . $in['country'] : '') . "\n" . $in['message'];
        $existing = DB::table('crm_leads')->where('company_id', $companyId)->whereNull('deleted_at')->whereIn('status', Leads::OPEN)
            ->whereRaw('LOWER(email) = ?', [$in['email']])->first();

        if ($existing) {
            Activities::add('lead', (int) $existing->id, $existing->client_id ? (int) $existing->client_id : null, [
                'type' => Options::valid('activity_type', 'email') ? 'email' : 'note', 'summary' => $summary, 'outcome' => null, 'outcome_note' => null,
                'next_action' => null, 'next_action_date' => null, 'happened_at' => now(), 'contact_ids' => [],
            ]);
            Notices::send([(int) $existing->owner_id], 'lead_web_enquiry', 'New enquiry on ' . $existing->number, $existing->company_name . ': ' . Str::limit($in['message'], 120),
                route('crm.leads.show', $existing->id) . '?tab=activities');

            return;
        }

        $parts = preg_split('/\s+/', $in['name'], 2);
        $owner = (int) (Options::find('service_line', $in['line'])->meta['owner_id'] ?? 0) ?: (int) CrmSettings::get('webform.owner_id', 0, $companyId)
            ?: (Notices::roleHolders('bd_master', $companyId)[0] ?? Notices::roleHolders('admin', $companyId)[0] ?? null);
        $v = [
            'first_name' => count($parts) > 1 ? $parts[0] : null, 'last_name' => count($parts) > 1 ? $parts[1] : $parts[0],
            'email' => $in['email'], 'mobile' => $in['phone'] ?: null, 'company_name' => $in['company'], 'service_line' => $in['line'],
            'source' => Options::valid('lead_source', 'website_enquiry') ? 'website_enquiry' : (Options::of('lead_source')->first()->value ?? 'other'),
            'owner_id' => $owner, 'sdr_id' => null, 'description' => $in['message'] . ($in['country'] ? "\nCountry: " . $in['country'] : ''),
            'next_action' => 'Reply to the website enquiry', 'next_action_date' => now(company()->timezone)->addWeekday()->toDateString(),
        ];
        $dup = Duplicates::check($v);
        $id = Leads::save(null, $v, [], $dup['account']->user_id ?? null, $dup['warnings'] ? 'Website enquiry: ' . implode(' ', $dup['warnings']) : null);
        Activities::add('lead', $id, $dup['account']->user_id ?? null, ['type' => Options::valid('activity_type', 'email') ? 'email' : 'note',
            'summary' => $summary, 'outcome' => null, 'outcome_note' => null, 'next_action' => null, 'next_action_date' => null, 'happened_at' => now(), 'contact_ids' => []]);
        $lead = DB::table('crm_leads')->find($id);
        Notices::send([$owner], 'lead_web_enquiry', 'New web enquiry: ' . $lead->number, $in['company'] . ' - ' . Str::limit($in['message'], 120), route('crm.leads.show', $id));
    }

    protected function thanks(int $companyId, string $key)
    {
        return $this->asCompany($companyId, fn () => view('crmleads::webform.form', ['key' => $key, 'done' => true,
            'title' => CrmSettings::get('webform.title', '', $companyId), 'lines' => [], 'stamp' => '',
            'company' => DB::table('companies')->where('id', $companyId)->first(['company_name', 'logo'])]));
    }

    protected function companyFor(string $key): int
    {
        $row = DB::table('crm_settings')->where('key', 'webform.key')->where('value', $key)->first(['company_id']);
        abort_if(!$row || CrmSettings::get('webform.enabled', '0', (int) $row->company_id) !== '1', 404);

        return (int) $row->company_id;
    }

    /** Run with that company as the current one (no one is logged in here), then let it go. */
    protected function asCompany(int $companyId, callable $fn)
    {
        $had = session()->has('company');
        session(['company' => \App\Models\Company::find($companyId)]);

        try {
            return $fn();
        } finally {
            if (!$had) {
                session()->forget('company');
            }
        }
    }
}
