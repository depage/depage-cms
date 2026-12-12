<?php
/**
 * @file    framework/Log/LogFactory.php
 *
 * factory for the monolog based logger
 *
 * builds a monolog logger from the depage configuration. the logger writes
 * to a log file below the depage logs directory and, if no file can be
 * written, to the php error log instead. the log level can be set through
 * the "log" section of the configuration, e.g.
 *
 *     'log' => array(
 *         'file' => "/var/log/depage.log",
 *         'level' => "warning",
 *     ),
 *
 * when no level is given, the environment decides it: in the production
 * environment only errors and critical messages are logged, in every other
 * environment everything is. an explicit level always wins over the
 * environment default.
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Log;

use Monolog\Formatter\LineFormatter;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;

class LogFactory
{
    // {{{ default config
    protected static $defaults = array(
        'file' => "",
        'level' => "debug",
    );
    // }}}

    // {{{ envLevel
    /**
     * @brief envLevel
     *
     * the default log level depends on the environment: in production only
     * errors and critical messages are logged, in development everything is.
     *
     * the environment is read from the configuration of the installation, so
     * that the same code logs verbosely on a development machine and quietly
     * on a production server. the result is cached, because the configuration
     * is read once and does not change during a request.
     *
     * @return string the default log level for this environment
     */
    protected static function envLevel()
    {
        static $level = null;

        if ($level === null) {
            $level = self::$defaults['level'];

            try {
                // the configuration is read the same way the runner reads it,
                // so that the url the process runs with selects the section of
                // the configuration, including its environment
                $configFile = \Depage\Depage\Runner::getConfigPath();

                if (file_exists($configFile)) {
                    $conf = new \Depage\Config\Config();
                    $conf->readConfig($configFile);

                    if (($conf->env ?? null) === "production") {
                        $level = "error";
                    }
                }
            } catch (\Throwable $e) {
                // a configuration that cannot be read falls back to the
                // default, logging is never the reason a request fails
            }
        }

        return $level;
    }
    // }}}

    // {{{ factory()
    /**
     * builds a logger for the given channel
     *
     * the level defaults to the one of the environment, see envLevel(). an
     * explicit "level" in the options wins over it, so that a configuration
     * can always be more verbose than the environment default.
     *
     * @param   $options (array) named options for the logger
     * @param   $channel (string) name of the channel, used to identify the
     *                      log messages of different parts of the system
     *
     * @return  \Monolog\Logger
     */
    public static function factory($options = array(), $channel = "depage")
    {
        $conf = new \Depage\Config\Config($options);

        // an explicit level in the options wins, otherwise the environment
        // decides the default
        $defaults = self::$defaults;
        if (!isset($conf->level) || $conf->level === null) {
            $defaults['level'] = self::envLevel();
        }

        $options = $conf->getFromDefaults($defaults);

        $logger = new Logger($channel);

        $handler = self::createHandler($options);
        $logger->pushHandler($handler);

        return $logger;
    }
    // }}}
    // {{{ createHandler()
    /**
     * creates the handler for the configured log file
     *
     * if the file cannot be created or written to, the php error log is used
     * instead, so that logging never fails silently.
     *
     * @param   $options (object) logger options
     *
     * @return  \Monolog\Handler\HandlerInterface
     */
    protected static function createHandler($options)
    {
        $file = $options->file;

        if (empty($file)) {
            $file = DEPAGE_LOGS_PATH . "depage.log";
        }

        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            // the log directory could not be created, use the php error log
            return self::createErrorLogHandler($options);
        }

        if (!is_writable($dir)) {
            return self::createErrorLogHandler($options);
        }

        $handler = new StreamHandler($file, self::toLevel($options->level));
        $handler->setFormatter(self::createFormatter());

        return $handler;
    }
    // }}}
    // {{{ createErrorLogHandler()
    /**
     * creates a handler that writes to the php error log
     *
     * @param   $options (object) logger options
     *
     * @return  \Monolog\Handler\ErrorLogHandler
     */
    protected static function createErrorLogHandler($options)
    {
        $handler = new ErrorLogHandler(ErrorLogHandler::OPERATING_SYSTEM, self::toLevel($options->level));
        $handler->setFormatter(self::createFormatter());

        return $handler;
    }
    // }}}
    // {{{ createFormatter()
    /**
     * creates the line formatter for the handlers
     *
     * the format is kept close to the one the deprecated Depage\Log\Log
     * class produced: "[date] [channel.level] message"
     *
     * @return  \Monolog\Formatter\LineFormatter
     */
    protected static function createFormatter()
    {
        return new LineFormatter(
            "[%datetime%] [%channel%.%level_name%] %message%\n",
            "c",
            true,
            true
        );
    }
    // }}}
    // {{{ toLevel()
    /**
     * converts a log level name to the monolog level
     *
     * @param   $level (string) level name
     *
     * @return  int
     */
    protected static function toLevel($level)
    {
        $level = strtolower((string) $level);

        return defined("Monolog\Logger::" . strtoupper($level))
            ? constant("Monolog\Logger::" . strtoupper($level))
            : Logger::DEBUG;
    }
    // }}}
    // {{{ traceLogger()
    /**
     * builds the logger for the transform trace
     *
     * the trace is written to a separate file in the logs directory, not to
     * the web server's error log, so that it can be switched on per request
     * (DEPAGE_TRANSFORM_TRACE=1) without flooding the error log and can be
     * tailed on its own. it is never written to depage.log either, so the
     * regular application log stays readable.
     *
     * @return \Monolog\Logger
     */
    public static function traceLogger()
    {
        return self::factory([
            'file' => DEPAGE_LOGS_PATH . "transform-trace.log",
            'level' => 'debug',
        ], "transform-trace");
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
