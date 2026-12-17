<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    public function test_api_docs_ui_and_openapi_json_are_served_in_local_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $uiResponse = $this->get('/api/docs');
        $uiResponse->assertOk();
        $uiResponse->assertSee('elements-api', false);

        $jsonResponse = $this->get('/api/docs.json');
        $jsonResponse->assertOk();
        $jsonResponse->assertJsonStructure([
            'openapi',
            'info',
            'paths',
            'components',
        ]);

        $paths = $jsonResponse->json('paths');
        $this->assertArrayHasKey('/public/child/store', $paths);
        $this->assertArrayHasKey('/admin/login', $paths);
    }

    public function test_api_docs_requires_gate_outside_local_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        Gate::define('viewApiDocs', fn () => false);

        $this->get('/api/docs')->assertForbidden();
    }
}
