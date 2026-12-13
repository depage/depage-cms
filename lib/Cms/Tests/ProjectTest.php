<?php

namespace Depage\Cms\Tests;

use Depage\Cms\Project;

/**
 * the project holds the project record and answers the paths and urls the
 * transformer and the ui need. the path and url builders are pure string
 * construction, so they are tested here without a database: the object is
 * built without the constructor and the name and preview type are set
 * directly.
 */
class ProjectTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makeProject()
    /**
     * builds a project without a database and with the given name
     *
     * @param string $name
     *
     * @return \Depage\Cms\Project
     */
    protected function makeProject($name = "testproject")
    {
        $project = (new \ReflectionClass(Project::class))->newInstanceWithoutConstructor();

        // the name lives in the entity data array, the preview type is a
        // property of the project itself
        $dataProp = new \ReflectionProperty(Project::class, "data");
        $data = $dataProp->getValue($project);
        $data["name"] = $name;
        $dataProp->setValue($project, $data);

        $previewProp = new \ReflectionProperty(Project::class, "previewType");
        $previewProp->setValue($project, "pre");

        return $project;
    }
    // }}}

    // {{{ test getProjectPath builds the project path
    public function testGetProjectPathBuildsTheProjectPath()
    {
        $project = $this->makeProject("myproject");

        $this->assertSame(DEPAGE_PATH . "public/projects/myproject/", $project->getProjectPath());
    }
    // }}}
    // {{{ test getBaseUrl builds the preview url
    public function testGetBaseUrlBuildsThePreviewUrl()
    {
        $project = $this->makeProject("myproject");

        $this->assertSame(
            DEPAGE_BASE . "project/myproject/preview/html/pre/",
            $project->getBaseUrl()
        );
    }
    // }}}
    // {{{ test getBaseUrl uses the preview type
    public function testGetBaseUrlUsesThePreviewType()
    {
        $project = $this->makeProject("myproject");

        $previewProp = new \ReflectionProperty(Project::class, "previewType");
        $previewProp->setValue($project, "live");

        $this->assertSame(
            DEPAGE_BASE . "project/myproject/preview/html/live/",
            $project->getBaseUrl()
        );
    }
    // }}}
    // {{{ test getBaseUrlStatic builds the static url
    public function testGetBaseUrlStaticBuildsTheStaticUrl()
    {
        $project = $this->makeProject("myproject");

        // without a publish id the static url is the preview url; a publish id
        // would need the publishing targets from the database
        $this->assertSame(
            DEPAGE_BASE . "project/myproject/preview/html/pre/",
            $project->getBaseUrlStatic(null)
        );
    }
    // }}}
}