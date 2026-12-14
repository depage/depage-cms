<?php

namespace Depage\Cms\Tests;

/**
 * Base class for the database-backed tests.
 *
 * The suite needs a MySQL or MariaDB server; its connection is configured in
 * Tests/PhpUnit.xml and can be overridden by environment variables (see
 * depage_test_setting() in Tests/Bootstrap.php). The schema is prepared once
 * for the whole run by prepareDatabase(); every test wraps its work in a
 * transaction that is rolled back in tearDown(), so the tables stay clean
 * between tests without rebuilding the schema.
 *
 * This class is test infrastructure, not a test. The detailed tests live next
 * to the classes they test, in the Tests/ subfolders of lib. See
 * Tests/README.md.
 */
abstract class DatabaseTestCase extends \PHPUnit\Framework\TestCase
{
    /**
     * the database connection of the running test, with the table prefix
     *
     * @var \Depage\Db\Pdo
     */
    protected $pdo = null;

    // {{{ setUp
    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = new \Depage\Db\Pdo(
            depage_test_setting('DB_DSN'),
            depage_test_setting('DB_USER'),
            depage_test_setting('DB_PASSWD'),
            [
                'prefix' => 'dp',
            ]
        );

        $this->pdo->beginTransaction();
    }
    // }}}
    // {{{ tearDown
    protected function tearDown(): void
    {
        // tests that exercise rollback code paths may already have rolled the
        // wrapping transaction back
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }

        parent::tearDown();
    }
    // }}}

    // {{{ prepareDatabase
    /**
     * builds the test schema
     *
     * The tables the database-backed tests need are created from the schema
     * files that ship with the library, with the same placeholder replacement
     * the project setup uses. The tables are dropped first so a run starts
     * from a clean slate.
     *
     * @return void
     */
    public static function prepareDatabase(): void
    {
        $pdo = new \Depage\Db\Pdo(
            depage_test_setting('DB_DSN'),
            depage_test_setting('DB_USER'),
            depage_test_setting('DB_PASSWD'),
            [
                'prefix' => 'dp',
            ]
        );

        $pdo->exec('SET FOREIGN_KEY_CHECKS=0;');

        // the tables of previous runs, in dependency order
        $tablesToDrop = [
            '_proj_test_transform_used_docs',
            '_project_auth',
            '_projects',
            '_project_groups',
            '_auth_user',
        ];
        foreach ($tablesToDrop as $tableName) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $pdo->prefix . $tableName . ';');
        }

        $schema = new \Depage\Db\Schema($pdo);

        // the project tables carry no project name; they are shared by every
        // project and use the plain table name
        $schema->setReplace(
            function ($name) {
                return 'dp' . $name;
            }
        );
        $schema->loadGlob(__DIR__ . '/../lib/Cms/Sql/01_project_groups.sql');
        $schema->update();
        $schema->loadGlob(__DIR__ . '/../lib/Cms/Sql/02_project.sql');
        $schema->update();
        $schema->loadGlob(__DIR__ . '/../vendor/depage/auth/Sql/01_auth_user.sql');
        $schema->update();
        $schema->loadGlob(__DIR__ . '/../lib/Cms/Sql/03_project_auth.sql');
        $schema->update();

        // the transform table is per project and carries the project name in
        // its table name, so it is created for the test project below
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1;');

        self::prepareProjectTables($pdo, 'test');
    }
    // }}}
    // {{{ prepareProjectTables
    /**
     * builds the per-project tables for the given project name
     *
     * @param \Depage\Db\Pdo $pdo
     * @param string $projectName
     *
     * @return void
     */
    protected static function prepareProjectTables($pdo, $projectName): void
    {
        $schema = new \Depage\Db\Schema($pdo);

        $schema->setReplace(
            function ($tableName) use ($pdo, $projectName) {
                return $pdo->prefix . str_replace("PROJECTNAME", $projectName, $tableName);
            }
        );

        $schema->loadGlob(__DIR__ . '/../lib/Transformer/Sql/*.sql');
        $schema->update();
    }
    // }}}
}