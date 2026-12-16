<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiHealthTest extends TestCase
{
    public function test_api_root_returns_expected_response(): void
    {
        $response = $this->getJson('/');

        $response
            ->assertOk()
            ->assertExactJson([
                'name' => 'MyPlanner API',
                'status' => 'online',
            ]);
    }

    public function test_health_endpoint_is_available(): void
    {
        $this->get('/up')->assertOk();
    }
}
