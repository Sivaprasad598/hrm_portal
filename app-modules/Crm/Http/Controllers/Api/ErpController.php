<?php

namespace AppModules\Crm\Http\Controllers\Api;

use AppModules\Crm\Services\ErpLink;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** What the ERP sends in (ErpLink): payments received and project costs. Bearer token from CRM Settings -> General. JSON, English. */
class ErpController extends Controller
{
    public function payment(Request $request)
    {
        return $this->take($request, 'payment', fn ($cid) => ['receipt' => ErpLink::payment($cid, $request->all())], (string) $request->input('invoice_number'));
    }

    public function cost(Request $request)
    {
        return $this->take($request, 'cost', fn ($cid) => ['expense_id' => ErpLink::cost($cid, $request->all())], (string) $request->input('project_number'));
    }

    private function take(Request $request, string $event, callable $fn, string $ref)
    {
        $cid = ErpLink::companyOf($request->bearerToken());
        if (!$cid) {
            return response()->json(['ok' => false, 'error' => 'Not allowed: check the bearer token.'], 401);
        }
        try {
            $out = $fn($cid);
            DB::table('crm_erp_log')->insert(['company_id' => $cid, 'direction' => 'in', 'event' => $event, 'ref' => mb_substr($ref, 0, 120), 'ok' => true, 'created_at' => now()]);

            return response()->json(['ok' => true] + $out);
        } catch (RuntimeException $e) {
            DB::table('crm_erp_log')->insert(['company_id' => $cid, 'direction' => 'in', 'event' => $event, 'ref' => mb_substr($ref, 0, 120), 'ok' => false, 'note' => $e->getMessage(), 'created_at' => now()]);

            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
    }
}
