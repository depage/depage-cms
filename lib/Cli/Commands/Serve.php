<?php
/**
 * @file    lib/Cli/Commands/Serve.php
 *
 * serve command of the depage command line interface.
 *
 * starts the long running processes of the cms. they are thin scripts that
 * only wire the packages up with the configuration, so they are called
 * instead of being reimplemented here.
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Cli\Commands;

use Depage\Cli\Command;

class Serve extends Command
{
    public $name = "serve";
    public $description = "starts one of the long running processes.";
    public $usage = "serve <websocket|taskrunner|scheduler|all> [options]";
    public $options = [
        "websocket" => "the websocket server",
        "taskrunner" => "runs the queued tasks",
        "scheduler" => "schedules the recurring tasks",
        "all" => "runs all three, the output is interleaved",
    ];

    // {{{ scripts
    /**
     * @brief scripts
     *
     * the scripts that are started, by name.
     *
     * @var array
     */
    protected $scripts = [
        "websocket" => "/WebSocket/Server.php",
        "taskrunner" => "/Tasks/TaskRunner.php",
        "scheduler" => "/Cms/Scheduler.php",
    ];
    // }}}

    // {{{ needsInstallation()
    /**
     * @brief needsInstallation
     *
     * the scripts are started as their own process and read the installation
     * themselves, so this command does not load the cms.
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
     * @return int
     */
    protected function execute()
    {
        $what = array_shift($this->positional);

        if (empty($what)) {
            $this->help();

            return 1;
        }

        $names = $what === "all"
            ? array_keys($this->scripts)
            : [$what];

        foreach ($names as $name) {
            if (!isset($this->scripts[$name])) {
                $this->say("unknown process '$name'.");
                $this->help();

                return 1;
            }
        }

        $status = 0;

        foreach ($names as $name) {
            $status = max($status, $this->start($name));
        }

        return $status;
    }
    // }}}

    // {{{ start()
    /**
     * @brief start
     *
     * starts one process. the scripts read their options from the command
     * line, so the installation root and the url of the configuration are
     * passed on.
     *
     * @param string $name name of the process
     *
     * @return int exit status
     */
    protected function start($name)
    {
        // this file is in lib/Cli/Commands/, the scripts are in lib/
        $script = dirname(__DIR__, 2) . $this->scripts[$name];

        if (!file_exists($script)) {
            $this->say("the script '$script' does not exist.");

            return 1;
        }

        $this->say("starting $name");

        // passthru keeps the output of the process, and the exit status is
        // needed to report a crashed process
        passthru($this->quote("php") . " " . $this->quote($script) . " " . $this->options(), $status);

        return (int) $status;
    }
    // }}}

    // {{{ options()
    /**
     * @brief options
     *
     * builds the options that are passed to the process.
     *
     * @return string
     */
    protected function options()
    {
        $options = [];

        foreach (["dp-path", "conf-url"] as $name) {
            if (isset($this->args[$name]) && $this->args[$name] !== true) {
                $options[] = "--" . $name . "=" . $this->args[$name];
            }
        }

        return implode(" ", array_map([$this, "quote"], $options));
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
