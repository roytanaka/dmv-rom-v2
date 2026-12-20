<?php

/*
 * The app stores datetimes in UTC (config/app.php), so every MariaDB connection must talk to
 * the server in UTC too. Left to the server's zone (America/Toronto on Stormweb), a TIMESTAMP
 * column shifts Laravel's UTC strings and rejects the ones in the spring-forward gap: the
 * first Beta import failed on '2014-03-09 02:19:37'. Tests run on SQLite, so pin the config.
 */

it('talks to MariaDB in UTC on every connection that writes', function (string $connection) {
    expect(config('app.timezone'))->toBe('UTC')
        ->and(config("database.connections.{$connection}.timezone"))->toBe('+00:00');
})->with(['mariadb', 'mysql', 'feedback', 'legacy']);
