<?php
/**
 * @file    lib/Cli/Commands/UpdateSchema.php
 *
 * updateschema command of the depage command line interface.
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Cli\Commands;

use Depage\Cli\Command;

class UpdateSchema extends Command
{
    public $name = "updateschema";
    public $description = "updates the database schema of the installation.";
    public $usage = "updateschema [options]";
    public $options = [
        "--project=NAME" => "only update this project instead of all of them",
        "--xml-templates" => "also rewrite the xml templates of the projects",
    ];

    // {{{ execute()
    /**
     * @brief execute
     *
     * @return int
     */
    protected function execute()
    {
        $projectName = $this->option("project");
        $updateXmlTemplates = isset($this->args["xml-templates"]);

        if ($updateXmlTemplates &&
            !$this->confirm("this rewrites the xml templates of the projects on disk. continue?")
        ) {
            $this->say("aborted.");

            return 1;
        }

        // the base and the project schemas belong together, they are updated
        // in one run so that the installation cannot end up between the two
        $projects = \Depage\Cms\Setup::updateAll(
            $this->pdo,
            $this->xmldbCache(),
            $projectName,
            $updateXmlTemplates
        );

        $this->say("updated the schema of " . count($projects) . " project(s).");

        if ($updateXmlTemplates) {
            $this->say("updated the xml templates.");
        }

        return 0;
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
