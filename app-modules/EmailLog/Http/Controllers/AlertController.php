<?php

namespace AppModules\EmailLog\Http\Controllers;

use App\Http\Controllers\AccountBaseController;
use AppModules\EmailLog\Notifications\PortalAlert;

/**
 * One alert from the bell, whole: its title, text, who sent it and when. Only the person it was sent to opens it;
 * opening it marks it read.
 */
class AlertController extends AccountBaseController
{
    public function show(string $id)
    {
        $alert = user()->notifications()->where('id', $id)->where('type', PortalAlert::class)->first();
        abort_if(!$alert, 404);

        if (!$alert->read_at) {
            $alert->markAsRead();
        }

        $this->alert = $alert;
        $this->pageTitle = 'Alert';

        return view('emaillog::alert', $this->data);
    }
}
