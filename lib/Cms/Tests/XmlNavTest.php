<?php

namespace Depage\Cms\Tests;

use Depage\Cms\XmlNav;

/**
 * the xml navigation holds the page tree and answers the lookups the
 * transformer and the ui need: url by page id, page id by url, docref by page
 * id and the active / parent-of-active status attributes for a request url.
 *
 * the tree is built from a fixture document, so no database is needed.
 */
class XmlNavTest extends \PHPUnit\Framework\TestCase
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
            <pg:page db:id="230491" name="A14" url="/t/a14.html" file_type="html" db:docref="a14" />
        </pg:page>
        <pg:redirect db:id="3" name="Redirect" url="/r.php" file_type="php" db:docref="r" />
    </pg:page>
</proj:pages_struct>
XML;
    // }}}

    // {{{ makeNav()
    protected function makeNav()
    {
        $doc = new \DOMDocument();
        $doc->loadXML($this->pagesXml);

        return new XmlNav(null, $doc);
    }
    // }}}

    // {{{ test getUrl maps a page id to its url
    public function testGetUrlMapsPageIdToUrl()
    {
        $nav = $this->makeNav();

        $this->assertSame("/index.html", $nav->getUrl(1));
        $this->assertSame("/t/a13.html", $nav->getUrl(230490));
    }
    // }}}
    // {{{ test getUrl returns false for an unknown page id
    public function testGetUrlReturnsFalseForUnknownPageId()
    {
        $nav = $this->makeNav();

        $this->assertFalse($nav->getUrl(999999));
    }
    // }}}
    // {{{ test getPageId maps a url to its page id
    public function testGetPageIdMapsUrlToPageId()
    {
        $nav = $this->makeNav();

        $this->assertSame(1, $nav->getPageId("/index.html"));
        $this->assertSame(230490, $nav->getPageId("/t/a13.html"));
    }
    // }}}
    // {{{ test getPageId returns false for an unknown url
    public function testGetPageIdReturnsFalseForUnknownUrl()
    {
        $nav = $this->makeNav();

        $this->assertFalse($nav->getPageId("/does-not-exist.html"));
    }
    // }}}
    // {{{ test getDocRef maps a page id to its docref
    public function testGetDocRefMapsPageIdToDocref()
    {
        $nav = $this->makeNav();

        $this->assertSame("home", $nav->getDocRef(1));
        $this->assertSame("a13", $nav->getDocRef(230490));
    }
    // }}}
    // {{{ test getFileType reads the file_type from the node
    public function testGetFileTypeReadsTheFileTypeFromTheNode()
    {
        $nav = $this->makeNav();

        $this->assertSame("html", $nav->getFileType(1));
        $this->assertSame("php", $nav->getFileType(3));
    }
    // }}}
    // {{{ test getFileType returns empty for an unknown page id
    public function testGetFileTypeReturnsEmptyForUnknownPageId()
    {
        $nav = $this->makeNav();

        $this->assertSame("", $nav->getFileType(999999));
    }
    // }}}
    // {{{ test addStatusAttributes marks the active page
    public function testAddStatusAttributesMarksTheActivePage()
    {
        $nav = $this->makeNav();
        $doc = $nav->getPageXml();

        $nav->addStatusAttributes($doc, "/t/a13.html");

        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace("pg", "http://cms.depagecms.net/ns/page");

        $active = $xpath->query("//pg:*[@status='active']");
        $this->assertSame(1, $active->length, "exactly one page is active");
        $this->assertSame("/t/a13.html", $active->item(0)->getAttribute("url"));
    }
    // }}}
    // {{{ test addStatusAttributes marks the parents of the active page
    public function testAddStatusAttributesMarksTheParentsOfTheActivePage()
    {
        $nav = $this->makeNav();
        $doc = $nav->getPageXml();

        $nav->addStatusAttributes($doc, "/t/a13.html");

        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace("pg", "http://cms.depagecms.net/ns/page");

        $parents = $xpath->query("//pg:*[@status='parent-of-active']");
        // the root and the "Test" folder are parents of the active page
        $this->assertSame(2, $parents->length);
    }
    // }}}
    // {{{ test addStatusAttributes leaves the tree alone for an unknown url
    public function testAddStatusAttributesLeavesTheTreeAloneForAnUnknownUrl()
    {
        $nav = $this->makeNav();
        $doc = $nav->getPageXml();

        $nav->addStatusAttributes($doc, "/does-not-exist.html");

        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace("pg", "http://cms.depagecms.net/ns/page");

        $this->assertSame(0, $xpath->query("//pg:*[@status]")->length);
    }
    // }}}
    // {{{ test addStatusAttributes resolves the php variant when routing through php
    public function testAddStatusAttributesResolvesThePhpVariantWhenRoutingThroughPhp()
    {
        $nav = $this->makeNav();
        $nav->routeHtmlThroughPhp = true;
        $doc = $nav->getPageXml();

        // the request carries .php while the stored url is .html
        $nav->addStatusAttributes($doc, "/t/a13.php");

        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace("pg", "http://cms.depagecms.net/ns/page");

        $active = $xpath->query("//pg:*[@status='active']");
        $this->assertSame(1, $active->length, "the .php request must resolve to the .html page");
    }
    // }}}
}