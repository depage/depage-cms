<?php
/**
 * @file    lib/Cli/Commands/Healthcheck.php
 *
 * healthcheck command of the depage command line interface.
 *
 * runs the websocket health check that is also used by monit. the check
 * itself is a thin script, so it is called instead of being reimplemented
 * here, matching how the serve command starts the long running processes.
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Cli\Commands;

use Depage\Cli\Command;

class Healthcheck extends Command
{
    public $name = "healthcheck";
    public $description = "checks that the websocket server answers, like monit does.";
    public $usage = "healthcheck [ws(s)://host[:port][/path]] [origin]";
    public $options = [
        "url" => "the websocket url, defaults to ws://127.0.0.1:8000/monit",
        "origin" => "the origin header, defaults to https://localhost",
    ];

    // {{{ script
    /**
     * @brief script
     *
     * the health check script that is called.
     *
     * @var string
     */
    protected $script = "/WebSocket/Monit/Healthcheck.php";
    // }}}

    // {{{ needsInstallation()
    /**
     * @brief needsInstallation
     *
     * the check connects to a running websocket server and reads the command
     * line itself, so this command does not load the cms.
     *
     * @return bool
     */
    protected function needsInstallation()
    {
        return false;
    }
    // }}}

    // {{{ execute()
    /**
     * @brief execute
     *
     * @return int exit status of the health check
     */
    protected function execute()
    {
        // this file is in lib/Cli/Commands/, the script is in lib/
        $script = dirname(__DIR__, 2) . $this->script;

        if (!file_exists($script)) {
            $this->say("the script '$script' does not exist.");

            return 1;
        }

        // the arguments the script reads are the two positional ones. they are
        // passed on unchanged and the script falls back to its own defaults
        // when they are missing.
        $args = $this->positional;

        // passthru keeps the output of the script and the exit status is needed
        // to report a failed check, so that the monitoring picks it up
        passthru(
            $this->quote("php") . " " . $this->quote($script) . " " . $this->options($args),
            $status
        );

        return (int) $status;
    }
    // }}}

    // {{{ options()
    /**
     * @brief options
     *
     * builds the arguments that are passed to the script.
     *
     * only the url and the origin are given, the rest of the command line is
     * not handed over, because the script does not understand it.
     *
     * @param array $args positional arguments, the url first and the origin
     *                    second
     *
     * @return string
     */
    protected function options(array $args)
    {
        $argv = [];

        foreach ($args as $arg) {
            $argv[] = $this->quote($arg);
        }

        return implode(" ", $argv);
    }
    // }}}

    // {{{ quote()
    /**
     * @brief quote
     *
     * escapes an argument for the shell.
     *
     * @param string $arg argument
     *
     * @return string
     */
    protected function quote($arg)
    {
        return escapeshellarg((string) $arg);
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
