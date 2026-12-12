<?php

namespace AppModules\WhatsappLeads\Http\Controllers;

use App\Helper\Reply;
use App\Models\AiSetting;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Support\Options;
use AppModules\CrmLeads\Services\LeadAccess;
use AppModules\WhatsappLeads\Services\CardLeads;
use AppModules\WhatsappLeads\Services\CardReader;
use AppModules\WhatsappLeads\Services\WaApi;
use AppModules\WhatsappLeads\Services\WaConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sales -> WhatsApp Leads: the cards received on the company's WhatsApp number and what became of each, the
 * connection settings (side panel), and "Try a sample" - a made-up message run through the same steps, so the
 * whole path can be seen before Meta is set up. Sales Managers (manage_crm_settings = all) and admin.
 */
class WhatsappController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'WhatsApp Leads';

        $this->middleware(function ($request, $next) {
            abort_403(!(user()->permission('manage_crm_settings') === 'all' || LeadAccess::isManager()));

            return $next($request);
        });
    }

    private function config(): WaConfig
    {
        return WaConfig::forCompany((int) company()->id);
    }

    public function index(Request $request)
    {
        $status = array_key_exists((string) $request->status, CardLeads::STATUSES) ? (string) $request->status : null;
        $search = trim((string) $request->search);
        $base = DB::table('whatsapp_messages as m')->where('m.company_id', company()->id);

        $messages = (clone $base)->leftJoin('users as u', 'u.id', '=', 'm.user_id')->leftJoin('crm_leads as l', 'l.id', '=', 'm.lead_id')
            ->when($status, fn ($q) => $q->where('m.status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('m.from_number', 'like', "%$search%")->orWhere('u.name', 'like', "%$search%")
                ->orWhere('l.company_name', 'like', "%$search%")->orWhere('l.number', 'like', "%$search%")))
            ->orderByDesc('m.id')
            ->select(['m.*', 'u.name as employee', 'l.number as lead_number', 'l.company_name as lead_company', 'l.first_name as lead_first', 'l.last_name as lead_last'])
            ->paginate((int) $request->get('per_page', 20))->withQueryString();

        $this->messages = $messages;
        $this->status = $status;
        $this->counts = (clone $base)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all();
        $this->total = array_sum($this->counts);
        $this->samples = (clone $base)->where('m.is_sample', 1)->count();
        $this->wa = $this->config();
        $this->ai = AiSetting::forCompany(company()->id);
        $this->filtering = $search !== '';

        return view('whatsappleads::index', $this->data);
    }

    // ----- settings (side panel) -----

    public function settings()
    {
        $this->wa = $this->config();
        $this->lines = Options::pairs('service_line');
        $this->ai = AiSetting::forCompany(company()->id);

        return $this->panel('whatsappleads::settings', 'WhatsApp connection');
    }

    public function saveSettings(Request $request)
    {
        $wa = $this->config();
        $twilio = $request->provider === 'twilio';
        $values = [
            'enabled' => $request->boolean('enabled') ? 1 : 0,
            'provider' => $twilio ? 'twilio' : 'meta',
            'twilio_account_sid' => preg_match('/^AC[0-9a-fA-F]{32}$/', trim((string) $request->twilio_account_sid)) ? trim((string) $request->twilio_account_sid) : null,
            'twilio_auth_token' => trim((string) $request->twilio_auth_token),
            'twilio_number' => ($n = preg_replace('/\D/', '', (string) $request->twilio_number)) ? '+' . mb_substr($n, 0, 20) : null,
            'twilio_api_key' => trim((string) $request->twilio_api_key) ?: null,
            'twilio_api_secret' => trim((string) $request->twilio_api_secret),
            'twilio_messaging_service' => trim((string) $request->twilio_messaging_service) ?: null,
            'public_url' => rtrim(trim((string) $request->public_url), '/') ?: null,
            'phone_number_id' => mb_substr(preg_replace('/\D/', '', (string) $request->phone_number_id), 0, 60) ?: null,
            'business_account_id' => mb_substr(preg_replace('/\D/', '', (string) $request->business_account_id), 0, 60) ?: null,
            'display_number' => mb_substr(trim((string) $request->display_number), 0, 30) ?: null,
            'access_token' => trim((string) $request->access_token),
            'app_secret' => trim((string) $request->app_secret),
            'api_version' => preg_match('/^v\d{1,2}\.\d$/', (string) $request->api_version) ? (string) $request->api_version : 'v21.0',
            'service_line' => Options::valid('service_line', (string) $request->service_line) ? (string) $request->service_line : null,
            'reply_enabled' => $request->boolean('reply_enabled') ? 1 : 0,
        ];

        if ($request->boolean('new_key')) {
            $values['webhook_key'] = Str::random(32);
        }

        if ($request->boolean('new_verify')) {
            $values['verify_token'] = Str::random(24);
        }

        // switching on needs everything Meta's calls are checked with
        $errors = [];

        if ($values['twilio_api_key'] && !preg_match('/^SK[0-9a-fA-F]{32}$/', $values['twilio_api_key'])) {
            $errors['twilio_api_key'] = 'The API key SID starts with SK and has 34 characters (Twilio console -> Account -> API keys).';
        }
        if ($values['twilio_api_key'] && $values['twilio_api_secret'] === '' && !($wa->row->twilio_api_key && $wa->twilioApiSecret())) {
            $errors['twilio_api_secret'] = 'Give the API key\'s secret (shown once, when the key is made).';
        }
        if ($values['twilio_messaging_service'] && !preg_match('/^MG[0-9a-fA-F]{32}$/', $values['twilio_messaging_service'])) {
            $errors['twilio_messaging_service'] = 'The Messaging Service SID starts with MG and has 34 characters.';
        }
        if ($values['public_url'] && (!filter_var($values['public_url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $values['public_url']) || parse_url($values['public_url'], PHP_URL_QUERY))) {
            $errors['public_url'] = 'Give the address the portal opens at, for example https://hrm.yourcompany.com';
        }

        if (trim((string) $request->twilio_account_sid) !== '' && !$values['twilio_account_sid']) {
            $errors['twilio_account_sid'] = 'The account SID starts with AC and has 34 characters (Twilio console -> Account info).';
        }

        if ($values['enabled'] && $twilio) {
            if (!$values['twilio_account_sid'] && !isset($errors['twilio_account_sid'])) { $errors['twilio_account_sid'] = 'Give the account SID (Twilio console -> Account info).'; }
            if ($values['twilio_auth_token'] === '' && !$wa->hasTwilioToken()) { $errors['twilio_auth_token'] = 'Give the auth token (Twilio console -> Account info).'; }
            if (!$values['twilio_number'] && !$values['twilio_messaging_service']) { $errors['twilio_number'] = 'Give the WhatsApp number Twilio sends from (the sandbox: +1 415 523 8886).'; }
        } elseif ($values['enabled']) {
            if (!$values['phone_number_id']) { $errors['phone_number_id'] = 'Give the phone number ID (Meta app -> WhatsApp -> API setup).'; }
            if ($values['access_token'] === '' && !$wa->hasToken()) { $errors['access_token'] = 'Give the access token.'; }
            if ($values['app_secret'] === '' && !$wa->hasAppSecret()) { $errors['app_secret'] = 'Give the app secret (Meta app -> App settings -> Basic).'; }
        }

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        $wa->save($values);

        return Reply::success(isset($values['webhook_key'])
            ? ($twilio ? __t('Saved. The webhook has a new address: update it in the Twilio console.') : __t('Saved. The webhook has a new address: update it in the Meta app.'))
            : __('Saved.'));
    }

    /** One read-only call to WhatsApp with the saved token and number id (the button says so). */
    public function check()
    {
        try {
            $shows = WaApi::for($this->config())->check();
        } catch (\Throwable $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::success('Connected: ' . $shows);
    }

    /**
     * A real WhatsApp message through the saved connection, to a number given on the panel (the button says so).
     * On the Twilio sandbox the number must have sent "join <code>" first.
     */
    public function testMessage(Request $request)
    {
        $to = preg_replace('/\D/', '', (string) $request->to);

        if (strlen($to) < 10) {
            return $this->fieldErrors(['to' => 'Give the WhatsApp number with its country code, for example 91 98765 43210.']);
        }

        if (strlen($to) === 10) {
            $to = '91' . $to;   // an Indian mobile without its code
        }

        $config = $this->config();

        if (!$config->canSend()) {
            return Reply::error(__t('Save the connection first.'));
        }

        try {
            WaApi::for($config)->sendText($to, 'Test from ' . company()->company_name . ' HRM portal: the WhatsApp connection works. Send a business card photo here to add a lead.');
        } catch (\Throwable $e) {
            return Reply::error($e->getMessage());
        }

        return Reply::success(__t('Test message sent to') . ' +' . $to . '.');
    }

    // ----- try a sample -----

    public function sample()
    {
        $this->staffList = $this->staff();
        $this->me = user();
        $this->ai = AiSetting::forCompany(company()->id);

        return $this->panel('whatsappleads::sample', 'Try a sample');
    }

    /**
     * A made-up webhook message from an employee's number, through the same steps as a real one: the employee is
     * matched by mobile number, the card read (the sample reading, or the AI when asked), the lead made.
     * Nothing is sent on WhatsApp. The lead is real; "Remove samples" takes sample leads away again.
     */
    public function runSample(Request $request)
    {
        $kind = in_array($request->kind, ['card', 'contact', 'text', 'stranger'], true) ? $request->kind : 'card';
        $employee = DB::table('users')->where('company_id', company()->id)->where('status', 'active')->where('id', (int) $request->user_id)->first();

        if ($kind !== 'stranger' && (!$employee || !$employee->mobile)) {
            return $this->fieldErrors(['user_id' => 'Choose an employee who has a mobile number in their profile.']);
        }

        $upload = null;

        if ($kind === 'card' && $request->hasFile('card')) {
            $file = $request->file('card');

            if (!$file->isValid() || !in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true) || $file->getSize() > 10 * 1024 * 1024) {
                return $this->fieldErrors(['card' => 'A photo (jpg, png, webp) or a PDF, up to 10 MB.']);
            }

            $upload = [file_get_contents($file->getRealPath()), $file->getMimeType() ?: 'image/jpeg'];
        }

        $useAi = $kind === 'card' && $upload && $request->boolean('use_ai');
        $from = $kind === 'stranger' ? '91' . random_int(6000000000, 6999999999)
            : ((string) ($employee->country_phonecode ?: '91')) . substr(preg_replace('/\D/', '', $employee->mobile), -10);
        $id = 'sample.' . Str::random(24);
        $message = ['from' => $from, 'id' => $id, 'timestamp' => (string) time()];
        $message += match ($kind) {
            'contact' => ['type' => 'contacts', 'contacts' => [[
                'name' => ['formatted_name' => 'Anitha Rao (sample)', 'first_name' => 'Anitha', 'last_name' => 'Rao (sample)'],
                'org' => ['company' => 'Sample Survey Consultants', 'title' => 'Procurement Manager'],
                'phones' => [['phone' => '+91 90000 54321', 'type' => 'CELL'], ['phone' => '+91 80 4123 4567', 'type' => 'WORK']],
                'emails' => [['email' => 'anitha.rao@sample-survey.example', 'type' => 'WORK']],
                'urls' => [['url' => 'https://sample-survey.example']],
                'addresses' => [['city' => 'Bengaluru', 'state' => 'Karnataka', 'country' => 'India', 'type' => 'WORK']],
            ]]],
            'text' => ['type' => 'text', 'text' => ['body' => 'Hi']],
            default => ['type' => 'image', 'image' => ['id' => 'sample-media', 'mime_type' => $upload[1] ?? 'image/jpeg', 'caption' => trim((string) $request->caption) ?: 'Met at the site visit (sample)']],
        };
        $payload = ['object' => 'whatsapp_business_account', 'entry' => [['id' => 'sample', 'changes' => [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => 'sample'],
            'contacts' => [['wa_id' => $from, 'profile' => ['name' => $kind === 'stranger' ? 'Unknown sender' : $employee->name]]],
            'messages' => [$message],
        ]]]]]];

        $config = $this->config();
        $vcard = null;

        if ($config->isTwilio()) {
            // the same message as Twilio sends it (form fields; a shared contact is a vCard file)
            $fields = ['MessageSid' => 'SMsample' . Str::random(24), 'AccountSid' => 'sample', 'From' => 'whatsapp:+' . $from,
                'To' => 'whatsapp:' . ($config->row->twilio_number ?: '+14155238886'), 'WaId' => $from,
                'ProfileName' => $kind === 'stranger' ? 'Unknown sender' : $employee->name, 'NumMedia' => '0', 'Body' => ''];
            if ($kind === 'contact') {
                $vcard = "BEGIN:VCARD\r\nVERSION:3.0\r\nN:Rao (sample);Anitha;;;\r\nFN:Anitha Rao (sample)\r\nORG:Sample Survey Consultants\r\n"
                    . "TITLE:Procurement Manager\r\nTEL;TYPE=CELL:+91 90000 54321\r\nTEL;TYPE=WORK:+91 80 4123 4567\r\n"
                    . "EMAIL;TYPE=WORK:anitha.rao@sample-survey.example\r\nURL:https://sample-survey.example\r\nADR;TYPE=WORK:;;;Bengaluru;Karnataka;;India\r\nEND:VCARD\r\n";
                $fields = ['NumMedia' => '1', 'MediaUrl0' => 'https://api.twilio.com/sample/contact.vcf', 'MediaContentType0' => 'text/vcard'] + $fields;
            } elseif ($kind === 'text') {
                $fields['Body'] = 'Hi';
            } else {   // a card photo (also from the stranger)
                $fields = ['NumMedia' => '1', 'MediaUrl0' => 'https://api.twilio.com/sample/card', 'MediaContentType0' => $upload[1] ?? 'image/jpeg',
                    'Body' => trim((string) $request->caption) ?: 'Met at the site visit (sample)'] + $fields;
            }
            $ids = CardLeads::receiveTwilio($config, $fields, true);
        } else {
            $ids = CardLeads::receive($config, $payload, true);
        }

        if ($vcard !== null) {
            $upload = [$vcard, 'text/vcard'];
        }

        $row = CardLeads::process($ids[0], $useAi || $vcard !== null ? null : CardReader::sample(), $upload);

        return Reply::successWithData(CardLeads::STATUSES[$row->status][0] . ($row->note ? ': ' . $row->note : '.'), ['result' => $row->status, 'lead_id' => $row->lead_id]);
    }

    /** Sample messages go, and the leads they made (soft delete, like deleting a lead). */
    public function removeSamples()
    {
        $rows = DB::table('whatsapp_messages')->where('company_id', company()->id)->where('is_sample', 1);
        $leadIds = (clone $rows)->where('status', 'lead_created')->whereNotNull('lead_id')->pluck('lead_id');
        DB::table('crm_leads')->where('company_id', company()->id)->whereIn('id', $leadIds)->update(['deleted_at' => now()]);
        $n = (clone $rows)->delete();

        return Reply::success($n . ' sample message(s) and ' . $leadIds->count() . ' sample lead(s) removed.');
    }

    // ----- one message (side panel) -----

    public function show(int $id)
    {
        $this->m = DB::table('whatsapp_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->leftJoin('crm_leads as l', 'l.id', '=', 'm.lead_id')
            ->where('m.company_id', company()->id)->where('m.id', $id)
            ->first(['m.*', 'u.name as employee', 'l.number as lead_number', 'l.company_name as lead_company']);
        abort_if(!$this->m, 404);

        return $this->panel('whatsappleads::message', 'WhatsApp message');
    }

    /** Read the message again (after fixing AI Settings, or the employee's mobile number). */
    public function retry(int $id)
    {
        $m = DB::table('whatsapp_messages')->where('company_id', company()->id)->where('id', $id)->first();
        abort_if(!$m, 404);

        if (in_array($m->status, ['lead_created', 'duplicate'], true)) {
            return Reply::error('This message is already done.');
        }

        $row = CardLeads::process($m->id, $m->is_sample ? CardReader::sample() : null,
            $m->file_path && \AppModules\Crm\Services\Files::disk()->exists($m->file_path) ? [\AppModules\Crm\Services\Files::disk()->get($m->file_path), (string) $m->mime] : null, true);

        return Reply::success(CardLeads::STATUSES[$row->status][0] . ($row->note ? ': ' . $row->note : '.'));
    }

    /** The card as received (private file, shown through the app). */
    public function file(int $id)
    {
        $m = DB::table('whatsapp_messages')->where('company_id', company()->id)->where('id', $id)->first();
        abort_if(!$m || !$m->file_path || !\AppModules\Crm\Services\Files::disk()->exists($m->file_path), 404);

        return response(\AppModules\Crm\Services\Files::disk()->get($m->file_path), 200, ['Content-Type' => $m->mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="card-' . $m->id . '.' . pathinfo($m->file_path, PATHINFO_EXTENSION) . '"']);
    }
}
