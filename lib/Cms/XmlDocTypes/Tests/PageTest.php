<?php

namespace Depage\Cms\XmlDocTypes\Tests;

use Depage\Cms\XmlDocTypes\Page;

/**
 * the page doctype validates and rewrites the page xml while it is read and
 * written: page references are turned into pageref:// urls, the release status
 * is stamped onto the document, and the history version is marked as released.
 *
 * the pure rewriting methods are tested here with a doctype that is built
 * without a database: the constructor of the real class walks the project
 * templates, which needs the file system, so the test builds the object
 * through a subclass that skips it and sets only the collaborators the tested
 * method touches.
 */
class PageTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makePage()
    /**
     * builds a page doctype without a database
     *
     * the real constructor runs initAvailableNodes(), which reads the project
     * templates from the file system. the tested methods only need the
     * document (and, for the release status, its doc info and history), so the
     * test builds the object through a subclass that skips the constructor and
     * injects a fake document.
     *
     * @param object $document
     *
     * @return \Depage\Cms\XmlDocTypes\Page
     */
    protected function makePage($document = null)
    {
        $page = (new \ReflectionClass(Page::class))->newInstanceWithoutConstructor();

        if ($document !== null) {
            $prop = new \ReflectionProperty(Page::class, "document");
            $prop->setValue($page, $document);
        }

        return $page;
    }
    // }}}
    // {{{ makeDocument()
    /**
     * builds a document fake that answers the doc info and the history
     *
     * @param \DateTime $lastchange
     * @param array $versions
     *
     * @return object
     */
    protected function makeDocument($lastchange, array $versions = [])
    {
        $docInfo = (object) ["lastchange" => $lastchange];

        $history = new class($versions) {
            private $versions;
            public function __construct($versions)
            {
                $this->versions = $versions;
            }
            public function getVersions($published = null, $maxResults = null)
            {
                return $this->versions;
            }
        };

        return new class($docInfo, $history) {
            private $docInfo;
            private $history;
            public function __construct($docInfo, $history)
            {
                $this->docInfo = $docInfo;
                $this->history = $history;
            }
            public function getDocInfo()
            {
                return $this->docInfo;
            }
            public function getHistory()
            {
                return $this->history;
            }
        };
    }
    // }}}
    // {{{ makeVersion()
    protected function makeVersion($lastsaved)
    {
        return (object) ["lastsaved" => $lastsaved];
    }
    // }}}

    // {{{ test updatePagerefs turns href_id into a pageref href
    public function testUpdatePagerefsTurnsHrefIdIntoAPagerefHref()
    {
        $page = $this->makePage();

        $doc = new \DOMDocument();
        $doc->loadXML('<page><a href_id="42">link</a></page>');

        $changed = $this->callUpdatePagerefs($page, $doc->documentElement);

        $this->assertTrue($changed);
        $this->assertSame("pageref://42", $doc->getElementsByTagName("a")->item(0)->getAttribute("href"));
    }
    // }}}
    // {{{ test updatePagerefs removes the href_id attribute
    public function testUpdatePagerefsRemovesTheHrefIdAttribute()
    {
        $page = $this->makePage();

        $doc = new \DOMDocument();
        $doc->loadXML('<page><a href_id="42">link</a></page>');

        $this->callUpdatePagerefs($page, $doc->documentElement);

        $this->assertFalse($doc->getElementsByTagName("a")->item(0)->hasAttribute("href_id"));
    }
    // }}}
    // {{{ test updatePagerefs leaves a node without href_id alone
    public function testUpdatePagerefsLeavesANodeWithoutHrefIdAlone()
    {
        $page = $this->makePage();

        $doc = new \DOMDocument();
        $doc->loadXML('<page><a href="/existing.html">link</a></page>');

        $changed = $this->callUpdatePagerefs($page, $doc->documentElement);

        $this->assertFalse($changed, "a node without href_id is left alone");
        $this->assertSame("/existing.html", $doc->getElementsByTagName("a")->item(0)->getAttribute("href"));
    }
    // }}}
    // {{{ test updatePagerefs rewrites every matching node
    public function testUpdatePagerefsRewritesEveryMatchingNode()
    {
        $page = $this->makePage();

        $doc = new \DOMDocument();
        $doc->loadXML('<page><a href_id="1"/><a href_id="2"/><b href="/keep.html"/></page>');

        $this->callUpdatePagerefs($page, $doc->documentElement);

        $links = $doc->getElementsByTagName("a");
        $this->assertSame("pageref://1", $links->item(0)->getAttribute("href"));
        $this->assertSame("pageref://2", $links->item(1)->getAttribute("href"));
    }
    // }}}
    // {{{ test addReleaseStatusAttributes marks a released document
    public function testAddReleaseStatusAttributesMarksAReleasedDocument()
    {
        // the document changed after the last saved version, so the version is
        // the newer one and the document counts as released
        $document = $this->makeDocument(
            new \DateTime("2024-01-01 10:00:00"),
            [$this->makeVersion(new \DateTime("2024-01-02 10:00:00"))]
        );
        $page = $this->makePage($document);

        $doc = new \DOMDocument();
        $doc->loadXML("<page/>");

        $page->addReleaseStatusAttributes($doc->documentElement);

        $this->assertSame(
            "true",
            $doc->documentElement->getAttributeNS("http://cms.depagecms.net/ns/database", "released")
        );
    }
    // }}}
    // {{{ test addReleaseStatusAttributes marks an unreleased document
    public function testAddReleaseStatusAttributesMarksAnUnreleasedDocument()
    {
        // the document did not change since the last saved version, so it is
        // not released
        $document = $this->makeDocument(
            new \DateTime("2024-01-02 10:00:00"),
            [$this->makeVersion(new \DateTime("2024-01-01 10:00:00"))]
        );
        $page = $this->makePage($document);

        $doc = new \DOMDocument();
        $doc->loadXML("<page/>");

        $page->addReleaseStatusAttributes($doc->documentElement);

        $this->assertSame(
            "false",
            $doc->documentElement->getAttributeNS("http://cms.depagecms.net/ns/database", "released")
        );
    }
    // }}}
    // {{{ test addReleaseStatusAttributes marks a document without versions as unreleased
    public function testAddReleaseStatusAttributesMarksADocumentWithoutVersionsAsUnreleased()
    {
        $document = $this->makeDocument(new \DateTime("2024-01-01 10:00:00"), []);
        $page = $this->makePage($document);

        $doc = new \DOMDocument();
        $doc->loadXML("<page/>");

        $page->addReleaseStatusAttributes($doc->documentElement);

        $this->assertSame(
            "false",
            $doc->documentElement->getAttributeNS("http://cms.depagecms.net/ns/database", "released")
        );
    }
    // }}}
    // {{{ test testDocumentForHistory marks the version as released
    public function testTestDocumentForHistoryMarksTheVersionAsReleased()
    {
        $page = $this->makePage();

        $doc = new \DOMDocument();
        $doc->loadXML("<page/>");

        $page->testDocumentForHistory($doc);

        $this->assertSame(
            "true",
            $doc->firstChild->getAttributeNS("http://cms.depagecms.net/ns/database", "released")
        );
    }
    // }}}

    // {{{ callUpdatePagerefs()
    /**
     * calls the protected updatePagerefs() on the given page
     *
     * @param \Depage\Cms\XmlDocTypes\Page $page
     * @param \DOMElement $node
     *
     * @return bool
     */
    protected function callUpdatePagerefs($page, $node)
    {
        $method = new \ReflectionMethod($page, "updatePagerefs");

        return $method->invoke($page, $node);
    }
    // }}}
}