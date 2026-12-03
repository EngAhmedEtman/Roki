<?php

namespace App\Http\Controllers;

use App\Support\StorefrontVisitor;
use App\Support\VisitContext;
use Illuminate\Http\Request;

class StorefrontSessionController extends Controller
{
    public function __invoke(Request $request)
    {
        $visitor = StorefrontVisitor::identify($request);
        $visit = VisitContext::start($request, $visitor);

        return response()->json(['csrf_token' => $request->session()->token(), 'visit_id' => $visit->id])
            ->withCookie(cookie(StorefrontVisitor::COOKIE, $visitor, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax'))
            ->header('Cache-Control', 'no-store, private');
    }
}
