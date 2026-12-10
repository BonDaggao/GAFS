<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class FrontendServingTest extends TestCase
{
    public function test_built_frontend_is_served_for_spa_routes_but_not_api_routes(): void
    {
        $publicPath = storage_path('framework/testing/frontend-public');
        $indexPath = $publicPath.'/ui/index.html';
        File::ensureDirectoryExists(dirname($indexPath));
        file_put_contents($indexPath, '<!doctype html><title>GAFS frontend fixture</title>');
        $this->app->usePublicPath($publicPath);

        try {
            $response = $this->get('/teacher/reports');
            $response->assertOk();
            $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
            $this->assertSame(
                realpath($indexPath),
                realpath($response->baseResponse->getFile()->getPathname()),
            );

            $this->getJson('/api/route-that-does-not-exist')
                ->assertNotFound();
        } finally {
            File::deleteDirectory($publicPath);
        }
    }
}
