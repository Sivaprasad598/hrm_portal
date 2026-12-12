<?php

namespace AppModules\Language\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LanguageSwitchController extends Controller
{
    /** The signed-in user's language, from the top bar. Only an enabled language is taken. */
    public function switch(Request $request)
    {
        $code = (string) $request->input('locale');

        if (!DB::table('language_settings')->where('language_code', $code)->where('status', 'enabled')->exists()) {
            return Reply::error(__('Choose a language from the list.'));
        }

        DB::table('users')->where('id', auth()->id())->update(['locale' => $code]);
        session()->forget('user');   // user() keeps a copy in the session

        return Reply::success(__('messages.updateSuccess'));
    }
}
