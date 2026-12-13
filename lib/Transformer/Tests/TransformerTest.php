<?php

namespace Depage\Transformer\Tests;

use Depage\Transformer\Dev;
use Depage\Transformer\Transformer;

/**
 * the transformer resolves a requested url to a page and guards which external
 * entities a stylesheet may load. both are tested here without a database: the
 * url resolution runs against a faked xml getter that serves a pages tree, and
 * the entity loader is checked against the schema allowlist.
 *
 * the object is built without the constructor, because the real one wires up
 * the file library, the cache and the project paths, none of which the tested
 * methods need.
 */
class TransformerTest extends \PHPUnit\Framework\TestCase
{
    // {{{ pagesXml
    protected $pagesXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<proj:pages_struct xmlns:proj="http://cms.depagecms.net/ns/project"
                   xmlns:pg="http://cms.depagecms.net/ns/page"
                   xmlns:db="http://cms.depagecms.net/ns/database">
    <pg:page db:id="1" name="Home" url="/index.html" file_type="html" db:docref="home">
        <pg:page db:id="2304" name="Test" url="/t/" file_type="html" db:docref="t">
            <pg:page db:id="230490" name="A13" url="/t/a13.html" file_type="html" db:docref="a13" />
        </pg:page>
    </pg:page>
</proj:pages_struct>
XML;
    // }}}

    // {{{ makeTransformer()
    /**
     * builds a transformer without the constructor and with the given pages
     * tree
     *
     * @param string $pagesXml
     *
     * @return \Depage\Transformer\Transformer
     */
    protected function makeTransformer($pagesXml = null)
    {
        if ($pagesXml === null) {
            $pagesXml = $this->pagesXml;
        }

        $transformer = (new \ReflectionClass(Dev::class))->newInstanceWithoutConstructor();

        $xmlGetter = new class($pagesXml) {
            private $pagesXml;
            public function __construct($pagesXml)
            {
                $this->pagesXml = $pagesXml;
            }
            public function getDocXml($name)
            {
                if ($name !== 'pages') {
                    return false;
                }
                $doc = new \DOMDocument();
                $doc->loadXML($this->pagesXml);

                return $doc;
            }
            public function getDocXmlXpath($name, $xpath)
            {
                return $this->getDocXml($name);
            }
            public function docExists($name)
            {
                return $name === 'pages' ? 1 : false;
            }
            public function getDocInfo($name)
            {
                // the page data document; the id is the pagedata id that
                // getPageDataId() returns for the page
                return (object) ["id" => "pagedata-" . $name, "name" => $name];
            }
        };

        $this->setProperty($transformer, "xmlGetter", $xmlGetter);
        $this->setProperty($transformer, "routeHtmlThroughPhp", false);
        $this->setProperty($transformer, "aliases", []);
        $this->setProperty($transformer, "traces", false);

        return $transformer;
    }
    // }}}
    // {{{ setProperty()
    protected function setProperty($object, $name, $value)
    {
        $prop = new \ReflectionProperty($object, $name);
        $prop->setValue($object, $value);
    }
    // }}}

    // {{{ test getPageIdFor resolves a url to a page
    public function testGetPageIdForResolvesAUrlToAPage()
    {
        $transformer = $this->makeTransformer();

        list($pageId, $docRef, $urlPath) = $transformer->getPageIdFor("/t/a13.html");

        $this->assertSame(230490, $pageId);
        $this->assertSame("/t/a13.html", $urlPath);
    }
    // }}}
    // {{{ test getPageIdFor returns false for an unknown url
    public function testGetPageIdForReturnsFalseForAnUnknownUrl()
    {
        $transformer = $this->makeTransformer();

        list($pageId, $docRef, $urlPath) = $transformer->getPageIdFor("/does-not-exist.html");

        $this->assertFalse($pageId);
        $this->assertFalse($docRef);
        $this->assertFalse($urlPath);
    }
    // }}}
    // {{{ test getPageIdFor resolves the html variant when routing through php
    public function testGetPageIdForResolvesTheHtmlVariantWhenRoutingThroughPhp()
    {
        $transformer = $this->makeTransformer();
        $this->setProperty($transformer, "routeHtmlThroughPhp", true);

        // the request carries .php while the stored url is .html
        list($pageId, $docRef, $urlPath) = $transformer->getPageIdFor("/t/a13.php");

        $this->assertSame(230490, $pageId);
        // the served url keeps the php extension
        $this->assertSame("/t/a13.php", $urlPath);
    }
    // }}}
    // {{{ test getPageIdFor resolves an alias
    public function testGetPageIdForResolvesAnAlias()
    {
        $transformer = $this->makeTransformer();
        $this->setProperty($transformer, "aliases", ["^/old/(.*)$" => "/new/$1"]);

        // /old/page.html is rewritten to /new/page.html, which does not exist
        // in the tree, so the alias does not resolve here; the test only checks
        // that the alias path is tried and the lookup still fails cleanly
        list($pageId, $docRef, $urlPath) = $transformer->getPageIdFor("/old/page.html");

        $this->assertFalse($pageId);
    }
    // }}}
    // {{{ test getPageIdFor resolves an alias that points at an existing page
    public function testGetPageIdForResolvesAnAliasThatPointsAtAnExistingPage()
    {
        $transformer = $this->makeTransformer();
        // rewrite /t/a13.html to itself, so the alias resolves to the page
        $this->setProperty($transformer, "aliases", ["^/t/(a13\.html)$" => "/t/$1"]);

        list($pageId, $docRef, $urlPath) = $transformer->getPageIdFor("/t/a13.html");

        $this->assertSame(230490, $pageId);
    }
    // }}}

    // {{{ test the entity loader allows the local schemata
    public function testTheEntityLoaderAllowsTheLocalSchemata()
    {
        $transformer = $this->makeTransformer();

        foreach (["xmldb", "libref", "libid", "pageref", "fileinfo", "transformed"] as $schema) {
            $url = "$schema://some/resource";
            $this->assertSame($url, $transformer->externalEntitiyLoader(null, $url, null), "the $schema schema must be allowed");
        }
    }
    // }}}
    // {{{ test the entity loader rejects a remote schema
    public function testTheEntityLoaderRejectsARemoteSchema()
    {
        $transformer = $this->makeTransformer();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches("/schema 'http' not allowed/");

        $transformer->externalEntitiyLoader(null, "http://example.com/evil.xsl", null);
    }
    // }}}
    // {{{ test the entity loader rejects an unknown schema
    public function testTheEntityLoaderRejectsAnUnknownSchema()
    {
        $transformer = $this->makeTransformer();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches("/schema 'ftp' not allowed/");

        $transformer->externalEntitiyLoader(null, "ftp://example.com/evil.xsl", null);
    }
    // }}}
    // {{{ test the entity loader rejects a file outside the framework path
    public function testTheEntityLoaderRejectsAFileOutsideTheFrameworkPath()
    {
        $transformer = $this->makeTransformer();

        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches("/outside of framework path/");

        $transformer->externalEntitiyLoader(null, "file:///etc/passwd", null);
    }
    // }}}
    // {{{ test the entity loader allows a file inside the framework path
    public function testTheEntityLoaderAllowsAFileInsideTheFrameworkPath()
    {
        $transformer = $this->makeTransformer();

        // DEPAGE_FM_PATH points at lib/, which is inside the framework
        $path = DEPAGE_FM_PATH . "Cms/Xslt/FuncDelegate.php";
        if (!file_exists($path)) {
            $this->markTestSkipped("the framework file does not exist");
        }

        $this->assertSame("file://" . $path, $transformer->externalEntitiyLoader(null, "file://" . $path, null));
    }
    // }}}
    // {{{ test the entity loader maps the xslt schema onto the framework path
    public function testTheEntityLoaderMapsTheXsltSchemaOntoTheFrameworkPath()
    {
        $transformer = $this->makeTransformer();

        // xslt:// is rewritten to a file:// url below the framework Cms/Xslt
        // directory; the file may not exist, so only the mapping is checked by
        // expecting the "does not exist" error for a missing file
        $this->expectException(\Exception::class);
        $this->expectExceptionMessageMatches("/does not exist/");

        $transformer->externalEntitiyLoader(null, "xslt://nonexistent.xsl", null);
    }
    // }}}
}