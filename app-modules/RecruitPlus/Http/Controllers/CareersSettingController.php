<?php

namespace AppModules\RecruitPlus\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\Recruit\RecruitBaseController;
use App\Models\RecruitSetting;
use App\Services\Recruit\RecruitAccess;
use Illuminate\Http\Request;

/** Recruitment Settings -> Careers Page: on / off, the intro, whether the salary is shown. */
class CareersSettingController extends RecruitBaseController
{
    public function save(Request $request)
    {
        abort_403(!RecruitAccess::can('settings'));
        $request->validate(['careers_intro' => 'nullable|string|max:3000']);

        $setting = RecruitSetting::forCompany(company()->id);
        $setting->careers_enabled = $request->boolean('careers_enabled');
        $setting->careers_show_salary = $request->boolean('careers_show_salary');
        $setting->careers_intro = trim((string) $request->careers_intro) ?: null;
        $setting->updated_by = user()->id;
        $setting->save();

        return Reply::success($setting->careers_enabled ? 'Saved. The careers page is on.' : 'Saved. The careers page is off.');
    }
}
