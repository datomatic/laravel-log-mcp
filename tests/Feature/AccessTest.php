<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

it('registers the gate with a local-only fallback', function (): void {
    expect(Gate::has('access-log-mcp'))->toBeTrue()
        ->and(Gate::allows('access-log-mcp'))->toBeFalse();
});

it('registers the route behind authentication and the gate', function (): void {
    $route = Route::getRoutes()->match(request()->create('/log-mcp', 'POST'));

    expect($route->gatherMiddleware())->toContain('auth:sanctum', 'can:access-log-mcp');
});
