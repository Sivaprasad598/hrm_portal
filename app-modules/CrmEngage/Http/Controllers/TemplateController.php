<?php

namespace AppModules\CrmEngage\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Http\Controllers\CrmBaseController;
use AppModules\Crm\Services\CrmAccess;
use AppModules\Crm\Support\Options;
use AppModules\CrmEngage\Services\Engage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** CRM Settings -> Message templates: the email / WhatsApp texts behind the one-click contact, with {fields}. */
class TemplateController extends CrmBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Message templates';

        $this->middleware(function ($request, $next) {
            abort_403(!CrmAccess::canManageSettings());

            return $next($request);
        });
    }

    public function index()
    {
        $this->templates = DB::table('crm_templates')->where('company_id', company()->id)->orderBy('channel')->orderBy('name')->get();
        $this->lines = Options::pairs('service_line');
        $this->fields = Engage::FIELDS;

        return view('crmengage::templates.index', $this->data);
    }

    public function create(Request $request)
    {
        $this->template = (object) ['id' => null, 'channel' => $request->channel === 'email' ? 'email' : 'whatsapp', 'name' => '', 'service_line' => null,
            'subject' => '', 'body' => '', 'is_active' => 1];

        return $this->form('Add template');
    }

    public function edit(int $template)
    {
        $this->template = $this->row($template);

        return $this->form('Edit template');
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $template)
    {
        return $this->save($request, $this->row($template));
    }

    public function destroy(int $template)
    {
        $this->row($template);
        DB::table('crm_templates')->where('id', $template)->delete();

        return Reply::success('Template removed.');
    }

    protected function form(string $title)
    {
        $this->lines = Options::pairs('service_line');
        $this->fields = Engage::FIELDS;

        return $this->panel('crmengage::templates.form', $title);
    }

    protected function save(Request $request, ?object $row)
    {
        $e = [];
        $v = [
            'channel' => $request->channel === 'email' ? 'email' : 'whatsapp',
            'name' => mb_substr(trim((string) $request->name), 0, 100),
            'service_line' => $request->service_line && Options::valid('service_line', $request->service_line) ? $request->service_line : null,
            'subject' => mb_substr(trim((string) $request->subject), 0, 191) ?: null,
            'body' => trim((string) $request->body),
            'is_active' => $request->boolean('is_active', true) ? 1 : 0,
        ];

        if ($v['name'] === '') {
            $e['name'] = 'Give the template a name.';
        }

        if ($v['body'] === '') {
            $e['body'] = 'Write the message.';
        } elseif (mb_strlen($v['body']) > 4000) {
            $e['body'] = 'Keep it under 4,000 characters.';
        }

        if ($v['channel'] === 'email' && !$v['subject']) {
            $e['subject'] = 'An email needs a subject.';
        }

        $unknown = array_diff(array_merge($this->fieldsIn($v['body']), $this->fieldsIn((string) $v['subject'])), array_keys(Engage::FIELDS));

        if ($unknown) {
            $e['body'] = 'Unknown field(s): {' . implode('}, {', $unknown) . '}. Use the fields listed under the box.';
        }

        if ($e) {
            return $this->fieldErrors($e);
        }

        $row
            ? DB::table('crm_templates')->where('id', $row->id)->update($v + ['updated_at' => now()])
            : DB::table('crm_templates')->insert($v + ['company_id' => company()->id, 'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return Reply::success('Template saved.');
    }

    protected function fieldsIn(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $m);

        return array_unique($m[1]);
    }

    protected function row(int $id): object
    {
        $row = DB::table('crm_templates')->where('company_id', company()->id)->where('id', $id)->first();
        abort_if(!$row, 404);

        return $row;
    }
}
