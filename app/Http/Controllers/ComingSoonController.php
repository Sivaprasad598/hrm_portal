<?php

namespace App\Http\Controllers;

use App\Models\SidebarMenu;
use Illuminate\Http\Request;

/**
 * The Coming soon page of one menu. Most marked menus answer on their own address; this one is for
 * entries that open a page shared with open menus (My Assets is a tab of the employee's page).
 */
class ComingSoonController extends AccountBaseController
{
    public function show(Request $request, $menu)
    {
        return $this->comingSoon($request, SidebarMenu::forCompany(company()?->id)->where('is_active', 1)->findOrFail($menu)->name);
    }
}
