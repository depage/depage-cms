<?php
/**
 * @file    lib/Cms/Setup.php
 *
 * schema maintenance for depage-cms.
 *
 * this holds the code that brings the database up to date with the code. it
 * is used both by the "setup" action of the cms ui and by the command line
 * interface, so that the two cannot drift apart.
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Cms;

class Setup
{
    // {{{ updateBaseSchema()
    /**
     * @brief updateBaseSchema
     *
     * updates the schema of the tables that do not belong to a single
     * project: authentication, tasks, projects, notifications and the search
     * index.
     *
     * the schemas of the individual packages are provided by the packages
     * themselves, they are only listed here because the order matters: the
     * project table is extended by the cms, and the search index references
     * the documents.
     *
     * @param \Depage\Db\Pdo $pdo database connection
     *
     * @return void
     **/
    public static function updateBaseSchema(\Depage\Db\Pdo $pdo)
    {
        \Depage\Auth\Auth::updateSchema($pdo);
        \Depage\Tasks\Task::updateSchema($pdo);
        Project::updateSchema($pdo);
        \Depage\Notifications\Notification::updateSchema($pdo);
        \Depage\Search\Indexer::updateSchema($pdo);
    }
    // }}}

    // {{{ updateProjectSchemas()
    /**
     * @brief updateProjectSchemas
     *
     * updates the schema of all, or of a single, project.
     *
     * @param \Depage\Db\Pdo           $pdo               database connection
     * @param \Depage\Cache\Cache|null $cache             cache for the xml documents
     * @param string|null              $projectName       only update this project
     * @param bool                     $updateXmlTemplates also rewrite the xml
     *                                                    templates on disk
     *
     * @return \Depage\Cms\Project[] the projects that were updated
     **/
    public static function updateProjectSchemas(
        \Depage\Db\Pdo $pdo,
        $cache = null,
        $projectName = null,
        $updateXmlTemplates = false
    ) {
        if (!empty($projectName)) {
            $projects = [\Depage\Cms\Project::loadByName($pdo, $cache, $projectName)];
        } else {
            $projects = \Depage\Cms\Project::loadAll($pdo, $cache);
        }

        foreach ($projects as $project) {
            $project->updateProjectSchema($updateXmlTemplates);
        }

        return $projects;
    }
    // }}}

    // {{{ updateAll()
    /**
     * @brief updateAll
     *
     * updates the base schema and the schema of all projects.
     *
     * the two are updated together because they belong together: the project
     * tables reference the authentication tables and the search index
     * references the documents, so migrating one half only can leave the
     * installation in a state that matches neither version.
     *
     * @param \Depage\Db\Pdo           $pdo               database connection
     * @param \Depage\Cache\Cache|null $cache             cache for the xml documents
     * @param string|null              $projectName       only update this project
     * @param bool                     $updateXmlTemplates also rewrite the xml
     *                                                    templates on disk
     *
     * @return \Depage\Cms\Project[] the projects that were updated
     **/
    public static function updateAll(
        \Depage\Db\Pdo $pdo,
        $cache = null,
        $projectName = null,
        $updateXmlTemplates = false
    ) {
        self::updateBaseSchema($pdo);

        return self::updateProjectSchemas($pdo, $cache, $projectName, $updateXmlTemplates);
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
