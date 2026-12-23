<?php

use App\Http\Middleware\ExcludePasswordConfirm;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

function taxProfileRouteMiddleware(string $routeName): array
{
    $route = RouteFacade::getRoutes()->getByName($routeName);

    expect($route)->not->toBeNull();

    return $route->gatherMiddleware();
}

it('no exige password.confirm al extraer, crear o actualizar un perfil fiscal', function (string $routeName) {
    expect(taxProfileRouteMiddleware($routeName))->not->toContain('password.confirm');
})->with([
    'tax-profiles.extract-data',
    'tax-profiles.store',
    'tax-profiles.update',
]);

it('sigue exigiendo password.confirm para consultar o borrar perfiles fiscales', function (string $routeName) {
    expect(taxProfileRouteMiddleware($routeName))->toContain('password.confirm');
})->with([
    'tax-profiles.index',
    'tax-profiles.create',
    'tax-profiles.edit',
    'tax-profiles.destroy',
    'tax-profiles.set-default',
]);

it('deja pasar las rutas ajax fiscales aunque el middleware esté aplicado', function (string $name) {
    $request = Request::create('/tax-profiles', 'POST');
    $route = (new Route('POST', '/tax-profiles', fn () => 'ok'))->name($name);
    $request->setRouteResolver(fn () => $route);

    $response = (new ExcludePasswordConfirm())->handle(
        $request,
        fn () => new Response('passed', 200),
    );

    expect($response->getContent())->toBe('passed');
})->with([
    'tax-profiles.extract-data',
    'tax-profiles.store',
    'tax-profiles.update',
]);
