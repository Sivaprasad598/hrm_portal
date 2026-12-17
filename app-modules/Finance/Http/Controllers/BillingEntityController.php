<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use AppModules\Finance\Services\BillingEntities;
use AppModules\Finance\Services\GstInvoice;
use AppModules\Finance\Services\Receivables;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Finance -> Invoices -> settings -> Billing companies (2026-12-17): add or change a company of the group that raises invoices. */
class BillingEntityController extends AccountBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->middleware(function ($request, $next) {
            abort_403(!Receivables::canUndo() || !BillingEntities::ready());

            return $next($request);
        });
    }

    public function create()
    {
        return $this->form(null);
    }

    public function edit(int $id)
    {
        $e = BillingEntities::find($id);
        abort_if(!$e, 404);

        return $this->form($e);
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $id)
    {
        abort_if(!BillingEntities::find($id), 404);

        return $this->save($request, $id);
    }

    private function form(?object $e)
    {
        $this->entity = $e;
        $this->states = GstInvoice::STATES;
        $this->pageTitle = $e ? 'Billing company' : 'Add a billing company';
        $this->view = 'invoices.billing-entity';
        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view('invoices.billing-entity', $this->data)->render(), 'title' => __($this->pageTitle)]);
        }

        return view('recruitment.page', $this->data);
    }

    private function save(Request $request, ?int $id)
    {
        [$v, $errors] = BillingEntities::validate($request->all(), $id);
        if ($errors) {
            return response()->json(['status' => 'fail', 'message' => reset($errors), 'errors' => array_map(fn ($m) => [$m], $errors)], 422);
        }
        if ($id) {
            DB::table('finance_billing_entities')->where('id', $id)->update($v + ['updated_at' => now()]);
        } else {
            DB::table('finance_billing_entities')->insert($v + ['company_id' => company()->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return Reply::successWithData('Billing company saved.', ['redirectUrl' => route('invoices.index')]);
    }
}
