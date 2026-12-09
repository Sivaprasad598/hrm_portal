<?php

namespace AppModules\Crm\Http\Controllers;

use App\Helper\Reply;
use AppModules\Crm\Services\Files;
use AppModules\Crm\Services\Subjects;
use Illuminate\Http\Request;

/** Upload / download / remove a document on any CRM record. */
class FileController extends CrmBaseController
{
    public function store(Request $request)
    {
        Subjects::resolve((string) $request->subject_type, (int) $request->subject_id, true);

        if ($problem = Files::problem($request->file('file'), $request->category)) {
            return $this->fieldErrors([$request->file('file') ? 'category' : 'file' => $problem]);
        }

        Files::store((string) $request->subject_type, (int) $request->subject_id, $request->file('file'), (string) $request->category);

        return Reply::success('File uploaded.');
    }

    public function download(int $file)
    {
        $row = Files::find($file);
        abort_if(!$row, 404);
        Subjects::resolve($row->subject_type, (int) $row->subject_id, false);

        return Files::download($row);
    }

    public function destroy(int $file)
    {
        $row = Files::find($file);
        abort_if(!$row, 404);
        Subjects::resolve($row->subject_type, (int) $row->subject_id, true);

        Files::remove($row);

        return Reply::success('File removed.');
    }
}
