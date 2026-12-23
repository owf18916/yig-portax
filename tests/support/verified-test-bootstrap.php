<?php

require __DIR__.'/../../vendor/autoload.php';

// PHPUnit loads XML environment overrides before this bootstrap. Check the actual
// child application before any test (and therefore RefreshDatabase) can run.
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = $app->make('db')->connection();
$driver = getenv('PORTAX_VERIFIED_TEST_DRIVER');
if (!in_array($driver, ['sqlite', 'pgsql'], true)
    || getenv('DB_CONNECTION') !== $driver || getenv('DB_DATABASE') !== getenv('PORTAX_VERIFIED_TEST_DATABASE')
    || getenv('DB_URL') || getenv('APP_ENV') !== 'testing'
    || !$app->environment('testing') || $app->configurationIsCached() || $app->routesAreCached()
    || config('database.default') !== $driver
    || config('database.connections.'.$driver.'.url')
    || $connection->getDriverName() !== $driver
    || $connection->getDatabaseName() !== getenv('PORTAX_VERIFIED_TEST_DATABASE')) {
    throw new RuntimeException('Unsafe child test configuration; tests were not started.');
}
if ($driver === 'sqlite') {
    $identity = $connection->select('PRAGMA database_list');
    if (count($identity) !== 1 || $identity[0]->name !== 'main' || $identity[0]->file !== '') {
        throw new RuntimeException('Child SQLite is not exclusively in memory.');
    }
} else {
    $identity = $connection->selectOne("SELECT current_database() AS db, current_user AS usr, inet_server_port() AS port, current_setting('data_directory') AS directory");
    if ($identity->db !== getenv('PORTAX_VERIFIED_TEST_DATABASE') || $identity->usr !== 'portax_test'
        || (int)$identity->port !== 55439
        || str_replace('\\', '/', $identity->directory) !== str_replace('\\', '/', getenv('PORTAX_TEST_PG_DIRECTORY'))) {
        throw new RuntimeException('Child PostgreSQL identity mismatch.');
    }
}
echo 'Verified PHPUnit child: '.$driver.'; testing; no cached configuration or DB_URL.'.PHP_EOL;
// Laravel installs these during bootstrap; leave PHPUnit's handlers in place.
restore_error_handler();
restore_exception_handler();
