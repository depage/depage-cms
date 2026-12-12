<?php
/**
 * @file    XsltFunctions.php
 *
 * description
 *
 * copyright (c) 2024 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

namespace Depage\Transformer;

class XsltFunctions
{
    // {{{ variables
    /**
     * @brief transformer
     **/
    protected $transformer;

    /**
     * @brief fl
     **/
    protected $fl;

    // {{{ contexts
    /**
     * stack of per-transform contexts
     *
     * a page transform and the subdocuments it pulls in run nested inside each
     * other on the same processor, so each transform pushes its own context and
     * pops it when it is done. the callbacks always read the top of the stack,
     * which is the transform that is currently running. the outer transform's
     * context is untouched by an inner one, so no values have to be saved and
     * restored around a nested transform.
     *
     * @var array
     **/
    protected $contexts = [];
    // }}}

    // {{{ memo
    /**
     * per-transform memo for the xsl callbacks
     *
     * the same reference is often resolved several times while one page is
     * transformed (the same image in a list, the same css file in the head,
     * ...). every call goes through the php/xsl callback bridge, which is
     * slow and, in some php versions, fragile, so the answers of the pure
     * lookup functions are kept for the lifetime of the transform.
     *
     * the entries are keyed by the function and its arguments, the instance
     * is created per transform by the transformer, so nothing leaks between
     * requests.
     *
     * @var array
     **/
    protected $memo = [];
    // }}}
    // {{{ __construct()
    /**
     * @brief __construct
     *
     * @param mixed $transformer
     * @param mixed $fl
     * @return void
     **/
    public function __construct($transformer, $fl)
    {
        $this->transformer = $transformer;
        $this->fl = $fl;
    }
    // }}}
    // {{{ pushContext()
    /**
     * @brief pushContext
     *
     * makes context the state of the transform that is starting. use
     * popContext() when it is done.
     *
     * @param \Depage\Transformer\TransformContext $context
     *
     * @return null
     **/
    public function pushContext(TransformContext $context)
    {
        $this->contexts[] = $context;
    }
    // }}}
    // {{{ popContext()
    /**
     * @brief popContext
     *
     * @return null
     **/
    public function popContext()
    {
        array_pop($this->contexts);
    }
    // }}}
    // {{{ context()
    /**
     * @brief context
     *
     * the context of the transform that is currently running
     *
     * @return \Depage\Transformer\TransformContext
     **/
    public function context()
    {
        $context = end($this->contexts);
        if ($context === false) {
            // a callback that is reached without a pushed context: fall back to
            // the transformer's state so an unset context never breaks a page
            $context = new TransformContext("_", $this->transformer->lang, $this->transformer->currentPath);
            $context->useAbsolutePaths = $this->transformer->useAbsolutePaths;
            $context->useBaseUrl = $this->transformer->useBaseUrl;
        }

        return $context;
    }
    // }}}

    // {{{ getLibRef()
    /**
     * @brief getLibRef
     *
     * @param mixed $path
     * @return void
     **/
    public function getLibRef($path, $absolute = false)
    {
        $context = $this->context();
        $memoKey = "getLibRef\0{$path}\0" . (int) $absolute . "\0" . (int) $context->useAbsolutePaths . (int) $context->useBaseUrl . "\0" . $context->currentPath;
        if (array_key_exists($memoKey, $this->memo)) {
            return $this->memo[$memoKey];
        }

        $p = $this->fl->toLibref($path);

        if ($p) $path = $p;

        $url = parse_url($path);

        $path = "lib/" . ($url['host'] ?? '') . ($url['path'] ?? '');

        if ($absolute != "relative" && !empty($this->transformer->baseUrlStatic) && $this->transformer->baseUrl != $this->transformer->baseUrlStatic) {
            $path = $this->transformer->baseUrlStatic . $path;
        } else if ($absolute == "absolute" || $context->useAbsolutePaths) {
            $path = $this->transformer->baseUrl . $path;
        } else if ($absolute != "relative" && $context->useBaseUrl) {
            $path = $path;
        } else {
            $url = new \Depage\Http\Url($context->currentPath);
            $path = $url->getRelativePathTo($path);
        }

        return $this->memo[$memoKey] = $path;
    }
    // }}}
    // {{{ getPageRef()
    /**
     * @brief getPageRefgetPageRef
     *
     * @param mixed $pageId, $lang, $absolute
     * @return void
     **/
    public function getPageRef($pageId, $lang = null, $absolute = false)
    {
        $context = $this->context();
        if ($lang === null) {
            $lang = $context->lang;
        }

        // deliberately not memoised: the page reference depends on the pages
        // document, and a page that is added or renamed during the same
        // request would otherwise keep the url from before the change for the
        // rest of the transform. the lookup itself is a map access.
        $path = "";

        $xmlnav = $this->transformer->getXmlNav();
        $this->transformer->addToUsedDocuments("1");

        if ($url = $xmlnav->getUrl($pageId)) {
            $path = $lang . $url;
        }

        if ($absolute == "absolute" || $context->useAbsolutePaths) {
            $path = $this->transformer->baseUrl . $path;
        } else if ($context->useBaseUrl) {
            $path = $path;
        } else {
            $url = new \Depage\Http\Url($context->currentPath);
            $path = $url->getRelativePathTo($path);
        }
        if ($this->transformer->routeHtmlThroughPhp) {
            //$path = preg_replace("/\.php$/", ".html", $path);
        }

        return $path;
    }
    // }}}
    // {{{ fileinfo
    /**
     * gets fileinfo for libref path
     *
     * the result is always a valid <file> element: a lookup that fails, a
     * database error or a broken file record are reported as
     * exists="false" instead of ending the xslt transform, so that a single
     * broken file cannot take the whole page down. the error is logged, so
     * that the failing reference can be found afterwards.
     *
     * @public
     *
     * @param    $path (string) libref path to target file
     *
     * @return    $xml (xml) file info as xml string
     */
    public function fileinfo($path, $extended = "true") {
        $memoKey = "fileinfo\0{$path}\0{$extended}";
        // the memo stores the serialized document, not the object: libxslt
        // takes ownership of the nodes it receives, so handing the same
        // DOMDocument to the transform twice is a use-after-free. parsing a
        // new document from the cached string keeps the memoisation without
        // sharing nodes.
        if (isset($this->memo[$memoKey])) {
            return $this->documentFromString($this->memo[$memoKey]);
        }

        try {
            $info = $this->fl->getFileInfoByRef($path);

            if (!$info) {
                return $this->rememberFileInfo($memoKey, $this->emptyFileInfo());
            }

            $doc = $info->toXml();

            return $this->rememberFileInfo($memoKey, $doc);
        } catch (\Throwable $e) {
            $log = \Depage\Log\LogFactory::factory([], "transformer");
            $log->error(
                "dp:fileinfo failed for '{$path}': {$e->getMessage()}",
                [
                    'path' => $path,
                    'exception' => $e,
                ]
            );

            return $this->rememberFileInfo($memoKey, $this->emptyFileInfo());
        }
    }
    // }}}
    // {{{ rememberFileInfo
    /**
     * caches the serialized document and returns the document itself
     *
     * @param string      $key
     * @param \DOMDocument $doc
     *
     * @return \DOMDocument
     */
    protected function rememberFileInfo($key, \DOMDocument $doc)
    {
        $this->memo[$key] = $doc->saveXML();

        return $doc;
    }
    // }}}
    // {{{ documentFromString
    /**
     * builds a fresh document from a serialized one
     *
     * @param string $xml
     *
     * @return \DOMDocument
     */
    protected function documentFromString($xml)
    {
        $doc = new \DOMDocument();
        @$doc->loadXML($xml);

        return $doc;
    }
    // }}}
    // {{{ emptyFileInfo
    /**
     * builds the <file exists="false"/> element
     *
     * the element is the answer to a reference that cannot be resolved, so
     * that the xsl transform can continue with a valid document.
     *
     * @protected
     *
     * @return    \DOMDocument
     */
    protected function emptyFileInfo() {
        $doc = new \DOMDocument();
        $node = $doc->createElement("file");
        $node->setAttribute("exists", "false");
        $doc->appendChild($node);

        return $doc;
    }
    // }}}
    // {{{ urlPathEncode
    /**
     * escapes a string so it can be used as a path segment in an xsl stream url
     *
     * only the characters that would break the uri are escaped: '%' itself,
     * the space (not valid in a uri), and '#' and '?' which would start the
     * fragment or the query. '/' and ':' are kept, so a reference like
     * 'libref://folder/file.jpg' stays readable and document() can still
     * resolve it.
     *
     * libxslt percent-decodes the uri once before handing it to the stream,
     * so the stream receives the original characters again. rawurlencode()
     * cannot be used here: it encodes ':' and '/', and after that single
     * decode the url is broken again.
     *
     * @public
     *
     * @param    $value (string) value to escape
     *
     * @return    string
     */
    public function urlPathEncode($value)
    {
        return strtr((string) $value, [
            '%' => '%25',
            ' ' => '%20',
            '#' => '%23',
            '?' => '%3F',
        ]);
    }
    // }}}
    // {{{ urlinfo
    /**
     * gets urlinfo for url
     *
     * @public
     *
     * @param    $path (string) url to get info about
     *
     * @return    $xml (xml) url info as xml string
     */
    public function urlinfo($url) {
        $analyzer = new \Depage\MediaInfo\UrlAnalyzer();
        $info = $analyzer->analyze($url);

        return $info->toXml();
    }
    // }}}
    // {{{ filesInFolder
    /**
     * gets fileinfo for all files in a specific folder
     *
     * @public
     *
     * @param    $id (int) id of folder
     *
     * @return    $xml (xml) file infos of files
     */
    public function filesInFolder($folderId) {
        $folderId = (int) $folderId;
        $files = $this->fl->getFilesInFolder($folderId);

        $doc = new \DOMDocument();
        $doc->loadXML("<files />");

        foreach ($files as $f) {
            $node = $doc->importNode($f->toXML()->documentElement, true);
            $doc->documentElement->appendChild($node);
        }

        return $doc;
    }
    // }}}
    // {{{ includeUnparsed
    /**
     * gets fileinfo for libref path
     *
     * @public
     *
     * @param    $path (string) libref path to target file
     *
     * @return    $xml (xml) file info as xml string
     */
    public function includeUnparsed($path) {
        $xml = "";
        $path = $this->transformer->project->getProjectPath() . "lib" . substr($path, 8);

        $xml = "<text>";
        if (file_exists($path)) {
            $xml .= htmlspecialchars(file_get_contents($path),
                \ENT_COMPAT | \ENT_XML1 | \ENT_DISALLOWED, "utf-8");
        }
        $xml .= "</text>";

        $doc = new \DOMDocument();
        $doc->loadXML($xml);

        return $doc;
    }
    // }}}
    // {{{ setUseAbsolutePaths()
    /**
     * @brief setUseAbsolutePaths
     *
     * @param mixed
     * @return void
     **/
    public function setUseAbsolutePaths()
    {
        $context = $this->context();
        $context->useAbsolutePaths = true;
        $context->useBaseUrl = false;

        return "<true />";
    }
    // }}}
    // {{{ getUseAbsolutePaths()
    /**
     * @brief getUseAbsolutePaths
     *
     * @param mixed
     * @return void
     **/
    public function getUseAbsolutePaths()
    {
        return $this->context()->useAbsolutePaths;
    }
    // }}}
    // {{{ setUseBaseUrl()
    /**
     * @brief setUseBaseUrl
     *
     * @param mixed
     * @return void
     **/
    public function setUseBaseUrl()
    {
        $context = $this->context();
        $context->useBaseUrl = true;
        $context->useAbsolutePaths = false;

        return "<true />";
    }
    // }}}
    // {{{ getUseBaseUrl()
    /**
     * @brief getUseBaseUrl
     *
     * @param mixed
     * @return void
     **/
    public function getUseBaseUrl()
    {
        return $this->context()->useBaseUrl;
    }
    // }}}
    // {{{ changeSrc()
    /**
     * gets fileinfo for libref path
     *
     * @public
     *
     * @param    $path (string) libref path to target file
     *
     * @return    $xml (xml) file info as xml string
     */
    public function changeSrc($source) {
        $url = new \Depage\Http\Url($this->context()->currentPath);
        $newSource = "";
        $posOffset = 0;
        // @todo check libref:/(/)
        while (($startPos = strpos($source, '"libref://', $posOffset)) !== false) {
            $newSource .= substr($source, $posOffset, $startPos - $posOffset) . '"';
            $posOffset = $startPos + strlen("libref://") + 3;
            $endPos = strpos($source, "\"", $posOffset);
            $newSource .= $url->getRelativePathTo('/lib' . substr($source, $startPos + 9, $endPos - ($startPos + 9)));
            $posOffset = $endPos;
        }
        $newSource .= substr($source, $posOffset);

        return $newSource;
    }
    // }}}
    // {{{ replaceEmailChars()
    /**
     * gets fileinfo for libref path
     *
     * @public
     *
     * @param    $path (string) libref path to target file
     *
     * @return    $xml (xml) file info as xml string
     */
    public function replaceEmailChars($email) {
        $original = array(
            "@",
            ".",
            "-",
            "_",
        );
        if ($this->context()->lang == "de") {
            $repl = array(
                " *at* ",
                " *punkt* ",
                " *minus* ",
                " *unterstrich* ",
            );
        } else {
            $repl = array(
                " *at* ",
                " *dot* ",
                " *minus* ",
                " *underscore* ",
            );
        }
        $value = str_replace($original, $repl, $email);

        return $value;
    }
    // }}}
    // {{{ atomizeText()
    /**
     * gets fileinfo for libref path
     *
     * @public
     *
     * @param    $path (string) libref path to target file
     *
     * @return    $xml (xml) file info as xml string
     */
    public function atomizeText($text) {
        $xml = "<spans><span>" . str_replace(" ", " </span><span>", htmlspecialchars(trim($text))) . " </span></spans>";

        $doc = new \DOMDocument();
        $doc->loadXML($xml);

        return $doc;
    }
    // }}}
    // {{{ phpEscape()
    /**
     * escapes string for use as php code in xsl
     *
     * @public
     *
     * @param    $string
     *
     * @return    escaped string
     */
    public function phpEscape($string) {
        $value = var_export($string, true);

        return $value;
    }
    // }}}
    // {{{ jsEscape()
    /**
     * escapes string for use in javascript code in xsl
     *
     * @public
     *
     * @param    $string
     *
     * @return    escaped string
     */
    public function jsEscape($string) {
        $value = json_encode($string, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_NUMERIC_CHECK);

        return $value;
    }
    // }}}
    // {{{ cssEscape()
    /**
     * escapes css identifier for use in xsl
     *
     * @public
     *
     * @param    $string
     *
     * @return    escaped string
     */
    public function cssEscape($string) {
        $value = \Depage\Html\Html::getEscapedUrl($string);

        return $value;
    }
    // }}}
    // {{{ formatDate()
    /**
     * gets fileinfo for libref path
     *
     * @public
     *
     * @param    $path (string) libref path to target file
     *
     * @return    $xml (xml) file info as xml string
     */
    public function formatDate($date = '', $format = '') {
        if ($format == '') {
            $format = "c";
        }
        if (empty($date)) {
            $date = date($format);
        } else {
            $date = date($format, strtotime($date));
        }

        return $date;
    }
    // }}}
    // {{{ autokeywords()
    /**
     * @brief autokeywords
     *
     * @param mixed $keywords, $content
     * @return void
     **/
    public function autokeywords($keys, $content)
    {
        // @todo add keyword aliases?
        $val = "";
        $keywords = [];
        $originalKeywords = $this->extractWords($keys);
        foreach ($originalKeywords as $key => $value) {
            $keywords[$key] = mb_strtolower($value);
        }
        $contentWords = $this->extractWords($content, true);

        $found = array_intersect($contentWords, $keywords);

        foreach ($found as $word) {
            $val .= $originalKeywords[array_search($word, $keywords)] . ", ";
        }
        /*
        var_dump($keys);
        var_dump($keywords);
        var_dump($contentWords);
        var_dump($val);
        die();
         */
        return trim($val, ", ");
    }
    // }}}

    // {{{ extractWords()
    /**
     * @brief extractWords
     *
     * @param mixed $
     * @return void
     **/
    private function extractWords($string, $normalize = false)
    {
        preg_match_all("/\w+(-\w+)?/u", $string, $matches);
        if (!isset($matches[0])) {
            return [];
        }

        if ($normalize) {
            foreach ($matches[0] as &$value) {
                $value = mb_strtolower($value);
            }

            return array_unique($matches[0]);
        } else {
            return $matches[0];
        }

    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
