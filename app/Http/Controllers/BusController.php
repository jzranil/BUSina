<?php

namespace App\Http\Controllers;

use App\Models\Bus;

class BusController extends Controller
{
    public function display()
    {
        $amlv_bus = Bus::get();

        return view('bus', compact('amlv_bus'));
    }
}
