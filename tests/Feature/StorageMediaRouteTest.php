<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorageMediaRouteTest extends TestCase
{
    public function test_system_logo_is_served_through_the_public_storage_route(): void
    {
        $this->assertTrue(Storage::disk('public')->exists('images/systemlogo.jpg'));
        $this->get('/storage/images/systemlogo.jpg')->assertOk();
    }

    public function test_public_storage_route_serves_an_uploaded_file_without_a_symlink(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('images/test-logo.jpg', 'test image bytes');

        $this->get('/storage/images/test-logo.jpg')->assertOk();

        $this->assertTrue(Storage::disk('public')->exists('images/test-logo.jpg'));
    }

    public function test_public_storage_route_returns_not_found_for_missing_or_traversed_files(): void
    {
        Storage::fake('public');

        $this->get('/storage/images/missing.jpg')->assertNotFound();
        $this->get('/storage/../.env')->assertNotFound();
    }
}
