<?php
/**
 * @file    lib/Cli/Bootstrap.php
 *
 * boots the cms for the command line interface.
 *
 * the cms keeps the paths of an installation in constants, which are defined
 * when lib/Depage/Runner.php is loaded. the constants are needed by almost
 * every command, so loading the runner is the first thing the cli does.
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Cli;

class Bootstrap
{
    // {{{ runner()
    /**
     * @brief runner
     *
     * loads the cms and reads the configuration.
     *
     * the installation root is looked up the same way the front controller
     * does it, with the difference that it can be given explicitly, because
     * a command is often run from a directory that is not the docroot.
     *
     * @param array $options named options of the invocation, --dp-path and
     *                       --conf-url are taken from here
     *
     * @return \Depage\Depage\Runner
     */
    public static function runner(array $options = [])
    {
        static $runner;

        if (isset($runner)) {
            return $runner;
        }

        require_once(dirname(__DIR__, 2) . "/vendor/autoload.php");
        require_once(dirname(__DIR__) . "/Depage/Runner.php");

        // the runner reads its options from $_SERVER['argv'], so the options
        // of this invocation are put there
        $argv = $_SERVER['argv'] ?? [];
        array_shift($argv);

        foreach ($options as $name => $value) {
            if (in_array($name, ["dp-path", "conf-url"], true) && $value !== true) {
                $argv[] = "--" . $name . "=" . $value;
            }
        }

        $_SERVER['argv'] = array_merge([$argv[0] ?? "depage"], $argv);

        $runner = new \Depage\Depage\Runner();

        return $runner;
    }
    // }}}

    // {{{ config()
    /**
     * @brief config
     *
     * gets the configuration of the installation.
     *
     * @param array $options named options of the invocation
     *
     * @return \Depage\Config\Config
     */
    public static function config(array $options = [])
    {
        return self::runner($options)->conf;
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
