<?php

namespace AppModules\Crm\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Services\ZohoImport;
use AppModules\Crm\Support\CrmSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;

/** CRM Settings -> Connections (2026-12-17): the Zoho CRM import and the ERP link. Secrets are stored encrypted (the ERP token only as its hash). */
class ConnectionsController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->middleware(function ($request, $next) {
            abort_403(!CrmAccess::canManageSettings());

            return $next($request);
        });
    }

    public function saveZoho(Request $request)
    {
        $dc = array_key_exists((string) $request->zoho_dc, ZohoImport::DCS) ? $request->zoho_dc : 'in';
        $put = ['zoho.dc' => $dc, 'zoho.client' => trim((string) $request->zoho_client)];
        foreach (['zoho_secret' => 'zoho.secret', 'zoho_refresh' => 'zoho.refresh'] as $field => $key) {
            if (trim((string) $request->$field) !== '') {
                $put[$key] = Crypt::encryptString(trim((string) $request->$field));
            }
        }
        if (trim((string) $request->zoho_projects_refresh) !== '') {
            $put['zoho.projects_refresh'] = Crypt::encryptString(trim((string) $request->zoho_projects_refresh));
        }
        $put['zoho.portal'] = preg_replace('/\D/', '', (string) $request->zoho_portal);
        CrmSettings::put($put);

        return Reply::success('Zoho details saved.');
    }

    public function runZoho()
    {
        if (!ZohoImport::ready((int) company()->id)) {
            return response()->json(['status' => 'fail', 'message' => __('Save the Zoho client ID, secret and refresh token first.')], 422);
        }
        try {
            $n = (new ZohoImport((int) company()->id, (int) user()->id))->run(3);
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'fail', 'message' => $e->getMessage()], 422);
        }
        $done = collect($n)->every(fn ($m) => $m['done']);

        return Reply::successWithData(collect($n)->map(fn ($m, $k) => __(':v1: :v2 new', ['v1' => __($k), 'v2' => $m['new']]))->implode(' · ') . '. '
            . ($done ? __('Everything is in.') : __('There is more: press Import again.')), ['redirectUrl' => route('crm.settings.index', ['tab' => 'connections'])]);
    }

    /** Read-only check of one connection: sign in and read one thing. */
    public function check(string $what)
    {
        $cid = (int) company()->id;
        try {
            $msg = match ($what) {
                'zoho' => __('Zoho CRM: signed in as :v1.', ['v1' => (new ZohoImport($cid, (int) user()->id))->check()]),
                'books' => __('Zoho Books: organisation :v1.', ['v1' => (new \AppModules\Crm\Services\ZohoBooks($cid))->check()]),
                'projects' => __('Zoho Projects: :v1.', ['v1' => (new \AppModules\Crm\Services\ZohoProjects($cid, (int) user()->id))->check()]),
                'calendar' => __('Calendar read: :v1 events in your last day.', ['v1' => (new \AppModules\Crm\Services\CalendarSync($cid))->check((string) user()->email)]),
                default => abort(404),
            };
        } catch (RuntimeException|\Illuminate\Contracts\Encryption\DecryptException $e) {
            return response()->json(['status' => 'fail', 'message' => $e->getMessage()], 422);
        }

        return Reply::success($msg);
    }

    public function runProjects()
    {
        if (!\AppModules\Crm\Services\ZohoProjects::ready((int) company()->id)) {
            return response()->json(['status' => 'fail', 'message' => __('Save the Zoho client ID, secret and refresh token first.')], 422);
        }
        try {
            $n = (new \AppModules\Crm\Services\ZohoProjects((int) company()->id, (int) user()->id))->run();
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'fail', 'message' => $e->getMessage()], 422);
        }

        return Reply::successWithData(__(':v1 projects and :v2 tasks brought in.', ['v1' => $n['projects'], 'v2' => $n['tasks']]), ['redirectUrl' => route('crm.settings.index', ['tab' => 'connections'])]);
    }

    public function saveBooks(Request $request)
    {
        $org = preg_replace('/\D/', '', (string) $request->books_org);
        $put = ['books.org' => $org];
        if (trim((string) $request->books_refresh) !== '') {
            $put['books.refresh'] = Crypt::encryptString(trim((string) $request->books_refresh));
        }
        CrmSettings::put($put);
        CrmSettings::put(['books.on' => $request->input('books_on') ? '1' : '0']);
        if (CrmSettings::get('books.on') === '1' && !\AppModules\Crm\Services\ZohoBooks::on((int) company()->id)) {
            CrmSettings::put(['books.on' => '0']);

            return response()->json(['status' => 'fail', 'message' => __('To switch it on, give the organisation ID and the Books refresh token, and save the Zoho client ID and secret above.')], 422);
        }

        return Reply::successWithData('Zoho Books link saved.', ['redirectUrl' => route('crm.settings.index', ['tab' => 'connections'])]);
    }

    public function syncBooks()
    {
        if (!\AppModules\Crm\Services\ZohoBooks::on((int) company()->id)) {
            return response()->json(['status' => 'fail', 'message' => __('Switch the Zoho Books link on first.')], 422);
        }
        $n = (new \AppModules\Crm\Services\ZohoBooks((int) company()->id))->run();
        if ($n['errors']) {
            return response()->json(['status' => 'fail', 'message' => $n['errors'][0]], 422);
        }

        return Reply::successWithData(__('Sent: :v1 customers, :v2 projects, :v3 invoices. Received: :v4 payments, :v5 costs.', ['v1' => $n['customers'], 'v2' => $n['projects'], 'v3' => $n['invoices'], 'v4' => $n['payments'], 'v5' => $n['costs']]),
            ['redirectUrl' => route('crm.settings.index', ['tab' => 'connections'])]);
    }

    public function saveErp(Request $request)
    {
        $url = trim((string) $request->erp_url);
        if ($url !== '' && !preg_match('#^https://\S+$#', $url)) {
            return response()->json(['status' => 'fail', 'message' => __('The ERP address starts with https://'), 'errors' => ['erp_url' => [__('The ERP address starts with https://')]]], 422);
        }
        $put = ['erp.url' => $url, 'erp.out' => $request->input('erp_out') && $url !== '' ? '1' : '0'];
        if (CrmSettings::get('erp.secret', '') === '') {
            $put['erp.secret'] = Crypt::encryptString(Str::random(48));
        }
        CrmSettings::put($put);

        return Reply::successWithData('ERP link saved.', ['redirectUrl' => route('crm.settings.index', ['tab' => 'connections'])]);
    }

    /** New keys: the signing secret and the token the ERP sends with; the token is shown once. */
    public function erpKeys()
    {
        $token = Str::random(48);
        CrmSettings::put(['erp.secret' => Crypt::encryptString(Str::random(48)), 'erp.token' => hash('sha256', $token)]);
        session()->flash('erp_token', $token);

        return Reply::successWithData('New keys made. Copy the token now: it is shown only once.', ['redirectUrl' => route('crm.settings.index', ['tab' => 'connections'])]);
    }
}
