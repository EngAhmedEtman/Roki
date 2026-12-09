<?php

namespace App\Support;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

class IndependentForm
{
    public static function validate(string $class, string $routeName, array $data, array $parameters = [], array $files = []): array
    {
        $normalize = function ($value) use (&$normalize) {
            if (is_array($value)) {
                return array_map($normalize, $value);
            }
            if (is_string($value)) {
                return trim($value) === '' ? null : trim($value);
            }

            return $value;
        };
        /** @var FormRequest $request */
        $request = $class::create(route($routeName, $parameters), 'POST', $normalize($data), [], $files);
        $route = clone app('router')->getRoutes()->getByName($routeName);
        $route->bind($request);
        foreach ($parameters as $key => $value) {
            $route->setParameter($key, $value);
        }
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => auth()->user());
        $request->setRouteResolver(fn () => $route);
        $request->validateResolved();

        return $request->validated();
    }

    public static function query(array $filters): Request
    {
        $request = Request::create('/', 'GET', array_filter($filters, fn ($value) => $value !== '' && $value !== null));
        $request->setLaravelSession(app('session')->driver());
        $request->setUserResolver(fn () => auth()->user());

        return $request;
    }
}
