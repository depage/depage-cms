<?php

namespace Depage\Transformer;

abstract class Transformer
{
    protected $xmlGetter;
    protected $xmlPath;
    protected $xsltPath;
    protected $libPath;
    protected $addonsPath;
    protected $xsltProc = null;
    protected $xsltProcs = [];
    protected $funcClass = null;
    protected $xsltCache = null;
    protected $xmlnav = null;
    protected $isLive = false;
    protected $profiling = false;
    protected $usedDocuments = [];
    protected $aliases = [];
    protected $addons = [];
    protected $log;

    // {{{ traces
    /**
     * whether the resolution and cache traces are written
     *
     * the traces are meant for debugging the preview and are switched on with
     * an environment variable, so they can be enabled on a production server
     * without changing its log level:
     *
     *     DEPAGE_TRANSFORM_TRACE=1
     *
     * they are written to logs/transform-trace.log, a separate file from the
     * application log, so a single request can be traced without flooding the
     * web server error log.
     *
     * @var bool
     */
    protected $traces = false;
    // }}}
    protected $traceLog = null;
    protected $fl;
    protected $transformCache;
    protected $previewType = "pre";
    protected $savePath = "";

    public $template;
    public $project;
    public $baseUrl = "";
    public $publishId = "";
    public $baseUrlStatic = "";
    public $useAbsolutePaths = false;
    public $useBaseUrl = false;
    public $routeHtmlThroughPhp = false;
    public $lang = "";
    public $currentPath = "";
    public $currentSubtype = "";

    // {{{ factory()
    public static function factory($previewType, $xmlGetter, $project, $template, $transformCache = null)
    {
        if ($previewType == "live") {
            return new Live($xmlGetter, $project, $template, $transformCache);
        } elseif ($previewType == "pre" || $previewType == "preview") {
            return new Preview($xmlGetter, $project, $template, $transformCache);
        } elseif ($previewType == "history" || preg_match("/^(history).*$/", $previewType)) {
            $t = new History($xmlGetter, $project, $template, null);
            $t->previewType = $previewType;
            $t->baseUrl = DEPAGE_BASE . "project/{$project->name}/preview/{$template}/{$previewType}/";
            $t->baseUrlStatic = DEPAGE_BASE . "project/{$project->name}/preview/{$template}/{$previewType}/";

            return $t;
        } else {
            return new Dev($xmlGetter, $project, $template, null);
        }
    }
    // }}}
    // {{{ constructor()
    public function __construct($xmlGetter, $project, $template, $transformCache = null)
    {
        $this->xmlGetter = $xmlGetter;
        $this->project = $project;
        $this->template = $template;
        $this->transformCache = $transformCache;

        // @todo complete baseurl this in a better way, also based on previewTyoe
        // @todo fix this for live view !important
        $this->baseUrl = DEPAGE_BASE . "project/{$this->project->name}/preview/{$this->template}/{$this->previewType}/";
        $this->baseUrlStatic = DEPAGE_BASE . "project/{$this->project->name}/preview/{$this->template}/{$this->previewType}/";

        $this->lateInitialize();
    }
    // }}}
    // {{{ lateInitialize()
    public function lateInitialize()
    {
        // add log object
        $this->log = \Depage\Log\LogFactory::factory([], "transformer");

        $this->traces = getenv("DEPAGE_TRANSFORM_TRACE") === "1";

        // set basic variables
        $this->fl = new \Depage\Cms\FileLibrary($this->project->getPdo(), $this->project);

        // one XsltFunctions instance for the whole transformer, shared by every
        // processor, the streams and the php callbacks. it carries the stack of
        // transform contexts (see TransformContext), so a nested subdocument
        // transform pushes its own state and the outer page keeps its own.
        // lateInitialize() may run more than once, so an existing instance is
        // kept instead of replacing it and losing the context stack.
        if (is_null($this->funcClass)) {
            $this->funcClass = new XsltFunctions($this, $this->fl);
        }

        // the project lives below the docroot (public/projects/) and the
        // docroot is no longer the working directory of every entry point,
        // so all paths are taken from the project class instead of being
        // built relative to the current directory
        $projectPath = $this->project->getProjectPath();

        $this->xsltPath = $projectPath . "xslt/";
        $this->xmlPath = $projectPath . "xml/";
        $this->libPath = $projectPath . "lib/";
        // the addons are loaded with require_once, so the path has to be
        // absolute: the cli entry points do not chdir into the docroot and
        // would not find the addons with a relative path
        $this->addonsPath = $projectPath . "addons/";

        // get cache instance for templates
        $this->xsltCache = \Depage\Cache\Cache::factory("xslt");
    }
    // }}}
    // {{{ setBaseUrl()
    /**
     * @brief setBaseUrl
     *
     * @param mixed $url
     * @return void
     **/
    public function setBaseUrl($url)
    {
        $this->baseUrl = $url;
    }
    // }}}
    // {{{ setBaseUrlStatic()
    /**
     * @brief setBaseUrlStatic
     *
     * @param mixed $url
     * @return void
     **/
    public function setBaseUrlStatic($url)
    {
        $this->baseUrlStatic = $url;
    }
    // }}}
    // {{{ externelEntityLoader
    public function externalEntitiyLoader ($public, $system, $context) {
        $schema = parse_url($system, \PHP_URL_SCHEME);
        $url = $system;

        if (is_null($schema)) {
            $schema = "file";
            $url = $schema . "://" . $system;
        }

        // only allow local schemata
        if (!in_array($schema, [
            "xmldb",
            "xslt",
            "file",
            "libref",
            "libid",
            "pageref",
            "fileinfo",
            "transformed",
        ])) {
            // an empty schema means the url could not be parsed at all (for
            // example 'fileinfo:///true' from an empty reference). name it so
            // the message is not just "schema  not allowed".
            $schemaName = $schema === null || $schema === "" ? "(none)" : $schema;
            throw new \Exception("schema '$schemaName' not allowed in xsl transform for '$url'");
        }
        if ($schema == "xslt") {
            // load interal stylesheets directly through xslt:// schema
            $path = DEPAGE_FM_PATH . "Cms/Xslt" . substr($url, 6);

            $schema = "file";
            $url = "file://" . $path;
        }
        if ($schema == "file") {
            $path = substr($url, 7);

            // the project directories (public/projects/) are usually symlinks
            // pointing to a repository outside of the docroot, and their
            // subdirectories may be symlinked separately as well. a path is
            // therefore accepted when it is either inside one of the allowed
            // directories or when it is the resolved form of a file that is
            // reachable through one of them
            $realPath = realpath($path) ?: $path;
            $allowedPaths = [
                DEPAGE_FM_PATH,
                DEPAGE_PATH . "cache/",
                DEPAGE_PATH . "public/",
            ];
            if ($this->project) {
                // the project path carries the lib/ directory with assets that
                // stylesheets may reference
                $allowedPaths[] = $this->project->getProjectPath();
            }
            if (!empty($this->libPath)) {
                $allowedPaths[] = $this->libPath;
            }

            $allowed = false;
            foreach ($allowedPaths as $allowedPath) {
                if (str_starts_with($path, rtrim($allowedPath, "/") . "/")) {
                    $allowed = true;
                    break;
                }
            }
            // libxml resolves symlinks before asking the loader, so a project
            // file may arrive as the path in the repository it links to. such
            // a file is accepted when it lives below a project directory
            if (!$allowed) {
                $allowed = $this->isInsideProject($realPath);
            }
            if (!$allowed) {
                throw new \Exception("file $path outside of framework path");
            }

            if (!file_exists($path)) {
                throw new \Exception("file $path does not exist");
            }
        }
        return $url;
    }
    // }}}
    // {{{ isInsideProject()
    /**
     * checks whether a resolved file path belongs to a project
     *
     * the project directories are symlinks into a repository outside of the
     * docroot, and every subdirectory may be a symlink of its own, so the
     * resolved path is compared against the resolved subdirectories of the
     * project
     *
     * @param string $realPath  resolved path of the requested file
     *
     * @return bool
     **/
    protected function isInsideProject($realPath)
    {
        if (!$this->project) {
            return false;
        }

        $projectPath = $this->project->getProjectPath();
        $realProjectPaths = [realpath($projectPath) ?: $projectPath];
        foreach (glob($projectPath . "*", GLOB_ONLYDIR) ?: [] as $directory) {
            $realProjectPaths[] = realpath($directory) ?: $directory;
        }

        foreach ($realProjectPaths as $realProjectPath) {
            if (str_starts_with($realPath, rtrim($realProjectPath, "/") . "/")) {
                return true;
            }
        }

        return false;
    }
    // }}}
    // {{{ getXsltProc()
    public function getXsltProc($subtype = "_"): \XSLTProcessor
    {
        if (isset($this->xsltProcs[$subtype])) {
            return $this->xsltProcs[$subtype];
        }

        libxml_set_external_entity_loader([$this, "externalEntitiyLoader"]);
        libxml_use_internal_errors(true);

        $xsltProc = new \XSLTProcessor();

        // one XsltFunctions instance for the whole transformer, shared by every
        // processor, the streams and the php callbacks. the callbacks resolve
        // the state of the transform that is currently running from the
        // instance's context stack, so a nested subdocument gets its own state
        // without a second instance (the static FuncDelegate table is shared by
        // all processors, so per-processor instances would leak between them).
        $funcClass = $this->funcClass;

        $this->registerStreams($xsltProc, $funcClass);
        $this->registerFunctions($xsltProc, $funcClass);

        $this->loadAddons($xsltProc);

        $xslDOM = $this->getXsltTemplate($this->template, $subtype);

        if ($this->profiling) {
            $file = DEPAGE_LOGS_PATH . "xslt-profiling";
            if ($subtype != "_") {
                $file .= "-$subtype";
            }
            $xsltProc->setProfiling("$file.txt");
        }
        if (!$xsltProc->importStylesheet($xslDOM)) {
            $messages = $this->handleLibXmlErrors();
            $error = "Could not import stylesheet:\n" . implode("\n", $messages);

            throw new \Exception($error);
        }

        $this->xsltProcs[$subtype] = $xsltProc;

        return $xsltProc;
    }
    // }}}
    // {{{ loadAddons()
    public function loadAddons($xsltProc)
    {
        $this->addons = [];

        $files = glob($this->addonsPath . "*/Transformer.php");
        foreach ($files as $file) {
            $addon = basename(dirname($file));
            $class = ucfirst($this->project->name) . "\\" . $addon . "\\Transformer";

            require_once($file);
            $this->addons[$addon] = new $class($this->project);

            if (method_exists($this->addons[$addon], "registerStreams")) {
                $this->addons[$addon]->registerStreams($xsltProc);
            }
            if (method_exists($this->addons[$addon], "registerFunctions")) {
                $this->addons[$addon]->registerFunctions($xsltProc);
            }
        }
    }
    // }}}
    // {{{ getXsltTemplate()
    /**
     * @return  null
     */
    protected function getXsltTemplate($template, $subtype = "_")
    {
        $regenerate = false;

        $xsltSharedPath = "{$this->xsltPath}{$template}/_/";
        if ($subtype == "_") {
            $xsltPath = "{$this->xsltPath}{$template}/";
        } else {
            $xsltPath = "{$this->xsltPath}{$template}/{$subtype}/";
        }

        $files = array_merge(
            glob("{$xsltSharedPath}*.xsl") ?? [],
            glob("{$xsltPath}*.xsl") ?? []
        );
        $hash = sha1(implode(" ", $files));

        // records the stylesheet set that is compiled for this subtype. the
        // page ("_") and the subdocuments ("<subtype>") share the "_/" files,
        // so the only difference is the second glob. seeing the list makes it
        // obvious when a page is compiled from a directory that contains a
        // competing root template (which is how a page got cached as a section).
        $this->trace(
            "getXsltTemplate: template='{$template}' subtype='{$subtype}' files=" . count($files)
                . " [" . implode(", ", array_map("basename", $files)) . "]"
        );

        $xslFile = "{$this->project->name}/{$template}/{$this->previewType}_{$subtype}_{$hash}.xsl";

        if (count($files) == 0) {
            throw new \Exception("No XSL templates found in '$this->xsltPath$template/'.");
        }

        if (($age = $this->xsltCache->age($xslFile)) !== false) {
            foreach ($files as $file) {
                $regenerate = $regenerate || $age < filemtime($file);
                if ($regenerate) {
                    break;
                }
            }
        } else {
            $regenerate = true;
        }
        // @todo clear xsl cache when settings are saved
        // @todo clear transform cache when regenerating xsl template
        //$regenerate = true;

        $doc = new \Depage\Xml\Document();
        $doc->resolveExternals = true;

        if (!$regenerate) {
            $doc->load($this->xsltCache->getPath($xslFile));

            return $doc;
        }

        $this->xsltCache->delete("{$this->project->name}/{$template}/{$this->previewType}_{$subtype}*.xsl");

        if (!is_null($this->transformCache)) {
            $this->transformCache->clearAll();
        }
        $xslt = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n";
        $xslt .= "<!DOCTYPE xsl:stylesheet [ <!ENTITY % htmlentities SYSTEM \"xslt://htmlentities.ent\"> %htmlentities; ]>\n";
        $xslt .= "<xsl:stylesheet
            version=\"1.0\"
            xmlns:xsl=\"http://www.w3.org/1999/XSL/Transform\"
            xmlns:php=\"http://php.net/xsl\"
            xmlns:dp=\"http://cms.depagecms.net/ns/depage\"
            xmlns:db=\"http://cms.depagecms.net/ns/database\"
            xmlns:proj=\"http://cms.depagecms.net/ns/project\"
            xmlns:pg=\"http://cms.depagecms.net/ns/page\"
            xmlns:sec=\"http://cms.depagecms.net/ns/section\"
            xmlns:edit=\"http://cms.depagecms.net/ns/edit\"
            xmlns:exslt=\"http://exslt.org/common\"
            xmlns:func=\"http://exslt.org/functions\"
            xmlns:str=\"http://exslt.org/strings\"
            xmlns:set=\"http://exslt.org/sets\"
            extension-element-prefixes=\"xsl db proj pg sec edit func exslt str set\"
        />";

        $doc->loadXML($xslt);
        $root = $doc->documentElement;

        // add include base functions
        $n = $doc->createElementNS("http://www.w3.org/1999/XSL/Transform", "xsl:include");
        $n->setAttribute("href", rawurlencode(realpath(DEPAGE_FM_PATH . "/Cms/Xslt/functions.xsl")));
        $root->appendChild($n);

        // xsl:include and xsl:import are only allowed as the first children
        // of xsl:stylesheet, libxslt ignores them once a param or variable
        // has been added, so the project includes have to come before them
        $this->addXsltIncludes($doc, $files);

        // add basic paramaters and variables
        $params = [
            'currentLang' => null,
            'currentPageId' => null,
            'currentPath' => "''",
            'depageIsLive' => null,
            'depagePreviewType' => null,
            'baseUrl' => null,
            'baseUrlStatic' => null,
            'projectName' => null,
            'libPath' => "'" . htmlspecialchars('file://' . str_replace(" ", "%20", realpath($this->libPath))) . "'",
        ];
        // if there are no partial xsl templates, add old default parameters
        $subFiles = glob("{$this->xsltPath}{$template}/*/*.xsl") ?? [];
        if (count($subFiles) == 0) {
            $params += [
                'navigation' => "document('xmldb://pages')",
                'settings' => "document('xmldb://settings')",
                'colors' => "document('xmldb://colors')",
                'currentColorscheme' => "dp:choose(//pg:meta[1]/@colorscheme, //pg:meta[1]/@colorscheme, \$colors//proj:colorscheme[@name][1]/@name)",
                'languages' => "\$settings/proj:settings/proj:languages",
                'currentPage' => "\$navigation//pg:*[@status = 'active']",
            ];
        }

        $variables = [
            'var-ga-Account' => "''",
            'var-ga-Domain' => "''",
            'var-pa-siteId' => "''",
            'var-pa-Domain' => "''",
            'var-fb-Account' => "''",
            'var-pinterest-tagId' => "''",
        ];

        // add variables from settings
        $settings = $this->xmlGetter->getDocXml("settings");
        if (!$settings) {
            throw new \Exception("no settings document");
        }

        $xpath = new \DOMXPath($settings);
        $nodelist = $xpath->query("//proj:variable");

        for ($i = $nodelist->length - 1; $i >= 0; $i--) {
            $node = $nodelist->item($i);
            $variables["var-" . $node->getAttribute("name")] = "'" . htmlspecialchars($node->getAttribute("value")) . "'";
        }

        // now add to xslt
        foreach ($params as $key => $value) {
            $n = $doc->createElementNS("http://www.w3.org/1999/XSL/Transform", "xsl:param");
            $n->setAttribute("name", $key);
            if (is_string($value) || !empty($value)) {
                $n->setAttribute("select", $value);
            } else {
                $n->setAttribute("select", "false()");
            }
            $root->appendChild($n);
        }
        foreach ($variables as $key => $value) {
            $n = $doc->createElementNS("http://www.w3.org/1999/XSL/Transform", "xsl:variable");
            $n->setAttribute("name", $key);
            $n->setAttribute("select", $value);
            $root->appendChild($n);
        }

        $xpath = new \DOMXPath($doc);
        $comments = $xpath->query("//comment()");

        for ($i = $comments->length - 1; $i >= 0; $i--) {
            $node = $comments->item($i);

            $node->parentNode->removeChild($node);
        }


        $this->xsltCache->set($xslFile, $doc);

        return $doc;
    }
    // }}}
    // {{{ addXsltIncludes()
    protected function addXsltIncludes($doc, $files)
    {
        $root = $doc->documentElement;

        foreach ($files as $file) {
            $n = $doc->createElementNS("http://www.w3.org/1999/XSL/Transform", "xsl:include");
            $n->setAttribute("href", rawurlencode($file));
            $root->appendChild($n);
        }
    }
    // }}}

    // {{{ transformUrl()
    public function transformUrl($urlPath, $lang)
    {
        $this->lang = $lang;

        // the page tree can change during a request (adding or renaming a
        // page), so the navigation snapshot is rebuilt for every transform
        $this->xmlnav = null;
        \Depage\Cms\Streams\XmlDb::resetDocuments();

        list($pageId, $pagedataId, $this->currentPath) = $this->getPageIdFor($urlPath);

        if ($pageId === false || $pagedataId === false) {
            // php fallback for transparent php links
            $this->currentPath = preg_replace("/\.html$/", ".php", $urlPath);

            list($pageId, $pagedataId, $this->currentPath) = $this->getPageIdFor($this->currentPath);
        }
        if ($pageId === false || $pagedataId === false) {
            throw new \Exception("page '{$urlPath}' does not exist");
        }

        $this->savePath = $this->project->getProjectPath() . "cache-" . $this->template . "-" . $this->lang . $this->currentPath;

        $content = $this->transformDoc($pageId, $pagedataId, $lang);

        return $content;
    }
    // }}}
    // {{{ transformDoc()
    public function transformDoc($pageId, $pagedataId, $lang)
    {
        $this->lang = $lang;
        $id = $lang;
        $templateName = $this->template . "-" . $this->previewType . $this->publishId;

        if (!is_null($this->transformCache) && $this->transformCache->exist($pagedataId, $templateName, $id)) {
            $content = $this->transformCache->get($pagedataId, $templateName, $id);

            $this->trace(
                "transformDoc from cache: pageId={$pageId} pagedataId={$pagedataId} template='{$templateName}' lang='{$id}'"
            );

            return $content;
        }

        $pageXml = $this->xmlGetter->getDocXml($pagedataId);
        if ($pageXml === false) {
            throw new \Exception("page does not exist");
        }

        // the root element of the document that is transformed. a page must
        // start with its page element; a different root means the url was
        // resolved to the wrong document.
        $this->trace(
            "transformDoc: pageId={$pageId} pagedataId={$pagedataId} template='{$templateName}' lang='{$id}' "
                . "rootNode=" . ($pageXml->documentElement->nodeName ?? "-")
                . " currentPath='{$this->currentPath}'"
        );

        // the page has its own context. a subdocument that is pulled in during
        // the transform pushes its own context on top, so the page keeps its
        // language, path and link settings without any save and restore.
        $context = new TransformContext("_", $this->lang, $this->currentPath);
        $context->useAbsolutePaths = $this->useAbsolutePaths;
        $context->useBaseUrl = $this->useBaseUrl;

        $this->funcClass->pushContext($context);
        try {
            $this->clearUsedDocuments();
            $this->addToUsedDocuments($pagedataId);
            $params = [
                "currentLang" => $this->lang,
                "currentPageId" => $pageId,
                "currentPagedataId" => $pagedataId,
                "currentPath" => $this->currentPath,
                "currentContentType" => "text/html",
                "currentEncoding" => "UTF-8",
                "projectName" => $this->project->name,
                "depageVersion" => \Depage\Depage\Runner::getName() . " " . \Depage\Depage\Runner::getVersion(),
                "depageIsLive" => $this->isLive ? "true" : "",
                "depagePreviewType" => $this->previewType,
                "baseUrl" => $this->baseUrl,
                "baseUrlStatic" => $this->baseUrlStatic,
            ];
            if (!empty($_GET['__dpPreviewColor'])) {
                $params['currentColorscheme'] = $_GET['__dpPreviewColor'];
            }
            $xsltProc = $this->getXsltProc("_");

            $xsltProc->setParameter("", $params);

            $content = $this->runTransform($xsltProc, $pageXml, [
                "pagedataId" => $pagedataId,
                "pageId" => $pageId,
                "lang" => $lang,
            ]);
        } finally {
            $this->funcClass->popContext();
        }

        $messages = $this->handleLibXmlErrors();

        if (!$content) {
            // a failing transform often gives no libxml message (libxslt
            // aborts without one when a php callback misbehaves or a stream
            // cannot be opened). the last php callback names the part of the
            // template that was being evaluated, so record it with the
            // failure.
            $this->logTransformFailure($pageId, $pagedataId, $lang, $messages);

            $error = "Could not transform the XML document";
            if ($messages) {
                $error .= ":\n" . implode("\n", $messages);
            } else {
                $error .= " (no libxml messages, see logs/depage.log)";
            }

            throw new \Exception($error);
        }

        $cleaner = new \Depage\Html\Cleaner();
        $content = $cleaner->clean($content);


        if (!is_null($this->transformCache)) {
            $this->transformCache->set($pagedataId, $this->getUsedDocuments(), $content, $templateName, $id);
        }

        return $content;
    }
    // }}}
    // {{{ transform()
    /**
     * @brief transform
     *
     * @param mixed $
     * @return void
     **/
    public function transform($xml, $parameters)
    {
        if (is_null($this->xsltProc)) {
            $this->lateInitialize();
        }
        $xsltProc = $this->getXsltProc();

        $xsltProc->setParameter("", $parameters);

        $context = new TransformContext("_", $this->lang, $this->currentPath);
        $context->useAbsolutePaths = $this->useAbsolutePaths;
        $context->useBaseUrl = $this->useBaseUrl;

        $this->funcClass->pushContext($context);
        try {
            $content = $this->runTransform($xsltProc, $xml, [
                "template" => $this->template,
            ]);
        } finally {
            $this->funcClass->popContext();
        }
        $messages = $this->handleLibXmlErrors();

        if (!$content) {
            $this->logTransformFailure("?", "?", $this->lang, $messages);

            $error = "Could not transform the XML document";
            if ($messages) {
                $error .= ":\n" . implode("\n", $messages);
            } else {
                $error .= " (no libxml messages, see logs/depage.log)";
            }

            throw new \Exception($error);
        }

        return $content;
    }
    // }}}
    // {{{ transformSubdoc()
    public function transformSubdoc($docId, $lang, $subtype)
    {
        // an empty subtype means "the whole document", which is the page
        // template ("_"). historically dp:transformDoc(docId, lang) without a
        // subtype was the page, and getXsltProc("") resolved to the page via
        // getXsltTemplate($template, "") globbing "<template>//", which is the
        // same file set as "_" only because glob() ignores an empty segment.
        // that coincidence is what let a fragment end up under a page-like key
        // once the key started carrying the subtype. normalise it here, so key
        // and stylesheet are always chosen from the same, explicit subtype.
        if ($subtype === "") {
            $this->trace(
                "transformSubdoc: docId={$docId} without a subtype, treating it as the page ('_')"
            );
            $subtype = "_";
        }

        $id = $lang;
        $templateName = $this->template . "-" . $this->previewType . $this->publishId . "-" . $subtype;

        // note: the navigation snapshot and the cached stream documents are not
        // reset here. a subdocument transform runs inside the page transform
        // that pulled it in, so wiping the cached pages document mid-run makes
        // the outer transform re-load it in the subdocument's context, without
        // the @status it needs for its active page. the stream caches the
        // statused and the raw variant separately, so a rename in the same
        // request is the only thing that needs the reset, and that happens in
        // transformUrl() before the page is transformed.

        $docId = $this->xmlGetter->docExists($docId);

        if ($docId === false) {
            throw new \Exception("page does not exist");
        }

        if (!is_null($this->transformCache) && $this->transformCache->exist($docId, $templateName, $id)) {
            $content = new \DOMDocument();
            $success = $content->loadXML($this->transformCache->get($docId, $templateName, $id));

            if ($success) {
                $this->addToUsedDocumentsFor($subtype, ...$this->transformCache->getUsedFor($docId, $templateName, $id));

                return $content;
            }
        }

        $pageXml = $this->xmlGetter->getDocXml($docId);

        $this->clearUsedDocuments($subtype);
        $this->addToUsedDocumentsFor($subtype, $docId);
        $params = [
            "currentLang" => $lang,
            "currentPath" => "",
            "currentPagedataId" => $docId,
            "currentContentType" => "text/html",
            "currentEncoding" => "UTF-8",
            "projectName" => $this->project->name,
            "depageVersion" => \Depage\Depage\Runner::getName() . " " . \Depage\Depage\Runner::getVersion(),
            "depageIsLive" => $this->isLive ? "true" : "",
            "depagePreviewType" => $this->previewType,
            "baseUrl" => $this->baseUrl,
            "baseUrlStatic" => $this->baseUrlStatic,
        ];
        $xsltProc = $this->getXsltProc($subtype);

        $xsltProc->setParameter("", $params);

        // a subdocument has its own context: no page path (links are made
        // relative to the base url) and no absolute paths. it is pushed on top
        // of the outer transform's context, so a nested transform neither reads
        // nor overwrites the outer one's language, path or link settings.
        $context = new TransformContext($subtype, $lang, "");
        $context->useAbsolutePaths = false;
        $context->useBaseUrl = true;

        $this->registerTransformShutdownLogger();
        $this->logTransform(["docId" => $docId, "subtype" => $subtype]);

        $this->funcClass->pushContext($context);
        try {
            $content = $xsltProc->transformToDoc($pageXml);
        } finally {
            $this->funcClass->popContext();
        }
        $messages = $this->handleLibXmlErrors();

        if (!$content) {
            $error = "Could not transform the XML document:\n" . implode("\n", $messages);

            throw new \Exception($error);
        }

        if (!is_null($this->transformCache)) {
            $contentString = $content->saveXML();
            if (!empty($contentString)) {
                $this->transformCache->set($docId, $this->getUsedDocuments($subtype), $contentString, $templateName, $id);
            }
        }

        return $content;
    }
    // }}}
    // {{{ saveTransformed()
    /**
     * @return  bool
     */
    protected function saveTransformed($savePath, $content): bool
    {
        $dynamic = array(
            "php",
        );
        $info = pathinfo($savePath);
        if (!is_dir($info['dirname'])) {
            @mkdir($info['dirname'], 0777, true);
        }

        // a file that already exists belongs to whatever was rendered for this
        // url before. after a rename that can be another page, so the state is
        // logged to tell a stale file from a fresh transform.
        $existed = file_exists($savePath);
        $this->trace(
            "saveTransformed: path='{$savePath}' existed=" . ($existed ? "yes" : "no")
                . ($existed ? " mtime=" . date("c", filemtime($savePath)) : "")
                . " bytes=" . strlen((string) $content)
        );

        file_put_contents($savePath, $content);

        return in_array($info['extension'], $dynamic);
    }
    // }}}
    // {{{ display()
    public function display($urlPath, $lang)
    {
        $html = $this->transformUrl($urlPath, $lang);

        // cache transformed source to be served by browser directly
        $dynamic = $this->saveTransformed($this->savePath, $html);

        if ($dynamic) {
            // tell index php to load the dynamic content
            $GLOBALS['replacementScript'] = $this->savePath;

            return "";
        }

        return $html;
    }
    // }}}

    // {{{ clearUsedDocuments()
    /**
     * @brief clearUsedDocuments
     *
     * @param mixed
     * @return void
     **/
    protected function clearUsedDocuments($subtype = "_")
    {
        if ($subtype == "_") {
            $this->usedDocuments = [];
            $this->usedDocuments["_"] = [];
        } else {
            $this->usedDocuments[$subtype] = [];
        }
    }
    // }}}
    // {{{ addToUsedDocuments()
    /**
     * @brief addToUsedDocuments
     *
     * @param mixed $docId
     * @return void
     **/
    public function addToUsedDocuments(...$docIds)
    {
        $subtype = "_";
        if (!is_null($this->funcClass)) {
            $context = $this->funcClass->context();
            $subtype = $context->subtype;
        }

        $this->addToUsedDocumentsFor($subtype, ...$docIds);
    }
    // }}}
    // {{{ addToUsedDocumentsFor()
    /**
     * @brief addToUsedDocumentsFor
     *
     * records the documents a transform depends on under the page key ("_")
     * and under the subtype that is running, so a subdocument can be
     * invalidated without invalidating the page transform and the other way
     * around.
     *
     * @param string $subtype
     * @param mixed  $docIds
     *
     * @return void
     **/
    protected function addToUsedDocumentsFor($subtype, ...$docIds)
    {
        foreach ($docIds as $id) {
            $this->usedDocuments["_"][$id] = true;
        }
        if ($subtype === "" || $subtype === "_") {
            return;
        }
        foreach ($docIds as $id) {
            $this->usedDocuments[$subtype][$id] = true;
        }
    }
    // }}}
    // {{{ getUsedDocuments()
    /**
     * @brief getUsedDocuments
     *
     * @param mixed
     * @return void
     **/
    public function getUsedDocuments($subtype = "_")
    {
        return array_keys($this->usedDocuments[$subtype]);
    }
    // }}}

    // {{{ registerStreams
    /**
     * @return  null
     */
    protected function registerStreams($proc, XsltFunctions $funcClass)
    {
        /*
         * @todo
         * call:doctype -> not necessary anymore, replace in debug xsl
         */

        // the xmldb stream keeps the documents it loaded for the lifetime of
        // the transform, so the cache is cleared before the streams are set
        // up for a new transform
        \Depage\Cms\Streams\XmlDb::resetDocuments();

        // register stream to get documents from xmldb
        \Depage\Cms\Streams\XmlDb::registerStream("xmldb", [
            "xmldb" => $this->xmlGetter,
            "transformer" => $this,
            "funcClass" => $funcClass,
        ]);

        // register stream to get page-links
        \Depage\Cms\Streams\Pageref::registerStream("pageref", [
            "transformer" => $this,
            "funcClass" => $funcClass,
        ]);

        // register stream to get links to library
        \Depage\Cms\Streams\Libref::registerStream("libref", [
            "transformer" => $this,
            "funcClass" => $funcClass,
        ]);
        \Depage\Cms\Streams\Libref::registerStream("libid", [
            "transformer" => $this,
            "funcClass" => $funcClass,
        ]);

        // register stream to get file info through document() instead of a
        // php callback (see Depage\Cms\Streams\Fileinfo)
        \Depage\Cms\Streams\Fileinfo::registerStream("fileinfo", [
            "transformer" => $this,
            "funcClass" => $funcClass,
        ]);

        // register stream to get transformed subdocuments through document()
        // instead of a php callback (see Depage\Cms\Streams\Transformed)
        \Depage\Cms\Streams\Transformed::registerStream("transformed", [
            "transformer" => $this,
            "funcClass" => $funcClass,
        ]);
    }
    // }}}
    // {{{ registerFunctions
    /**
     * @return  null
     */
    protected function registerFunctions($proc, XsltFunctions $funcClass)
    {
        \Depage\Cms\Xslt\FuncDelegate::resetFunctions();
        \Depage\Cms\Xslt\FuncDelegate::registerFunctions($proc, [
            "atomizeText" => [$funcClass, "atomizeText"],
            "autokeywords" => [$funcClass, "autokeywords"],
            "changesrc" => [$funcClass, "changeSrc"],
            "cssEscape" => [$funcClass, "cssEscape"],
            "fileinfo" => [$funcClass, "fileinfo"],
            "filesInFolder" => [$funcClass, "filesInFolder"],
            "formatDate" => [$funcClass, "formatDate"],
            "getLibRef" => [$funcClass, "getLibRef"],
            "getPageRef" => [$funcClass, "getPageRef"],
            "getUseAbsolutePaths" => [$funcClass, "getUseAbsolutePaths"],
            "getUseBaseUrl" => [$funcClass, "getUseBaseUrl"],
            "glob" => [$funcClass, "glob"],
            "includeUnparsed" => [$funcClass, "includeUnparsed"],
            "jsEscape" => [$funcClass, "JsEscape"],
            "phpEscape" => [$funcClass, "phpEscape"],
            "replaceEmailChars" => [$funcClass, "ReplaceEmailChars"],
            "setUseAbsolutePaths" => [$funcClass, "setUseAbsolutePaths"],
            "setUseBaseUrl" => [$funcClass, "setUseBaseUrl"],
            "tolower" => "mb_strtolower",
            "transformDoc" => [$this, "transformSubdoc"],
            "urlencode" => "rawurlencode",
            "urlPathEncode" => [$funcClass, "urlPathEncode"],
            "urlinfo" => [$funcClass, "urlinfo"],
        ]);
    }
    // }}}
    // {{{ registerAliases()
    /**
     * @brief registerAliases
     *
     * @param mixed $aliases
     * @return void
     **/
    public function registerAliases($aliases)
    {
        $this->aliases = $aliases;
    }
    // }}}

    // {{{ getPageIdFor
    /**
     * @return  null
     */
    public function getPageIdFor($urlPath)
    {
        $xmlnav = $this->getXmlNav();

        // the navigation urls keep the extension of the page's file_type.
        // when html pages are routed through php they are requested as .php,
        // so the lookup falls back to the stored .html url
        $lookupPaths = [$urlPath];
        if ($this->routeHtmlThroughPhp) {
            $lookupPaths[] = preg_replace("/\.php$/", ".html", $urlPath);
            $lookupPaths[] = preg_replace("/\.html$/", ".php", $urlPath);
        }

        foreach (array_unique($lookupPaths) as $lookupPath) {
            if ($pageId = $xmlnav->getPageId($lookupPath)) {
                break;
            }
        }

        if (!$pageId && !empty($this->aliases)) {
            foreach ($this->aliases as $regex => $repl) {
                $regex = "/" . str_replace("/", "\/", $regex) . "/";
                $lookupPath = preg_replace($regex, $repl, $urlPath);
                if ($pageId = $xmlnav->getPageId($lookupPath)) {
                    $urlPath = $lookupPath;
                    break;
                }
            }
        }

        if ($pageId) {
            $docRef = $xmlnav->getPageDataId($pageId);

            // a page whose html is routed through php has to be saved and
            // served as php, otherwise the php code is printed instead of
            // executed. the stored url is not rewritten because links and
            // navigation still point at the .html url
            if ($this->routeHtmlThroughPhp && $xmlnav->getFileType($pageId) == "html") {
                $urlPath = preg_replace("/\.html$/", ".php", $urlPath);
            }

            $this->logUrlResolution($urlPath, $pageId, $docRef);

            return [$pageId, $docRef, $urlPath];
        }

        $this->trace("url not resolved: urlPath='{$urlPath}'");

        return [false, false, false];
    }
    // }}}
    // {{{ logUrlResolution()
    /**
     * @brief logUrlResolution
     *
     * logs how a requested url was resolved to a page and its data document.
     *
     * when a page was renamed or added, a request can end up rendering a
     * subtree instead of the page, or nothing at all. the log line names the
     * pages-tree node the url resolved to, so it can be compared with the
     * document that is actually transformed.
     *
     * @param string $urlPath resolved url
     * @param int    $pageId page id from the navigation
     * @param string $docRef document name of the page data
     *
     * @return null
     */
    protected function logUrlResolution($urlPath, $pageId, $docRef)
    {
        $nodeName = "-";
        $nodeUrl = "";

        try {
            $xmlnav = $this->getXmlNav();

            // the node is looked up by document reference, which is what
            // getPageDataId() returns for a page id
            $node = null;
            $reflection = new \ReflectionProperty($xmlnav, "nodeByDocRef");
            $reflection->setAccessible(true);
            $nodes = $reflection->getValue($xmlnav);
            $node = $nodes[$docRef] ?? null;

            if ($node) {
                $nodeName = $node->nodeName;
                $nodeUrl = $node->getAttribute("url");
            }
        } catch (\Throwable $e) {
            $nodeName = "error: " . $e->getMessage();
        }

        $this->trace(
            "url resolved: urlPath='{$urlPath}' pageId={$pageId} pagedataId='{$docRef}' navNode={$nodeName} navUrl='{$nodeUrl}'"
        );
    }
    // }}}

    // {{{ getXmlNav()
    /**
     * @brief getXmlNav
     *
     * @param mixed
     * @return void
     **/
    public function getXmlNav()
    {
        if (is_null($this->xmlnav)) {
            $this->xmlnav = new \Depage\Cms\XmlNav();
            $this->xmlnav->routeHtmlThroughPhp = $this->routeHtmlThroughPhp;
            $this->xmlnav->setXmlGetter($this->xmlGetter);
            $this->xmlnav->setPageXml($this->xmlGetter->getDocXml('pages'));
        }

        return $this->xmlnav;
    }
    // }}}

    // {{{ handleLibXmlErrors()
    /**
     * @brief handleLibXmlErrors
     *
     * @param mixed
     * @return void
     **/
    protected function handleLibXmlErrors()
    {
        $messages = [];
        $errors = libxml_get_errors();
        foreach ($errors as $error) {
            $errorStr = $error->message . " in " . $error->file . " on line " . $error->line;
            $this->log->warning("LibXMLError: " . $errorStr);
            $messages[] = $errorStr;
        }
        libxml_clear_errors();

        return $messages;
    }
    // }}}

    // {{{ logTransformFailure()
    /**
     * @brief logTransformFailure
     *
     * logs a failed xslt transform with the information needed to find the
     * cause: the page, the template, the language and the libxml messages.
     *
     * libxslt sometimes fails without reporting any message, which used to
     * leave only an empty "Could not transform the XML document" in the
     * browser. the entry in the log always names the document that failed.
     *
     * @param   $pageId, $pagedataId (int) ids of the page and its data
     * @param   $lang (string) language of the transform
     * @param   $messages (array) libxml messages, may be empty
     *
     * @return  null
     */
    protected function logTransformFailure($pageId, $pagedataId, $lang, array $messages)
    {
        $reason = count($messages) ? implode(" | ", $messages) : "no libxml messages";

        // a transform can end with false and no libxml message when a php
        // callback cannot be dispatched or a stream cannot be opened. record
        // the state known at this point so the cause is visible in the log.
        $hints = [];
        if (!count($messages)) {
            $hints[] = "registered php callbacks: " . count(\Depage\Cms\Xslt\FuncDelegate::registeredNames());
            $hints[] = "last php callback: " . (\Depage\Cms\Xslt\FuncDelegate::lastCalled() ?: "-");
            $hints[] = "Transformer class loaded: " . (class_exists("Depage\\Transformer\\Transformer", false) ? "yes" : "no");
            $hints[] = "XsltFunctions class loaded: " . (class_exists("Depage\\Transformer\\XsltFunctions", false) ? "yes" : "no");
        }

        $this->log->error(
            "transform failed for page {$pageId} (pagedata {$pagedataId}, template '{$this->template}', type '{$this->previewType}', lang '{$lang}'): "
                . $reason . ($hints ? " [" . implode("; ", $hints) . "]" : ""),
            [
                "pageId" => $pageId,
                "pagedataId" => $pagedataId,
                "template" => $this->template,
                "previewType" => $this->previewType,
                "lang" => $lang,
                "path" => $this->currentPath,
            ]
        );
    }
    // }}}
    // {{{ runTransform()
    /**
     * @brief runTransform
     *
     * runs the xslt transformation and logs what was transformed, so that a
     * failing preview can be traced back to the document and the template
     * that caused it. the libxslt internals can also fail hard, for example
     * on a malformed document or a stylesheet that recurses too deep, and
     * then the script ends without an exception; the shutdown function
     * registered here logs those cases as well.
     *
     * @param   $xsltProc (object) the xslt processor with the imported
     *                    stylesheet
     * @param   $pageXml (object) the document to transform
     * @param   $context (array) information about the current transform,
     *                    written to the log
     *
     * @return  string|false the transformed document, false on failure
     */
    protected function runTransform($xsltProc, $pageXml, $context = [])
    {
        $this->registerTransformShutdownLogger();

        $this->logTransform($context);

        return $xsltProc->transformToXml($pageXml);;
    }
    // }}}

    // {{{ logTransform()
    /**
     * @brief logTransform
     *
     * writes the context of the current transform to the log, so that the
     * entry can be matched with the page and the template that were used.
     *
     * @param   $context (array) information about the current transform
     *
     * @return  null
     */
    protected function logTransform($context)
    {
        $parts = [];
        foreach ($context as $key => $value) {
            if ($value === null || $value === "") {
                continue;
            }
            $parts[] = "{$key}={$value}";
        }

        $this->trace(
            "transform: " . implode(" ", $parts) .
            " (template: {$this->template}, previewType: {$this->previewType}, lang: {$this->lang})"
        );
    }
    // }}}
    // {{{ trace()
    /**
     * @brief trace
     *
     * writes a trace line when DEPAGE_TRANSFORM_TRACE=1 is set, see $traces.
     *
     * @param string $message
     *
     * @return null
     */
    protected function trace($message)
    {
        if (!$this->traces) {
            return;
        }

        if (is_null($this->traceLog)) {
            $this->traceLog = \Depage\Log\LogFactory::traceLogger();
        }
        $this->traceLog->debug("depage-transform: " . $message);
    }
    // }}}
    // {{{ traceStream()
    /**
     * @brief traceStream
     *
     * public wrapper so the stream wrappers can write to the same transform
     * trace. used to record which transformed:// urls a single transform run
     * asks for, so a page and a subdocument that resolve to the same url (and
     * therefore share libxslt's document() cache) become visible.
     *
     * @param string $message
     *
     * @return null
     */
    public function traceStream($message)
    {
        $this->trace($message);
    }
    // }}}

    // {{{ registerTransformShutdownLogger()
    /**
     * @brief registerTransformShutdownLogger
     *
     * registers a shutdown function that logs a fatal error of the current
     * request. a hard failure inside libxslt, for example a segmentation
     * fault or an out of memory condition, ends the script without an
     * exception, so neither the error handler of the runner nor the error
     * method of the ui handler is called and the failure would stay
     * invisible. the shutdown function runs in that case and writes the
     * error to the log.
     *
     * the function is registered once per request, the guard keeps the
     * shutdown function list from growing over many transforms.
     *
     * @return  null
     */
    protected function registerTransformShutdownLogger()
    {
        static $registered = false;

        if ($registered) {
            return;
        }
        $registered = true;

        register_shutdown_function(function () {
            $error = error_get_last();

            // only fatal errors end the script without an exception, the
            // other types are handled by the error handler of the runner
            if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR])) {
                return;
            }

            $log = \Depage\Log\LogFactory::factory([], "transformer");
            $log->critical(
                "Fatal error during transform: {$error['message']} in '{$error['file']}' on line {$error['line']}"
            );
        });
    }
    // }}}

    // {{{ __sleep()
    /**
     * allows Depage\Db\Pdo-object to be serialized
     */
    public function __sleep()
    {
        return array(
            'xmlGetter',
            'project',
            'template',
            'xsltPath',
            'xmlPath',
            'transformCache',
            'baseUrl',
            'baseUrlStatic',
            'publishId',
        );
    }
    // }}}
    // {{{ __wakeup()
    /**
     * allows Depage\Db\Pdo-object to be unserialized
     */
    public function __wakeup()
    {
        $this->lateInitialize();
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
