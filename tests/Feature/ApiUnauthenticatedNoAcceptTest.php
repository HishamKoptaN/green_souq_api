<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiUnauthenticatedNoAcceptTest extends TestCase
{
    public function test_protected_api_without_json_accept_does_not_500(): void
    {
        $this->get('/api/user/jobs')
            ->assertStatus(401)
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');
    }
}
