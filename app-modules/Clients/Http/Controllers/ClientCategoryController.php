<?php

namespace AppModules\Clients\Http\Controllers;

use App\Http\Controllers\AccountBaseController;

use Illuminate\Http\Request;
use App\Helper\Reply;
use AppModules\Clients\Http\Requests\Admin\Client\StoreClientCategory;
use App\Models\ClientCategory;

class ClientCategoryController extends AccountBaseController
{

    /**
     * Show the form for creating a new resource.
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     */
    public function create()
    {
        $this->categories = ClientCategory::all();
        $this->deletePermission = $this->canManage('manage_client_category') ? 'all' : 'none';

        return view('clients.create_category', $this->data);
    }

    /**
     * Store a newly created resource in storage.
     * @param StoreClientCategory $request
     * @return array
     */
    public function store(StoreClientCategory $request)
    {
        $category = new ClientCategory();
        $category->category_name = strip_tags($request->category_name);
        $category->save();
        $categoryData = ClientCategory::all();

        return Reply::successWithData(__('messages.recordSaved'), ['data' => $categoryData]);
    }

    /**
     * Update the specified resource in storage.
     * @param Request $request
     * @param int $id
     * @return array|void
     */
    public function update(Request $request, $id)
    {
        abort_403(!$this->canManage('manage_client_category'));

        $category = ClientCategory::findOrFail($id);
        $category->category_name = strip_tags($request->category_name);
        $category->save();

        $categoryData = ClientCategory::all();

        return Reply::successWithData(__('messages.updateSuccess'), ['data' => $categoryData]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return mixed
     */
    public function destroy($id)
    {
        abort_403(!$this->canManage('manage_client_category'));

        $category = ClientCategory::findOrFail($id);
        $category->delete();
        $categoryData = ClientCategory::all();

        return Reply::successWithData(__('messages.deleteSuccess'), ['data' => $categoryData]);
    }

    /** Client categories: whoever manages them, or anyone who can add clients (2026-12-08). */
    private function canManage(string $permission): bool
    {
        return user()->permission($permission) == 'all' || in_array(user()->permission('add_clients'), ['all', 'added', 'owned', 'both'], true);
    }

}
