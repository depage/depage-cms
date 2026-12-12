<?php

namespace Depage\Cms\Xslt;

/*
 * Allows to register php functions with xsl processor to be called inside of the
 * context of a given object instead of just statically.
 */
class FuncDelegate {
    protected static $functions = [];

    // {{{ lastCalled
    /**
     * name of the last xsl function that was called
     *
     * recorded for diagnostics only: when a transform ends without a libxml
     * message the last callback names the part of the template that was being
     * evaluated.
     *
     * @var string|null
     */
    protected static $lastCalled = null;
    // }}}

    // {{{ registeredNames
    /**
     * names of the registered xsl functions
     *
     * used for diagnostics: when a transform fails without a libxml message,
     * a missing callback is a likely cause, so the registered names are
     * logged with the failure.
     *
     * @return array
     */
    public static function registeredNames()
    {
        return array_keys(self::$functions);
    }
    // }}}
    // {{{ lastCalled
    /**
     * the last xsl function that was called
     *
     * libxslt can abort a transform without a libxml message, for example
     * when a callback misbehaves or aborts the process mid-way. the last
     * entered callback tells which part of the template was being evaluated.
     *
     * @return string|null
     */
    public static function lastCalled()
    {
        return self::$lastCalled;
    }
    // }}}
    // {{{ resetFunctions
    /**
     * reset
     *
     * resets all registered functions
     *
     * @access public
     * @return void
     */
    public static function resetFunctions() {
        self::$functions = [];
    }
    // }}}
    // {{{ registerFunctions()
    public static function registerFunctions($proc, Array $functions = array())
    {
        $class = get_called_class();
        static::$functions += $functions;

        $names = [];
        foreach ($functions as $name => $func) {
            if (is_callable($func)) {
                $names[] = __CLASS__ . "::" . $name;
            } else {
                // @todo exception or warning?
            }
        }
        $proc->registerPHPFunctions($names);
    }
    // }}}
    // {{{ __callStatic()
    public static function __callStatic($name, $parameters = [])
    {
        self::$lastCalled = $name;

        if (isset(static::$functions[$name]) && is_callable(static::$functions[$name])) {
            try {
                return call_user_func_array(static::$functions[$name], $parameters);
            } catch (\Throwable $e) {
                // the xsl function that lead to the php call and its
                // arguments, so that the failing template can be found in
                // the log
                $log = \Depage\Log\LogFactory::factory([], "transformer");
                $log->error(
                    "XSL function '{$name}' failed: {$e->getMessage()}",
                    [
                        'function' => $name,
                        'arguments' => $parameters,
                        'exception' => $e,
                    ]
                );

                throw $e;
            }
        } else {
            // an unregistered function is a mistake in the template, not a
            // condition the page can recover from: report it as an error
            // instead of dumping it into the output
            $log = \Depage\Log\LogFactory::factory([], "transformer");
            $log->error("XSL function '{$name}' is not callable");

            throw new \Exception("XSL function '{$name}' is not callable");
        }
    }
    // }}}

}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
