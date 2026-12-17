<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        if ($app->configurationIsCached()
            || $app['config']->get('database.default') !== 'sqlite'
            || $app['config']->get('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Tests require uncached configuration and SQLite :memory:. No database changes were started.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Kiểm thử không cần tài nguyên đã build bằng Vite (public/build/manifest.json).
        $this->withoutVite();
    }
}
