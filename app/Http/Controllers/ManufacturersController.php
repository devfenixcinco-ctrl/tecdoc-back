<?php

namespace App\Http\Controllers;

use App\Models\Manufacturers;
use Illuminate\Http\Request;

class ManufacturersController extends Controller
{
    public function getManufacturers($type = null)
    {
        if ($type) {
            $manufacturers = Manufacturers::whereLike('linkingType', "%$type%" )->get();
        } else {
            $manufacturers = Manufacturers::all();
        }

        return response()->json($manufacturers);
    }
}
