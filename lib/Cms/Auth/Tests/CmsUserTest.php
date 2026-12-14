<?php

namespace Depage\Cms\Auth\Tests;

use Depage\Cms\Auth\Admin;
use Depage\Cms\Auth\CmsUser;
use Depage\Cms\Auth\DefaultUser;
use Depage\Cms\Auth\Developer;
use Depage\Cms\Auth\Editor;
use Depage\Cms\Auth\MainUser;
use Depage\Cms\Tests\DatabaseTestCase;

/**
 * the cms user roles differ only by their level, and the permission methods
 * compare that level against a threshold. the level checks are pure, but the
 * project access depends on the project_auth table, so the whole matrix is
 * tested against the database: the roles are built from seeded users and the
 * project rights are granted through the table the permission check reads.
 */
class CmsUserTest extends DatabaseTestCase
{
    /**
     * the seeded users, mapped by role name
     *
     * @var array
     */
    protected $users = [];

    /**
     * the id of the project the rights are granted for
     *
     * @var int
     */
    protected $projectId = 0;

    // {{{ setUp
    protected function setUp(): void
    {
        parent::setUp();

        // the seeded users from the auth_user schema, mapped to their role
        $this->users = [
            "admin" => new Admin($this->pdo),
            "developer" => new Developer($this->pdo),
            "mainuser" => new MainUser($this->pdo),
            "default" => new DefaultUser($this->pdo),
            "editor" => new Editor($this->pdo),
        ];

        // the seeded users carry their ids from the schema
        $ids = ["admin" => 1, "developer" => 2, "mainuser" => 3, "default" => 4, "editor" => 5];
        foreach ($this->users as $name => $user) {
            $user->id = $ids[$name];
        }

        // a project the rights can be granted for
        $this->projectId = $this->createProject("testproject");
    }
    // }}}
    // {{{ tearDown
    protected function tearDown(): void
    {
        $this->users = null;

        parent::tearDown();
    }
    // }}}

    // {{{ test the level checks per role
    public function testAdminCanEditAll()
    {
        $this->assertTrue($this->users["admin"]->canEditAllUsers());
        $this->assertTrue($this->users["admin"]->canEditAllProjects());
        $this->assertTrue($this->users["admin"]->canAddProjects());
    }
    // }}}
    // {{{ test the developer cannot edit all
    public function testDeveloperCannotEditAll()
    {
        $this->assertFalse($this->users["developer"]->canEditAllUsers());
        $this->assertFalse($this->users["developer"]->canEditAllProjects());
        $this->assertFalse($this->users["developer"]->canAddProjects());
    }
    // }}}
    // {{{ test the template and page protection threshold
    public function testTemplateAndProtectionThreshold()
    {
        // level <= 2: admin and developer
        $this->assertTrue($this->users["admin"]->canEditTemplates());
        $this->assertTrue($this->users["developer"]->canEditTemplates());
        $this->assertFalse($this->users["mainuser"]->canEditTemplates());
        $this->assertFalse($this->users["default"]->canEditTemplates());
        $this->assertFalse($this->users["editor"]->canEditTemplates());

        $this->assertTrue($this->users["admin"]->canProtectPages());
        $this->assertTrue($this->users["developer"]->canProtectPages());
        $this->assertFalse($this->users["mainuser"]->canProtectPages());
    }
    // }}}
    // {{{ test the direct release threshold
    public function testDirectReleaseThreshold()
    {
        // level <= 3: admin, developer and mainuser
        $this->assertTrue($this->users["admin"]->canDirectlyReleasePages());
        $this->assertTrue($this->users["developer"]->canDirectlyReleasePages());
        $this->assertTrue($this->users["mainuser"]->canDirectlyReleasePages());
        $this->assertFalse($this->users["default"]->canDirectlyReleasePages());
        $this->assertFalse($this->users["editor"]->canDirectlyReleasePages());
    }
    // }}}
    // {{{ test the publish and newsletter threshold
    public function testPublishAndNewsletterThreshold()
    {
        // level <= 4: everyone except the editor
        $this->assertTrue($this->users["admin"]->canPublishProject());
        $this->assertTrue($this->users["default"]->canPublishProject());
        $this->assertFalse($this->users["editor"]->canPublishProject());

        $this->assertTrue($this->users["admin"]->canEditNewsletter());
        $this->assertTrue($this->users["default"]->canSendNewsletter());
        $this->assertFalse($this->users["editor"]->canEditNewsletter());
        $this->assertFalse($this->users["editor"]->canSendNewsletter());
    }
    // }}}
    // {{{ test canEditProject for a user with the right
    public function testCanEditProjectWithTheRight()
    {
        $this->grantProjectRight(1, $this->projectId);

        $this->assertTrue($this->users["admin"]->canEditProject("testproject"));
    }
    // }}}
    // {{{ test canEditProject without the right
    public function testCanEditProjectWithoutTheRight()
    {
        // no project_auth row for the user
        $this->assertFalse($this->users["default"]->canEditProject("testproject"));
    }
    // }}}
    // {{{ test canEditProject for an unknown project
    public function testCanEditProjectForAnUnknownProject()
    {
        $this->grantProjectRight(4, $this->projectId);

        // the user has a right, but for a different project name
        $this->assertFalse($this->users["default"]->canEditProject("otherproject"));
    }
    // }}}
    // {{{ test canEditProject for an admin without an explicit right
    public function testCanEditProjectForAnAdminWithoutAnExplicitRight()
    {
        // an admin can edit all projects, so the project_auth row is not needed
        $this->assertTrue($this->users["admin"]->canEditProject("testproject"));
    }
    // }}}

    // {{{ createProject()
    /**
     * creates a project and returns its id
     *
     * @param string $name
     *
     * @return int
     */
    protected function createProject($name)
    {
        $this->pdo->exec(
            "INSERT INTO {$this->pdo->prefix}_projects (name, fullname, groupId) VALUES ('$name', '$name', 1);"
        );

        return (int) $this->pdo->getPdoObject()->lastInsertId();
    }
    // }}}
    // {{{ grantProjectRight()
    /**
     * grants a user the right to edit a project
     *
     * @param int $userId
     * @param int $projectId
     *
     * @return void
     */
    protected function grantProjectRight($userId, $projectId)
    {
        $this->pdo->exec(
            "INSERT INTO {$this->pdo->prefix}_project_auth (userId, projectId) VALUES ($userId, $projectId);"
        );
    }
    // }}}
}