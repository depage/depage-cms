<?php
/**
 * @file    framework/log/log.php
 *
 * depage log module
 *
 * deprecated shim around monolog. the class keeps the old interface so that
 * existing code keeps working, but the implementation is now provided by
 * monolog through Depage\Log\LogFactory.
 *
 * copyright (c) 2002-2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Log;

/**
 * @deprecated use \Monolog\Logger directly, or Depage\Log\LogFactory to
 *             build one from the depage configuration.
 */
class Log
{
    // {{{ default config
    protected $defaults = array(
        'file' => "",
        'mail' => "",
    );
    protected $conf;
    protected $options;
    protected $logger;
    // }}}

    // {{{ constructor
    /**
     * automatically loads classes from the framework or the private modules
     *
     * @param   $options (array) named options for base class
     *
     * @return  null
     */
    public function __construct($options = NULL) {
        $conf = new \Depage\Config\Config($options);
        $this->options = $conf->getFromDefaults($this->defaults);

        if (empty($this->options->file)) {
            $this->options->setConfig(['file' => DEPAGE_PATH . "logs/depage.log"]);
        }

        $this->logger = LogFactory::factory(
            ['file' => $this->options->file],
            "depage"
        );
    }
    // }}}
    // {{{ getMessage
    /**
     * get log message based on given data
     *
     * @param   $arg (var) text, array or object to log
     *
     * @return  null
     */
    public function getMessage($arg) {
        $message = "";

        if (gettype($arg) != 'string') {
            ob_start();

            if (is_object($arg)) {
                $obj = $arg;

                if ($obj instanceof \DOMDocument) {
                    echo "XPath: {$obj->getNodePath()}\n".$obj->saveXML($obj);
                } else if ($obj instanceof \DOMElement) {
                    echo "XPath: {$obj->getNodePath()}\n".$obj->ownerDocument->saveXML($obj);
                } else if ($obj instanceof \DOMAttr) {
                    echo "XPath: {$obj->getNodePath()}\n".$obj->ownerDocument->saveXML($obj);
                } else if ($obj instanceof \DOMNodeList) {
                    for ($i = 0; $i < $obj->length; $i++) {
                        echo "Item #$i, XPath: {$obj->item($i)->getNodePath()}\n".  "{$obj->item($i)->ownerDocument->saveXML($obj->item($i))}\n";
                    }
                } else {
                    print_r($obj);
                }
            } else {
                print_r($arg);
            }

            $message .= ob_get_contents();
            ob_end_clean();
        } else {
            $message .= $arg;
        }

        $message = str_replace("\n", "\n    ", rtrim($message, "\n"));

        return $message;
    }
    // }}}
    // {{{ log
    /**
     * log a message
     *
     * @param   $arg (var) text, array or object to log
     * @param   $type (string) type of the log message
     *
     * @return  null
     */
    public function log($arg, $type = "debug") {
        $message = $this->getMessage($arg);

        // the old class wrote everything as "debug"; map the common types
        // onto monolog levels so that the log level filtering works
        $levels = [
            "debug" => \Monolog\Logger::DEBUG,
            "info" => \Monolog\Logger::INFO,
            "notice" => \Monolog\Logger::NOTICE,
            "warning" => \Monolog\Logger::WARNING,
            "warn" => \Monolog\Logger::WARNING,
            "error" => \Monolog\Logger::ERROR,
            "critical" => \Monolog\Logger::CRITICAL,
            "alert" => \Monolog\Logger::ALERT,
            "emergency" => \Monolog\Logger::EMERGENCY,
        ];
        $level = $levels[strtolower((string) $type)] ?? \Monolog\Logger::DEBUG;

        $this->logger->log($level, $message);
    }
    // }}}
    // {{{ backtrace
    /**
     * logs a backtrace of current call
     *
     * @param   $type (string) type of the log message
     *
     * @return  null
     */
    public function backtrace($type = "debug") {
        ob_start();

        debug_print_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS);

        $message = ob_get_contents();
        ob_end_clean();

        $this->log($message, $type);
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
