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

    // {{{ factory()
    /**
     * builds a logger for the given channel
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
        $options = $conf->getFromDefaults(self::$defaults);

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
            $file = DEPAGE_PATH . "logs/depage.log";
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
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
