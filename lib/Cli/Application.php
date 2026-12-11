<?php
/**
 * @file    lib/Cli/Application.php
 *
 * dispatcher of the depage command line interface.
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Cli;

class Application
{
    // {{{ commands
    /**
     * @brief commands
     *
     * the available commands, by the name they are called.
     *
     * @var array
     */
    protected $commands = [
        "updateschema" => Commands\UpdateSchema::class,
        "project" => Commands\Project::class,
        "serve" => Commands\Serve::class,
        "healthcheck" => Commands\Healthcheck::class,
    ];

    /** @var array options that describe the installation and may be given before the command */
    protected static $globalOptions = ["dp-path", "conf-url"];

    /** @var array the installation options of this invocation */
    protected static $global = [];
    // }}}

    // {{{ globalOptions()
    /**
     * @brief globalOptions
     *
     * gets the options that describe the installation.
     *
     * the commands read them from here, because the options may be given
     * before the command name and are therefore not part of their own
     * arguments.
     *
     * @return array
     */
    public static function globalOptions()
    {
        return self::$global;
    }
    // }}}

    // {{{ run()
    /**
     * @brief run
     *
     * @param array $argv arguments without the script name
     *
     * @return int exit status
     */
    public function run(array $argv)
    {
        // the options of the installation may be written before the command,
        // which is where --dp-path usually goes
        self::$global = $this->extractGlobalOptions($argv);

        $name = array_shift($argv);

        if (empty($name) || in_array($name, ["help", "--help", "-h"], true)) {
            $this->help();

            return empty($name) ? 1 : 0;
        }

        if (isset($this->commands[$name])) {
            $class = $this->commands[$name];

            return (new $class())->run($argv);
        }

        $this->say("unknown command '$name'.");
        $this->help();

        return 1;
    }
    // }}}

    // {{{ extractGlobalOptions()
    /**
     * @brief extractGlobalOptions
     *
     * takes the options that belong to the installation out of the list of
     * arguments, so that they may be written before the command.
     *
     * @param array $argv arguments after the command name
     *
     * @return array the installation options
     */
    protected function extractGlobalOptions(array &$argv)
    {
        $global = [];

        foreach (self::$globalOptions as $name) {
            foreach ($argv as $key => $arg) {
                $prefix = "--$name=";

                if (is_string($arg) && strpos($arg, $prefix) === 0) {
                    $global[$name] = substr($arg, strlen($prefix));
                    unset($argv[$key]);
                } elseif ($arg === "--$name") {
                    $global[$name] = $argv[$key + 1] ?? true;
                    unset($argv[$key], $argv[$key + 1]);
                }
            }
        }

        // the arguments are renumbered, the commands read them positionally
        $argv = array_values($argv);

        return $global;
    }
    // }}}

    // {{{ help()
    /**
     * @brief help
     *
     * writes the list of commands.
     *
     * @return void
     */
    public function help()
    {
        $this->say("depage " . self::version());
        $this->say("");
        $this->say("usage: depage <command> [options]");
        $this->say("");
        $this->say("commands:");

        $width = 0;

        foreach ($this->commands as $name => $class) {
            $width = max($width, strlen($name));
        }

        foreach ($this->commands as $name => $class) {
            $command = new $class();

            $this->say(
                "  " . str_pad($name, $width + 2) . $command->description
            );
        }

        $this->say("");
        $this->say("run 'depage <command> --help' for the options of a command.");
    }
    // }}}

    // {{{ version()
    /**
     * @brief version
     *
     * gets the version of the cms.
     *
     * the version is read from the version file and not from the runner, so
     * that the help can be shown without loading the runner. loading the
     * runner requires a valid installation root, and asking for the help
     * should not fail because of that.
     *
     * @return string|null
     */
    protected static function version()
    {
        static $version = false;

        if ($version === false) {
            $file = dirname(__DIR__) . "/Depage/version.txt";

            $version = file_exists($file) ? trim(file_get_contents($file)) : "unknown";
        }

        return $version;
    }
    // }}}

    // {{{ say()
    /**
     * @brief say
     *
     * @param string $text text to write
     *
     * @return void
     */
    protected function say($text)
    {
        fwrite(STDOUT, $text . "\n");
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
