<?php

namespace AppModules\CrmLeads\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Notices;
use AppModules\Crm\Support\CrmSettings;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\Duplicates;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\CrmLeads\Services\Leads;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The website enquiry form (after the leads branch's lead custom form): a public page at /enquiry/<secret key> that
 * the company website links to or shows in an iframe. A submission becomes a New lead (source "Website enquiry") for
 * the service line's default owner, else the form's owner, else a Sales Manager - who is told in the bell. The same
 * email on an open lead adds the enquiry to that lead instead. Off until a Sales Manager switches it on.
 * Bots: a hidden field people never fill, and a signed time stamp (sent faster than 3 s, or older than 2 h, is dropped).
 */
class WebFormController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            if (in_array($request->route()?->getName(), ['crm.leads.webform', 'crm.leads.webform.save'], true)) {
                abort_403(!LeadAccess::isManager());
            }

            return $next($request);
        })->only(['settings', 'saveSettings']);
    }

    // ----- the settings panel (Sales Manager / admin) -----

    public function settings()
    {
        $this->settings = CrmSettings::all();
        $this->url = route('crm.enquiry.show', CrmSettings::get('webform.key', ''));
        $this->owners = $this->staff();

        return $this->panel('crmleads::webform.settings', 'Website enquiry form');
    }

    public function saveSettings(Request $request)
    {
        $owner = (int) $request->owner_id;

        if ($owner && !DB::table('users')->where('id', $owner)->where('status', 'active')->exists()) {
            return $this->fieldErrors(['owner_id' => 'Choose an active user.']);
        }

        $values = ['webform.enabled' => $request->boolean('enabled') ? '1' : '0', 'webform.owner_id' => $owner ?: '',
            'webform.title' => mb_substr(trim((string) $request->title), 0, 120) ?: 'Tell us about your project'];

        // the automatic thank-you (CRM engage); off unless switched on here
        if ($request->has('ack_subject') || $request->has('ack_body')) {
            $values['webform.ack_enabled'] = $request->boolean('ack_enabled') ? '1' : '0';
            $values['webform.ack_subject'] = mb_substr(trim((string) $request->ack_subject), 0, 191) ?: 'Thank you for your enquiry';
            $values['webform.ack_body'] = mb_substr(trim((string) $request->ack_body), 0, 4000);

            if ($values['webform.ack_enabled'] === '1' && $values['webform.ack_body'] === '') {
                return $this->fieldErrors(['ack_body' => 'Write the thank-you message, or switch the email off.']);
            }
        }

        if ($request->boolean('new_key')) {
            $values['webform.key'] = Str::random(32);
        }

        CrmSettings::put($values);

        return Reply::success($request->boolean('new_key') ? 'Saved. The form has a new link: update it on the website.' : 'Saved.');
    }
}
