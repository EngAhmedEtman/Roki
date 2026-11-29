<?php

namespace App\Http\Controllers;

use App\Models\Design;
use App\Models\Setting;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request)
    {
        $validated = $request->validate(['q' => 'nullable|string|max:100']);
        $search = trim((string) ($validated['q'] ?? ''));
        $settings = Setting::pluck('value', 'key')->toArray();
        $designs = Design::with('media')->where('is_active', true)
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('title', 'like', '%'.$search.'%')->orWhere('subtitle', 'like', '%'.$search.'%');
            }))
            ->latest('id')->paginate(12)->withQueryString();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('partials.design-cards', compact('designs', 'settings'))->render(),
                'next_page_url' => $designs->nextPageUrl(),
                'total' => $designs->total(),
            ]);
        }

        return view('welcome', compact('designs', 'settings', 'search'));
    }
}
