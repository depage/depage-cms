# Test infrastructure

This directory holds the phpunit **test infrastructure**, not the tests
themselves. The detailed tests live next to the classes they test, in the
`Tests/` subfolders of `lib/` (for example `lib/Cms/Streams/Tests/`), each in
a namespace mirroring its location (`Depage\Cms\Streams\Tests`).

| File | Purpose |
|---|---|
| `Bootstrap.php` | phpunit bootstrap: defines the constants the code under test reads, resolves the database settings, takes the run-wide test lock and prepares the schema |
| `PhpUnit.xml` | phpunit configuration, including the default database connection |
| `DatabaseTestCase.php` | base class for the database-backed tests (transaction per test, schema preparation) |

## Running the suite

```
make test
```

The suite needs a MySQL or MariaDB server. Its connection is configured in
`Tests/PhpUnit.xml`:

```xml
<var name="DB_DSN" value="mysql:host=host.docker.internal;dbname=test_db"/>
<var name="DB_USER" value="test_db_user"/>
<var name="DB_PASSWD" value="test_db_password"/>
```

### Environment overrides

Every `<var>` entry can be overridden by an environment variable of the same
name. Environment variables win over the values in `Tests/PhpUnit.xml`, so the
suite can be pointed at a different database server without editing any file:

```sh
DB_DSN="mysql:host=127.0.0.1;dbname=test_db" \
DB_USER="test_db_user" \
DB_PASSWD="test_db_password" \
make test
```

The following environment variables are recognized:

| Variable    | Purpose                                   |
|-------------|-------------------------------------------|
| `DB_DSN`    | PDO DSN, including host and database name |
| `DB_USER`   | database user                             |
| `DB_PASSWD` | database password                         |
| `DB_DBNAME` | database name                             |

The lookup is implemented in `depage_test_setting()` in `Bootstrap.php`.

### Starting a database locally

```sh
docker run --name depage-cms-test -e MYSQL_DATABASE=test_db \
    -e MYSQL_USER=test_db_user -e MYSQL_PASSWORD=test_db_password \
    -e MYSQL_ROOT_PASSWORD=root -p 3306:3306 -d mariadb:11
```

MariaDB, not MySQL: the schema files use zero-date column defaults that
mysql:8's default sql_mode (NO_ZERO_DATE) rejects.

### CI

On CI pipelines the database usually runs in a service container and is
reachable through `localhost` or `127.0.0.1`, so set `DB_DSN` accordingly. The
default `host.docker.internal` does not exist on GitHub runners; map it to the
service container, e.g. in a GitHub Actions workflow:

```yaml
services:
  mariadb:
    image: mariadb:11
    env:
      MYSQL_DATABASE: test_db
      MYSQL_USER: test_db_user
      MYSQL_PASSWORD: test_db_password
      MYSQL_ROOT_PASSWORD: root
    ports:
      - 3306:3306
    options: >-
      --health-cmd="mariadb-admin ping -h 127.0.0.1 -u root -proot"
      --health-interval=5s
      --health-timeout=5s
      --health-retries=10

steps:
  - name: Resolve host.docker.internal on the runner
    run: echo "127.0.0.1 host.docker.internal" | sudo tee -a /etc/hosts
```

## How the database tests work

The schema is prepared once for the whole run (`DatabaseTestCase::prepareDatabase()`
in `Bootstrap.php`), from the schema files that ship with the library, with the
same placeholder replacement the project setup uses. Every database-backed test
extends `DatabaseTestCase`, which wraps each test in a transaction that is rolled
back in `tearDown()`, so the tables stay clean between tests without rebuilding
the schema.

A run-wide lock (a database `GET_LOCK` plus a local file lock) keeps two test
runs from deleting each other's tables while they run.