<?php

namespace App\Http\Controllers;

class VirtualStoreController extends Controller
{
    public function show()
    {
        abort_unless(config('showroom.enabled'), 404);

        return view('shop.virtual-store', ['departments' => config('showroom.departments')]);
    }
}
