<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    public function createApplication()
    {
        $app = parent::createApplication();

        // This runs before RefreshDatabase can destructively migrate a connection.
        $config = $app['config'];
        $name = $config->get('database.default');
        $connection = $config->get("database.connections.$name", []);
        $safe = empty($connection['url']) && (
            ($name === 'sqlite' && ($connection['database'] ?? null) === ':memory:')
            || ($name === 'mysql'
                && ($connection['database'] ?? null) === 'wizard_skill_test'
                && in_array($connection['host'] ?? '', ['127.0.0.1', 'localhost'], true)
                && empty($connection['unix_socket'])
                && ($connection['username'] ?? null) === 'wizard_test')
        );
        if (!$app->environment('testing') || !$safe) {
            throw new RuntimeException('Tests require isolated SQLite memory or local wizard_skill_test with wizard_test user.');
        }

        // Never deliver real email or make unmocked HTTP calls in PHP tests.
        $config->set('mail.default', 'array');
        $config->set('queue.default', 'sync');
        $config->set('session.driver', 'array');
        $config->set('cache.default', 'array');
        Http::preventStrayRequests();

        return $app;
    }
}
