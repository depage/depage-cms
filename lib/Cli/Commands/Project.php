<?php
/**
 * @file    lib/Cli/Commands/Project.php
 *
 * project command of the depage command line interface.
 *
 * the subcommands mirror the operations the cms ui and the api expose for a
 * single project. they call the project directly instead of going through the
 * api, which is bound to a request and to a logged in user.
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Cli\Commands;

use Depage\Cli\Command;

class Project extends Command
{
    public $name = "project";
    public $description = "runs a command on a single project.";
    public $usage = "project <list|info|update|css|cache|library> [project] [options]";
    public $options = [
        "list" => "lists the projects",
        "info <project>" => "shows the project and its paths",
        "update <project>" => "updates the schema and syncs the file library",
        "css <project>" => "regenerates the colorscheme stylesheets",
        "cache <project>" => "clears the transform and xmldb caches",
        "library <project>" => "syncs the file library of the project",
        "--xml-templates" => "with update: also rewrite the xml templates",
    ];

    // {{{ execute()
    /**
     * @brief execute
     *
     * @return int
     */
    protected function execute()
    {
        $action = array_shift($this->positional);

        switch ($action) {
            case null:
            case "list":
                return $this->list();
            case "info":
                return $this->info();
            case "update":
                return $this->update();
            case "css":
                return $this->css();
            case "cache":
                return $this->cache();
            case "library":
                return $this->library();
            default:
                $this->say("unknown command '$action'.");
                $this->help();

                return 1;
        }
    }
    // }}}

    // {{{ list()
    /**
     * @brief list
     *
     * @return int
     */
    protected function list()
    {
        $projects = \Depage\Cms\Project::loadAll($this->pdo, $this->xmldbCache());

        if (empty($projects)) {
            $this->say("there are no projects.");

            return 0;
        }

        foreach ($projects as $project) {
            $this->say(sprintf(
                "%-24s %s",
                $project->name,
                $project->fullname
            ));
        }

        return 0;
    }
    // }}}

    // {{{ info()
    /**
     * @brief info
     *
     * @return int
     */
    protected function info()
    {
        $project = $this->project();

        $this->say("name:     " . $project->name);
        $this->say("fullname: " . $project->fullname);
        $this->say("path:     " . $project->getProjectPath());

        // the languages and the templates are read from the documents of the
        // project, which are not there before the project has been set up
        foreach ([
            "languages" => function () use ($project) {
                return implode(", ", array_keys($project->getLanguages()));
            },
            "templates" => function () use ($project) {
                return implode(", ", $project->getXslTemplates());
            },
        ] as $label => $read) {
            try {
                $this->say(str_pad($label . ":", 11) . $read());
            } catch (\Throwable $e) {
                // the message of a database error contains the query, which
                // would take over the output
                $reason = strtok($e->getMessage(), "\n");

                $this->say(str_pad($label . ":", 11) . "(not available: $reason)");
            }
        }

        return 0;
    }
    // }}}

    // {{{ update()
    /**
     * @brief update
     *
     * @return int
     */
    protected function update()
    {
        $project = $this->project();
        $updateXmlTemplates = isset($this->args["xml-templates"]);

        \Depage\Cms\Setup::updateBaseSchema($this->pdo);
        $project->updateProjectSchema($updateXmlTemplates);

        $library = new \Depage\Cms\FileLibrary($this->pdo, $project);
        $library->syncLibrary();

        $this->say("updated '$project->name'.");

        return 0;
    }
    // }}}

    // {{{ css()
    /**
     * @brief css
     *
     * @return int
     */
    protected function css()
    {
        $project = $this->project();

        $project->generateCss();

        $this->say("generated the stylesheets of '$project->name'.");

        return 0;
    }
    // }}}

    // {{{ cache()
    /**
     * @brief cache
     *
     * @return int
     */
    protected function cache()
    {
        $project = $this->project();

        $project->clearTransformCache();

        // the xmldb cache is keyed by the prefix of the project
        $this->xmldbCache()->delete(
            $this->pdo->prefix . "_proj_{$project->name}_xmldocs/"
        );

        $this->say("cleared the caches of '$project->name'.");

        return 0;
    }
    // }}}

    // {{{ library()
    /**
     * @brief library
     *
     * @return int
     */
    protected function library()
    {
        $project = $this->project();

        $library = new \Depage\Cms\FileLibrary($this->pdo, $project);
        $library->syncLibrary();

        $this->say("synced the file library of '$project->name'.");

        return 0;
    }
    // }}}

    // {{{ project()
    /**
     * @brief project
     *
     * loads the project that is named on the command line.
     *
     * @return \Depage\Cms\Project
     */
    protected function project()
    {
        $name = array_shift($this->positional);

        if (empty($name)) {
            throw new \Exception("no project given.");
        }

        $project = \Depage\Cms\Project::loadByName(
            $this->pdo,
            $this->xmldbCache(),
            $name
        );

        if (empty($project)) {
            throw new \Exception("there is no project '$name'.");
        }

        return $project;
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
