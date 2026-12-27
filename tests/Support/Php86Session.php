<?php

namespace GeorgeBuilds\Molecule\Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Session;
use PDO;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\PdoSessionHandler;

final class Php86Session
{
    public static function configure(Application $app, string $database): void
    {
        if (PHP_VERSION_ID < 80600 || version_compare($app->version(), '13.0.0', '>=')) {
            return;
        }

        // Laravel 12's session handlers trigger PHP warnings for missing create_sid() and validateId().
        $app['config']->set('session.driver', 'compatibility-sqlite');

        Session::extend('compatibility-sqlite', static function () use ($database): PdoSessionHandler {
            $pdo = new PDO('sqlite:'.$database);
            $pdo->exec('CREATE TABLE IF NOT EXISTS sessions (
                sess_id TEXT PRIMARY KEY NOT NULL,
                sess_data BLOB NOT NULL,
                sess_lifetime INTEGER NOT NULL,
                sess_time INTEGER NOT NULL
            )');

            return new PdoSessionHandler($pdo, ['lock_mode' => PdoSessionHandler::LOCK_NONE]);
        });
    }
}
