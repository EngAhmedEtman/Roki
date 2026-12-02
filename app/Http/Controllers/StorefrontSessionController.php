<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class StorefrontSessionController extends Controller
{
    public function __invoke(Request $request)
    {
        return response()->json(['csrf_token' => $request->session()->token()])
            ->header('Cache-Control', 'no-store, private');
    }
}
