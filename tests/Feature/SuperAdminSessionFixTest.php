<?php

namespace Tests\Feature;

use Tests\TestCase;

class SuperAdminSessionFixTest extends TestCase
{
    public function test_super_admin_survives_second_request_in_same_session(): void
    {
        $email = 'super-admin@system.local';
        $this->assertNotNull(\App\Models\User::where('email', $email)->first(), 'seed phải tạo super-admin@system.local');

        // Fetch instance User MỚI cho mỗi request, mô phỏng 2 process PHP-FPM riêng biệt
        // (roles relation không được cache xuyên request như trong thực tế production).
        $this->actingAs(\App\Models\User::where('email', $email)->first());
        $first = $this->getJson('/backend/api/tasks');

        $this->actingAs(\App\Models\User::where('email', $email)->first());
        $second = $this->getJson('/backend/api/tasks');

        $this->assertNotEquals(403, $first->getStatusCode(), 'Request 1: ' . $first->getContent());
        $this->assertNotEquals(403, $second->getStatusCode(), 'Request 2 (bug cũ fail ở đây): ' . $second->getContent());
    }
}
