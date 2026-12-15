<?php

namespace AppModules\Finance\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use AppModules\Finance\Services\BillReader;
use AppModules\Finance\Services\Expenses;
use AppModules\Finance\Services\GstInvoice;
use AppModules\Finance\Services\InvoicePo;
use AppModules\Finance\Services\Items;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * What fills the Finance forms: the saved items / services (Finance -> Invoices -> Items, a side panel), a PO's lines for an
 * invoice, and the AI reading of a bill for an expense. Items and POs: whoever may use Invoices. Bills: Finance and employees.
 */
class ItemController extends AccountBaseController
{
    public function index()
    {
        $this->finance();
        $this->pageTitle = 'Items and services';
        $this->items = Items::all();
        $this->view = 'finance-items.index';

        if (request()->ajax()) {
            return Reply::dataOnly(['status' => 'success', 'html' => view('finance-items.index', $this->data)->render(), 'title' => __('Items and services')]);
        }

        return view('recruitment.page', $this->data);
    }

    /** The dropdown's list, fresh. */
    public function choices()
    {
        $this->finance();

        return Reply::dataOnly(['status' => 'success', 'items' => Items::choices()]);
    }

    public function save(Request $request)
    {
        $this->finance();
        $id = (int) $request->id ?: null;
        abort_if($id && !Items::find($id), 404);
        [$v, $problems] = Items::validate($request->all(), $id);
        if ($problems) {
            $this->fail(implode(' ', $problems));
        }
        $id = Items::save($v, $id);

        return Reply::successWithData('Item saved.', ['item' => Items::shape(Items::find($id))]);
    }

    /** Off the dropdown, or back on it. */
    public function toggle(int $id)
    {
        $this->finance();
        $item = Items::find($id);
        abort_if(!$item, 404);
        DB::table('finance_items')->where('id', $id)->update(['is_active' => $item->is_active ? 0 : 1, 'updated_by' => user()->id, 'updated_at' => now()]);

        return Reply::success($item->is_active ? 'Hidden from the list. Old invoices keep it.' : 'Back on the list.');
    }

    public function destroy(int $id)
    {
        $this->finance();
        $item = Items::all()->firstWhere('id', $id);
        abort_if(!$item, 404);
        if ($item->used) {
            $this->fail('Invoices or POs use this item; hide it instead.');
        }
        DB::table('finance_items')->where('id', $id)->delete();

        return Reply::success('Item deleted.');
    }

    /** A PO for the invoice form: its worth, what is billed, its lines with what is left. */
    public function po(Request $request, int $po)
    {
        $this->finance();
        $d = InvoicePo::details($po, (int) $request->invoice ?: null);
        abort_if(!$d, 404);

        return Reply::dataOnly(['status' => 'success', 'po' => $d]);
    }

    /** A photo or PDF of a bill -> the expense form's fields. */
    public function readBill(Request $request)
    {
        abort_403(!Expenses::isFinance() && !in_array('employee', user_roles() ?: [], true));

        try {
            if ($why = BillReader::why()) {
                throw new RuntimeException($why);
            }
            $file = \AppModules\CrmAi\Services\Ai::upload($request->file('file'))['file'];
            if (!$file) {
                throw new RuntimeException('Choose a photo or PDF of the bill.');
            }
            $r = BillReader::read($file, $request->kind === 'claim' || !Expenses::isFinance());
        } catch (RuntimeException $e) {
            return response()->json(['status' => 'fail', 'message' => $e->getMessage(), 'errors' => []], 422);
        }

        return Reply::dataOnly(['status' => 'success', 'fields' => (object) $r['fields'], 'note' => $r['note'],
            'message' => $r['fields'] ? __('Filled by AI - check the highlighted fields.') : __('Nothing to fill was found.')]);
    }

    private function finance(): void
    {
        abort_403(!GstInvoice::canUse());
    }

    private function fail(string $message): never
    {
        abort(response()->json(['status' => 'fail', 'message' => $message, 'errors' => []], 422));
    }
}
