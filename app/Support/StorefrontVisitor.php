<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StorefrontVisitor
{
    public const COOKIE = 'roki_visitor';

    public static function identify(Request $request): string
    {
        $cookie = $request->cookie(self::COOKIE);
        $visitor = is_string($cookie) && Str::isUuid($cookie)
            ? $cookie : $request->session()->get('storefront_visitor');
        if (! is_string($visitor) || ! Str::isUuid($visitor)) {
            $visitor = (string) Str::uuid();
        }
        $request->session()->put('storefront_visitor', $visitor);

        return $visitor;
    }
}
