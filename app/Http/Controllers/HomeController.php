<?php

namespace App\Http\Controllers;

use App\Models\Design;
use App\Models\Setting;
use App\Support\FavorPricing;
use App\Support\StorefrontContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class HomeController extends Controller
{
    public function __invoke(Request $request)
    {
        $validator = Validator::make($request->all(), ['q' => 'nullable|string|max:100']);
        abort_if($validator->fails(), 422, 'معايير التصفح غير صالحة.');
        $validated = $validator->validated();
        $search = trim((string) ($validated['q'] ?? ''));
        $settings = Setting::pluck('value', 'key')->toArray();
        $contact = new StorefrontContact($settings);
        $designs = Design::with('media')->where('is_active', true)
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('title', 'like', '%'.$search.'%')->orWhere('subtitle', 'like', '%'.$search.'%');
            }))
            ->latest('id')->paginate(3)->withQueryString();

        if ($request->ajax() || $request->routeIs('catalog.cards')) {
            return response()->json([
                'html' => view('partials.design-cards', compact('designs', 'contact'))->render(),
                'next_page_url' => $designs->nextPageUrl(),
                'total' => $designs->total(),
            ])->header('Cache-Control', 'public, max-age=0, s-maxage=30, must-revalidate')
                ->header('Vary', 'Accept, X-Requested-With');
        }

        $pricing = FavorPricing::fromSettings($settings);

        return response()->view('welcome', compact('designs', 'settings', 'search', 'pricing', 'contact'))
            ->header('Cache-Control', 'public, max-age=0, s-maxage=30, must-revalidate')
            ->header('Vary', 'Accept, X-Requested-With');
    }
}
