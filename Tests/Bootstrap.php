<?php

require_once(__DIR__ . '/../vendor/autoload.php');

// the code under test reads these constants at class-load time; the unit
// tests do not touch the filesystem they point into, so local stubs are
// enough. they are only defined when absent so a real installation can load
// the same bootstrap without being overwritten.
if (!defined('DEPAGE_BASE')) {
    define('DEPAGE_BASE', 'http://base.test/');
}
if (!defined('DEPAGE_FM_PATH')) {
    define('DEPAGE_FM_PATH', dirname(__DIR__) . '/lib/');
}
if (!defined('DEPAGE_PATH')) {
    define('DEPAGE_PATH', dirname(__DIR__) . '/');
}
if (!defined('DEPAGE_LOGS_PATH')) {
    define('DEPAGE_LOGS_PATH', sys_get_temp_dir() . '/depage-cms-test-logs/');
}

/**
 * Returns the given test configuration entry.
 *
 * An environment variable of the same name wins over the <var> entry in
 * Tests/PhpUnit.xml, so the suite can be pointed at a different database
 * server without editing any file, e.g. in CI:
 *
 *     DB_DSN="mysql:host=127.0.0.1;dbname=test_db" \
 *     DB_USER="test_db_user" \
 *     DB_PASSWD="test_db_password" \
 *     vendor/bin/phpunit --configuration Tests/PhpUnit.xml
 */
function depage_test_setting(string $name): string
{
    $value = getenv($name);

    if ($value !== false) {
        return $value;
    }

    return $GLOBALS[$name];
}

// prepareDatabase drops and rebuilds the test tables; a second suite started
// while this one runs would delete its tables mid-test. The lock has to be
// held for the whole run — the handles stay in $GLOBALS (the bootstrap runs
// inside a scope that ends right after this file).
//
// A file lock alone is not enough: runs in different containers or on
// different hosts share one database server (e.g. through
// host.docker.internal) while their /tmp are different files, so they
// never see each other's lock. The authoritative mutex is therefore a
// database named lock (GET_LOCK) on a connection that is kept open
// until the process ends; the flock only makes duplicate local runs
// wait without occupying a database connection.
$GLOBALS['testLock'] = fopen(sys_get_temp_dir() . '/depage-cms-test.lock', 'c');
flock($GLOBALS['testLock'], LOCK_EX);

if (!preg_match('/dbname=([^;]+)/', depage_test_setting('DB_DSN'), $matches)) {
    fwrite(STDERR, "Could not determine the database name from DB_DSN for the test lock.\n");
    exit(1);
}

$lockConnection = null;

try {
    $lockConnection = new \PDO(depage_test_setting('DB_DSN'), depage_test_setting('DB_USER'), depage_test_setting('DB_PASSWD'));
} catch (\PDOException $e) {
    // the database-backed tests need a database for every run, so an
    // unreachable one is a setup error rather than something to skip. Report
    // the settings that were tried instead of a bare PDO stack trace.
    fwrite(STDERR, "the test database is not reachable.\n"
        . "DB_DSN=" . depage_test_setting('DB_DSN') . "\n"
        . "DB_USER=" . depage_test_setting('DB_USER') . "\n"
        . "PDO said: " . $e->getMessage() . "\n"
        . "\n"
        . "Every database-backed test needs a database. Point the suite at one\n"
        . "by setting the environment variables, or start one locally:\n"
        . "\n"
        . "    docker run --name depage-cms-test -e MYSQL_DATABASE=test_db \\\n"
        . "        -e MYSQL_USER=test_db_user -e MYSQL_PASSWORD=test_db_password \\\n"
        . "        -e MYSQL_ROOT_PASSWORD=root -p 3306:3306 -d mariadb:11\n"
        . "\n"
        . "See Tests/README.md for the details.\n");
    exit(1);
}

$lockConnection->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$GLOBALS['testLockConnection'] = $lockConnection;

// named locks are server wide, so the database name is part of the
// lock name; runs against different databases must not block each other
// (the timeout per round is small so that the waiting gets announced)
$lockStatement = $lockConnection->prepare('SELECT GET_LOCK(?, 2)');
$lockName = 'depage-cms-test:' . $matches[1];

$announced = false;
while (true) {
    $lockStatement->execute([$lockName]);
    $acquired = $lockStatement->fetchColumn();
    $lockStatement->closeCursor();

    if ($acquired === null) {
        fwrite(STDERR, "Acquiring the test lock GET_LOCK('{$lockName}') failed.\n");
        exit(1);
    }
    if ($acquired == 1) {
        break;
    }

    if (!$announced) {
        echo "Waiting for another depage-cms test run on database {$matches[1]} to finish...\n";
        $announced = true;
    }
}

// the database schema is prepared once for the whole run, before the first
// test. every test case that needs a database wraps its work in a
// transaction that is rolled back in tearDown(), so the tables stay clean
// between tests without rebuilding the schema.
Depage\Cms\Tests\DatabaseTestCase::prepareDatabase();