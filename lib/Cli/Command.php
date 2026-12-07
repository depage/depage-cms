<?php
/**
 * @file    lib/Cli/Command.php
 *
 * base class of the depage command line interface.
 *
 * the commands are plain methods, they are called by the dispatcher in
 * bin/depage. the base class only handles the parts that every command needs:
 * the options, the connection to the database and the output.
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Cli;

abstract class Command
{
    // {{{ variables
    /** @var string name of the command, as it is called on the command line */
    public $name = "";

    /** @var string one line description, shown in the help */
    public $description = "";

    /** @var string usage of the command, shown in the help */
    public $usage = "";

    /** @var array long options with a description, shown in the help */
    public $options = [];

    /** @var \Depage\Config\Config configuration of the installation */
    protected $conf;

    /** @var \Depage\Db\Pdo database connection */
    protected $pdo;

    /** @var array named options of this invocation */
    protected $args = [];

    /** @var array remaining positional arguments */
    protected $positional = [];

    /** @var resource output, defaults to STDOUT */
    protected $out;
    // }}}

    // {{{ constructor
    /**
     * @brief __construct
     *
     * @param resource|null $out output stream, mainly to make the output
     *                           testable
     */
    public function __construct($out = null)
    {
        $this->out = $out ?: STDOUT;
    }
    // }}}

    // {{{ run()
    /**
     * @brief run
     *
     * parses the options and calls the command.
     *
     * @param array $argv arguments without the script name
     *
     * @return int exit status
     */
    public function run(array $argv)
    {
        // the options of the installation are given to the command as well,
        // so that --dp-path can be written before the command
        $this->args = \Depage\Cli\Application::globalOptions();

        list($parsed, $this->positional) = $this->parseArgv($argv);

        $this->args = array_merge($this->args, $parsed);

        if (isset($this->args["help"]) || isset($this->args["h"])) {
            $this->help();

            return 0;
        }

        // a command that does not need the installation says so, so that its
        // help can be shown without a configured database
        if (!$this->needsInstallation()) {
            try {
                return (int) $this->execute();
            } catch (\Throwable $e) {
                $this->error($e);

                return 1;
            }
        }

        try {
            $this->init();

            return (int) $this->execute();
        } catch (\Throwable $e) {
            $this->error($e);

            return 1;
        }
    }
    // }}}

    // {{{ needsInstallation()
    /**
     * @brief needsInstallation
     *
     * whether the command reads the configuration or the database.
     *
     * only the commands that do not need the installation are run without
     * loading it, because loading it fails when the path of the installation
     * cannot be determined, and the help of a command should not fail
     * because of that.
     *
     * @return bool
     */
    protected function needsInstallation()
    {
        return true;
    }
    // }}}

    // {{{ parseArgv()
    /**
     * @brief parseArgv
     *
     * parses "--option value", "--option=value" and positional arguments.
     *
     * the syntax is the one the rest of the cms uses, so that the options are
     * spelled the same no matter which entry point is called.
     *
     * @param array $argv arguments without the script name
     *
     * @return array named options and positional arguments
     */
    protected function parseArgv(array $argv)
    {
        $named = [];
        $other = [];

        for ($i = 0, $j = count($argv); $i < $j; $i++) {
            $arg = $argv[$i];

            if ($arg === "--") {
                // everything after the separator is positional
                foreach (array_slice($argv, $i + 1) as $rest) {
                    $other[] = $rest;
                }
                break;
            }

            if (substr($arg, 0, 2) === "--") {
                $pos = strpos($arg, "=");

                if ($pos !== false) {
                    $named[substr($arg, 2, $pos - 2)] = substr($arg, $pos + 1);
                } else {
                    $key = substr($arg, 2);

                    if ($i + 1 < $j && $argv[$i + 1][0] !== "-") {
                        $named[$key] = $argv[$i + 1];
                        $i++;
                    } else {
                        $named[$key] = true;
                    }
                }
            } else {
                $other[] = $arg;
            }
        }

        return [$named, $other];
    }
    // }}}

    // {{{ init()
    /**
     * @brief init
     *
     * connects to the database. the connection is lazy in \Depage\Db\Pdo, so
     * this does not fail when the database is down; the commands that do not
     * need a database are not affected by that.
     *
     * @return void
     */
    protected function init()
    {
        if (isset($this->pdo)) {
            return;
        }

        $this->conf = \Depage\Cli\Bootstrap::config($this->args);

        $this->pdo = new \Depage\Db\Pdo(
            $this->conf->db->dsn,
            $this->conf->db->user,
            $this->conf->db->password,
            ["prefix" => $this->conf->db->prefix]
        );
    }
    // }}}

    // {{{ execute()
    /**
     * @brief execute
     *
     * runs the command.
     *
     * @return int|void exit status, defaults to 0
     */
    abstract protected function execute();
    // }}}

    // {{{ xmldbCache()
    /**
     * @brief xmldbCache
     *
     * cache for the xml documents, as it is configured for the installation.
     *
     * @return \Depage\Cache\Cache
     */
    protected function xmldbCache()
    {
        return \Depage\Cache\Cache::factory("xmldb", [
            "disposition" => $this->conf->cache->xmldb->disposition ?? "file",
            "host" => $this->conf->cache->xmldb->host ?? "",
        ]);
    }
    // }}}

    // {{{ help()
    /**
     * @brief help
     *
     * writes the usage of the command.
     *
     * @return void
     */
    public function help()
    {
        $this->write($this->description . "\n");
        $this->write("\n");
        $this->write("usage:\n");
        $this->write("  depage " . ($this->usage ?: $this->name) . "\n");

        if (!empty($this->options)) {
            $this->write("\noptions:\n");
            $width = 0;

            foreach ($this->options as $option => $description) {
                $width = max($width, strlen($option));
            }

            foreach ($this->options as $option => $description) {
                $this->write(
                    "  " . str_pad($option, $width + 2) . $description . "\n"
                );
            }
        }
    }
    // }}}

    // {{{ write()
    /**
     * @brief write
     *
     * @param string $text text to write
     *
     * @return void
     */
    protected function write($text)
    {
        fwrite($this->out, $text);
    }
    // }}}

    // {{{ say()
    /**
     * @brief say
     *
     * writes a line of output.
     *
     * @param string $text text to write
     *
     * @return void
     */
    protected function say($text)
    {
        $this->write($text . "\n");
    }
    // }}}

    // {{{ error()
    /**
     * @brief error
     *
     * writes an error and, outside the production environment, the trace.
     *
     * @param \Throwable $e the error
     *
     * @return void
     */
    protected function error($e)
    {
        $this->write("error: " . $e->getMessage() . "\n");

        // the environment is only known once the configuration has been read,
        // a command that fails before that shows the trace
        $env = isset($this->conf) ? ($this->conf->env ?? null) : null;

        if ($env !== "production") {
            $this->write(
                $e->getFile() . ":" . $e->getLine() . "\n" . $e->getTraceAsString() . "\n"
            );
        }
    }
    // }}}

    // {{{ option()
    /**
     * @brief option
     *
     * gets a named option.
     *
     * @param string      $name    name of the option
     * @param string|null $default value to return when the option is not set
     *
     * @return mixed
     */
    protected function option($name, $default = null)
    {
        if (!isset($this->args[$name]) || $this->args[$name] === true) {
            return $default;
        }

        return $this->args[$name];
    }
    // }}}

    // {{{ confirm()
    /**
     * @brief confirm
     *
     * asks whether to continue. the answer is read from the terminal, so a
     * command that is run unattended has to be given --yes.
     *
     * @param string $question the question
     *
     * @return bool whether to continue
     */
    protected function confirm($question)
    {
        if (isset($this->args["yes"]) || isset($this->args["force"])) {
            return true;
        }

        $this->say($question . " [y/N] ");

        $answer = strtolower(trim((string) fgets(STDIN)));

        return $answer === "y" || $answer === "yes";
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
