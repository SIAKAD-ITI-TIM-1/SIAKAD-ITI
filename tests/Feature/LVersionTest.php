<?php

namespace Tests\Feature;

use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * GET /version — the build identity of the running container.
 *
 * It lives outside /api/v1 on purpose: it is an operational probe, not one of the
 * 73 contract endpoints the frontend builds against, so ApiContractTest stays
 * truthful without a change request.
 */
class LVersionTest extends TestCase
{
    public function test_it_answers_the_build_identity_the_image_carries(): void
    {
        config([
            'app.commit' => '8a6c974',
            'app.built_at' => '2026-12-02T07:55:00Z',
        ]);

        $this->getJson('/version')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('code', 200)
            ->assertJsonPath('message', 'Data retrieved successfully')
            ->assertJsonPath('data.commit', '8a6c974')
            ->assertJsonPath('data.builtAt', '2026-12-02T07:55:00Z');
    }

    public function test_it_answers_null_when_no_build_identity_was_baked_in(): void
    {
        config([
            'app.commit' => null,
            'app.built_at' => null,
        ]);

        $this->getJson('/version')
            ->assertOk()
            ->assertJsonPath('data.commit', null)
            ->assertJsonPath('data.builtAt', null)
            ->assertJsonPath('data.environment', 'testing');
    }

    public function test_it_needs_no_token(): void
    {
        $this->getJson('/version')->assertOk();
    }

    public function test_it_starts_no_session_and_therefore_needs_no_database(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($route) => $route->uri() === 'version');

        $this->assertNotNull($route);
        $this->assertNotContains('web', $route->gatherMiddleware());
        $this->assertNotContains(StartSession::class, $route->gatherMiddleware());
    }
}
