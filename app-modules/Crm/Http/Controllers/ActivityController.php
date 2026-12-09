<?php

namespace AppModules\Crm\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Services\Activities;
use AppModules\Crm\Services\Subjects;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Log / remove an activity on any CRM record (account now; leads, opportunities ... as they are added). */
class ActivityController extends CrmBaseController
{
    public function store(Request $request)
    {
        [$handler, $record] = Subjects::resolve((string) $request->subject_type, (int) $request->subject_id, true);
        [$values, $errors] = Activities::validate($request->all());

        if ($errors) {
            return $this->fieldErrors($errors);
        }

        Activities::add((string) $request->subject_type, (int) $request->subject_id, $handler->clientId($record), $values);

        return Reply::success('Activity logged.');
    }

    public function destroy(int $activity)
    {
        $row = DB::table('crm_activities')->where('company_id', company()->id)->where('id', $activity)->whereNull('deleted_at')->first();
        abort_if(!$row, 404);
        Subjects::resolve($row->subject_type, (int) $row->subject_id, true);
        abort_403(!Activities::canRemove($row));

        DB::table('crm_activities')->where('id', $row->id)->update(['deleted_at' => now()]);

        return Reply::success('Activity removed.');
    }
}
