<?php

namespace Depage\Redirector {

/**
 * brief Redirector
 * Class Redirector
 */
class Redirector
{
    /**
     * @brief languages
     **/
    protected $languages = [];

    /**
     * @brief pages
     **/
    protected $pages = [];

    /**
     * @brief alternatePages
     **/
    protected $alternatePages = [];

    /**
     * @brief pageTree
     **/
    protected $pageTree = [];

    /**
     * @brief aliases
     **/
    protected $aliases = [];

    /**
     * @brief rootAliases
     **/
    protected $rootAliases = [];

    /**
     * @brief baseUrl
     **/
    protected $baseUrl = "";

    /**
     * @brief host
     **/
    protected $host = "";

    /**
     * @brief scheme
     **/
    protected $scheme = "http";

    /**
     * @brief port
     **/
    protected $port = 80;

    /**
     * @brief basePath
     **/
    protected $basePath = "/";

    /**
     * @brief lang
     **/
    protected $lang = "";

    // {{{ __construct()
    /**
     * @brief __construct
     *
     * @param mixed
     * @return void
     **/
    public function __construct($baseUrl = "")
    {
        if (!empty($baseUrl)) {
            $this->setBaseUrl($baseUrl);
        }
    }
    // }}}

    // {{{ setLanguages()
    /**
     * @brief setLanguages
     *
     * @param mixed $
     * @return void
     **/
    public function setLanguages($languages)
    {
        $this->languages = $languages;

        return $this;
    }
    // }}}
    // {{{ setPages()
    /**
     * @brief setPages
     *
     * @param mixed $
     * @return void
     **/
    public function setPages($pages)
    {
        $this->pages = $pages;

        // sort folders and pages into hierarchical tree structure
        foreach ($this->pages as $page) {
            $node = &$this->pageTree;
            $parts = explode("/", trim($page, "/"));

            foreach ($parts as $part) {
                if (!isset($node[$part])) {
                    $node[$part] = [];
                }
                $node = &$node[$part];
            }
        }

        return $this;
    }
    // }}}
    // {{{ setAlternatePages()
    /**
     * @brief setAlternatePages
     *
     * @param mixed $urls
     * @return void
     **/
    public function setAlternatePages($urls)
    {
        $this->alternatePages = $urls;
    }
    // }}}
    // {{{ setAliases()
    /**
     * @brief setAliases
     *
     * @param mixed $
     * @return void
     **/
    public function setAliases($aliases)
    {
        $this->aliases = $aliases;

        return $this;
    }
    // }}}
    // {{{ setRootAliases()
    /**
     * @brief setRootAliases
     *
     * @param mixed $aliases
     * @return void
     **/
    public function setRootAliases($aliases)
    {
        $this->rootAliases = $aliases;

        return $this;

    }
    // }}}
    // {{{ setBaseUrl()
    /**
     * @brief setBaseUrl
     *
     * @param mixed $
     * @return void
     **/
    public function setBaseUrl($url)
    {
        $this->baseUrl = $url;

        $parts = parse_url($this->baseUrl);

        $this->scheme = !empty($parts['scheme']) ? $parts['scheme'] : "";
        $this->host = !empty($parts['host']) ? $parts['host'] : "";
        $this->port = !empty($parts['port']) ? $parts['port'] : "";
        $this->basePath = !empty($parts['path']) ? $parts['path'] : "/";

        if (substr($this->basePath, -1) != "/") {
            $this->basePath .= "/";
        }

        return $this;
    }
    // }}}

    // {{{ parseRequestUri()
    /**
     * @brief parseRequestUri
     *
     * @param mixed $
     * @return void
     **/
    protected function parseRequestUri($requestUri)
    {
        if ($this->basePath != "/") {
            // remove basePath from request
            // @todo throw error if request does not start with basePath?
            $request = substr($requestUri, strlen($this->basePath) - 1);
        } else {
            $request = $requestUri;
        }

        $request = explode("/", $request);

        if (isset($request[1]) && strlen($request[1]) == 2) {
            // assume its a lang identifier if strlen is 2
            $this->lang = array_splice($request, 1, 1)[0];
        }
        if (!in_array($this->lang, $this->languages)) {
            $this->lang = "";
        }


        return implode("/", $request);
    }
    // }}}

    // {{{ getLanguageByBrowser()
    /**
     * @brief getLanguageByBrowser
     *
     * @param mixed $param
     * @return void
     **/
    public function getLanguageByBrowser($acceptString)
    {
        $language = $this->languages[0];

        $browserLanguages = explode(',', $acceptString);

        foreach ($browserLanguages as $l) {
            $l = explode(';', $l);
            $l = explode('-', $l[0]);
            $l = trim($l[0]);
            if (in_array($l, $this->languages)) {
                $language = $l;
                break;
            }
        }

        return $language;
    }
    // }}}
    // {{{ getAlternativePage()
    /**
     * @brief getAlternativePage
     *
     * finds a page to redirect to, working up the tree. if the exact page
     * does not exist, the closest existing ancestor page is used.
     *
     * @param mixed
     * @return void
     *
     * @todo use pagtree instead of matching substrings
     **/
    public function getAlternativePage($request)
    {
        $request = strtolower($request);

        if (isset($this->alternatePages[$request])) {
            return new Result($this->alternatePages[$request]);
        }

        // look for the page itself and then for its parent directories,
        // e.g. the request "/sub/page" matches the page "/sub/page.php"
        $parts = explode("/", trim($request, "/"));
        while (count($parts) > 0) {
            $prefix = "/" . implode("/", $parts) . "/";
            foreach ($this->pages as $page) {
                if (str_starts_with($page . "/", $prefix)) {
                    return new Result($page);
                }
            }
            array_pop($parts);
        }

        // fallback to first url
        return $this->getIndexPage();
    }
    // }}}
    // {{{ getIndexPage()
    /**
     * @brief getIndexPage
     *
     * @param mixed
     * @return void
     **/
    public function getIndexPage()
    {
        reset($this->pages);

        return new Result(current($this->pages), true);
    }
    // }}}
    // {{{ getBasePath()
    /**
     * @brief getBasePath
     *
     * @return void
     **/
    public function getBasePath()
    {
        return $this->basePath;
    }
    // }}}

    // {{{ getReplacementScript()
    /**
     * @brief getReplacementScript
     *
     * returns the path to a replacement script for the request, or an empty
     * string. the generated index.php calls this to decide whether a script
     * should be loaded instead of redirecting.
     *
     * an existing php page is served first, because the webserver often routes
     * all requests through index.php and cannot redirect to it. otherwise an
     * alias is tested.
     *
     * @param $requestUri
     * @param $acceptLanguage
     * @return string
     **/
    public function getReplacementScript($requestUri, $acceptLanguage = "")
    {
        $replacementScript = $this->testPhpPage($requestUri, $acceptLanguage);

        if (!empty($replacementScript)) {
            return $replacementScript;
        }

        return $this->testAliases($requestUri, $acceptLanguage);
    }
    // }}}
    // {{{ testAliases()
    /**
     * @brief testAliases
     *
     * @param mixed
     * @return void
     **/
    public function testAliases($requestUri, $acceptLanguage = "")
    {
        $request = $this->parseRequestUri($requestUri);

        foreach ($this->rootAliases as $regex => $repl) {
            $regex = "/" . str_replace("/", "\/", $regex) . "/";
            $url = preg_replace($regex, $repl, $request);

            if ($url != $request) return "." . $url;
        }

        if ($this->lang != "") {
            $lang = $this->lang;
        } else if (!empty($this->languages)) {
            $lang = $this->getLanguageByBrowser($acceptLanguage);
        }

        foreach ($this->aliases as $regex => $repl) {
            $regex = "/" . str_replace("/", "\/", $regex) . "/";
            $url = preg_replace($regex, $repl, $request);

            if ($url != $request) return "./" . $lang . $url;
        }

        return "";
    }
    // }}}
    // {{{ redirectToAlternativePage()
    /**
     * @brief redirectToAlternativePage
     *
     * @param $request
     * @return void
     **/
    public function redirectToAlternativePage($requestUri, $acceptLanguage = "")
    {
        $url = $this->scheme . "://" . $this->host . $this->basePath;
        $request = $this->parseRequestUri($requestUri);

        if ($this->lang != "") {
            $url .= $this->lang;
        } else if (!empty($this->languages)) {
            $url .= $this->getLanguageByBrowser($acceptLanguage);
        }
        $url .= $this->getAlternativePage($request);

        header("Location: $url");
    }
    // }}}
    // {{{ redirectToIndex()
    /**
     * @brief redirectToIndex
     *
     * @return void
     **/
    public function redirectToIndex($requestUri = "/", $acceptLanguage = "")
    {
        $url = $this->scheme . "://" . $this->host . $this->basePath;
        $request = $this->parseRequestUri($requestUri);

        if ($this->lang != "") {
            $url .= $this->lang;
        } else if (!empty($this->languages)) {
            $url .= $this->getLanguageByBrowser($acceptLanguage);
        }
        $url .= $this->getIndexPage();

        header("Location: $url");
    }
    // }}}
    // {{{ testPhpPage()
    /**
     * @brief testPhpPage
     *
     * checks if the request resolves to a php page. the webserver is often
     * configured to route all requests through index.php, so a php page cannot
     * be redirected to, that would cause an infinite redirect loop. instead the
     * page is served directly via loadReplacementScript().
     *
     * returns the path to the php page (including the language) or an empty
     * string if the requested page does not exist or is not a php page.
     *
     * @param $requestUri
     * @param $acceptLanguage
     * @return string
     **/
    public function testPhpPage($requestUri, $acceptLanguage = "")
    {
        $request = $this->parseRequestUri($requestUri);

        $lang = "";
        if ($this->lang != "") {
            $lang = $this->lang;
        } else if (!empty($this->languages)) {
            $lang = $this->getLanguageByBrowser($acceptLanguage);
        }

        // the pageindex contains all pages without the language, the request
        // is matched against it directly. only an exact match counts, a
        // missing page must not be served.
        $request = "/" . trim($request, "/");
        foreach ($this->pages as $page) {
            if ($page === $request) {
                return $lang . $request;
            }
        }

        return "";
    }
    // }}}

    // {{{ loadReplacementScript()
    /**
     * @brief loadReplacementScript
     *
     * executes a replacement script (e.g. lib/pageindex.php) in the context of
     * the generated page it belongs to. the chdir() makes relative paths inside
     * the script behave like they would on a direct call to that script on the
     * webserver: /index.php resolves against the website root, /de/about.php
     * against the /de/ subdirectory, and so on.
     *
     * @param $file
     **/
    public function loadReplacementScript($file)
    {
        // add default global variables for generated pages in this context
        // where the replacement script is executed
        global $currentLang, $baseUrl, $depageIsLive;

        $redirector = $this;

        $path = dirname($file) . "/" . basename($file);
        if (!file_exists($path)) {
            // the alias matched but the target script does not exist, this is
            // a configuration error on the server
            error_log("replacement script not found: $file");
            $this->sendError();
            return;
        }

        try {
            chdir(dirname($file));
            include(basename($file));
        } catch (\Throwable $e) {
            // catch unhandled exceptions thrown by the included file, scripts
            // with their own error handling never get here
            error_log($e->getMessage());
            $this->sendError();
        }
    }
    // }}}
    // {{{ sendError()
    /**
     * @brief sendError
     *
     * sends an error response after a replacement script failed. projects can
     * provide an error page by overloading this method.
     *
     * @return void
     **/
    protected function sendError()
    {
        if (!headers_sent()) {
            http_response_code(500);
        }
        // @todo load error page
        die();
    }
    // }}}
}

}

/* vim:set ft=php sw=4 sts=4 fdm=marker : */
