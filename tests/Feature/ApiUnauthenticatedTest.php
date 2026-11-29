<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiUnauthenticatedTest extends TestCase
{
    public function test_protected_api_returns_json_401(): void
    {
        $this->getJson('/api/user/jobs')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');
    }
}
