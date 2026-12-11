<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Console\OpenApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** API-01/03/05: the OpenAPI file matches the routes, protected endpoints refuse anonymous callers, and errors share one shape. */
class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_openapi_file_is_in_step_with_the_routes(): void
    {
        $this->artisan('platform:openapi', ['--check' => true])->assertSuccessful();
        $doc = OpenApi::build();
        $operations = collect($doc['paths'])->flatMap(fn ($ops) => array_keys($ops))->count();
        $this->assertGreaterThan(120, $operations);
        $ids = collect($doc['paths'])->flatMap(fn ($ops) => collect($ops)->pluck('operationId'));
        $this->assertSame($ids->count(), $ids->unique()->count(), 'operationId values must be unique');
    }

    public function test_every_protected_endpoint_refuses_anonymous_callers_with_the_error_shape(): void
    {
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/') || ! collect($route->gatherMiddleware())->contains('auth:sanctum')) {
                continue;
            }
            $uri = preg_replace('/\{\w+\??\}/', '1', '/'.$route->uri());
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $r = $this->json($method, $uri, []);
                $this->assertSame(401, $r->getStatusCode(), "$method $uri");
                $r->assertJsonStructure(['message', 'code']);
                $this->assertSame('unauthenticated', $r->json('code'), "$method $uri");
                $checked++;
            }
        }
        $this->assertGreaterThan(100, $checked);
    }

    public function test_not_found_and_validation_errors_carry_codes(): void
    {
        $this->getJson('/api/v1/no-such-endpoint')->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->postJson('/api/v1/auth/login', [])->assertUnprocessable()->assertJsonPath('code', 'validation_failed')->assertJsonStructure(['message', 'code', 'errors' => ['email']]);
        $this->deleteJson('/api/v1/plans')->assertStatus(405)->assertJsonPath('code', 'method_not_allowed');
    }
}
