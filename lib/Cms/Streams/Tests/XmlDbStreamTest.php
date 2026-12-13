<?php

namespace Depage\Cms\Streams\Tests;

use Depage\Cms\Streams\XmlDb as XmlDbStream;
use Depage\Transformer\TransformContext;
use Depage\Transformer\XsltFunctions;

/**
 * the xmldb://pages stream serves two variants of the same document
 *
 * a page transform reads the pages tree with the @status of the active url,
 * while a subdocument (nav, content, teaser) only needs the tree and never
 * reads @status. both run in the same request, nested inside each other, so
 * the stream has to keep the two variants apart. if a raw copy loaded while a
 * subdocument runs is later served to the page transform, the page loses its
 * active page and renders without its body.
 *
 * these tests drive the real stream with a faked xmldb getter and transformer,
 * so no database is needed.
 */
class XmlDbStreamTest extends \PHPUnit\Framework\TestCase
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
    </pg:page>
</proj:pages_struct>
XML;
    // }}}

    // {{{ setUp
    protected function setUp(): void
    {
        parent::setUp();

        // every test starts from a cold cache
        XmlDbStream::resetDocuments();
    }
    // }}}
    // {{{ tearDown
    protected function tearDown(): void
    {
        XmlDbStream::resetDocuments();

        parent::tearDown();
    }
    // }}}

    // {{{ test page transform gets the active page marked
    public function testPageTransformMarksActivePage()
    {
        $stream = $this->openStream(new TransformContext("_", "en", "/t/a13.html"));

        $active = $this->activePages($stream->readAll());

        $this->assertCount(1, $active, "exactly one page must be active");
        $this->assertSame('/t/a13.html', $active[0]->getAttribute('url'));
    }
    // }}}
    // {{{ test subdocument gets a tree without status
    public function testSubdocumentGetsUnstatusedTree()
    {
        $stream = $this->openStream(new TransformContext("nav", "en", ""));

        $xml = $stream->readAll();

        $this->assertCount(0, $this->activePages($xml), "a subdocument must not see an active page");
        $this->assertStringNotContainsString('status="active"', $xml);
    }
    // }}}
    // {{{ test cold cache: page then subdocument
    public function testColdCachePageThenSubdocument()
    {
        // the page loads the tree first, with status
        $pageXml = $this->openStream(new TransformContext("_", "en", "/t/a13.html"))->readAll();
        $this->assertCount(1, $this->activePages($pageXml));

        // the subdocument that runs while the page is being rendered gets the
        // raw tree, not the statused copy the page loaded
        $navXml = $this->openStream(new TransformContext("nav", "en", ""))->readAll();
        $this->assertCount(0, $this->activePages($navXml));
    }
    // }}}
    // {{{ test warm cache: subdocument then page (the regression)
    public function testWarmCacheSubdocumentThenPage()
    {
        // the subdocument loads the tree first. this is the order that used to
        // poison the page: the raw copy was cached and served to the page.
        $navXml = $this->openStream(new TransformContext("nav", "en", ""))->readAll();
        $this->assertCount(0, $this->activePages($navXml));

        // the page must still get its own statused copy from the same cache
        $pageXml = $this->openStream(new TransformContext("_", "en", "/t/a13.html"))->readAll();
        $active = $this->activePages($pageXml);
        $this->assertCount(1, $active, "the page must not receive the subdocument's raw tree");
        $this->assertSame('/t/a13.html', $active[0]->getAttribute('url'));
    }
    // }}}
    // {{{ test status is per url
    public function testStatusIsPerUrl()
    {
        $a13 = $this->activePages(
            $this->openStream(new TransformContext("_", "en", "/t/a13.html"))->readAll()
        );
        $a14 = $this->activePages(
            $this->openStream(new TransformContext("_", "en", "/t/a14.html"))->readAll()
        );

        $this->assertSame('/t/a13.html', $a13[0]->getAttribute('url'));
        $this->assertSame('/t/a14.html', $a14[0]->getAttribute('url'));
    }
    // }}}
    // {{{ test page reloads correct variant after a subdocument
    public function testPageVariantSurvivesNestedTransform()
    {
        // page starts
        $pageStart = new TransformContext("_", "en", "/t/a13.html");
        $this->assertCount(1, $this->activePages($this->openStream($pageStart)->readAll()));

        // a nested subdocument runs and would have poisoned a shared cache
        $this->openStream(new TransformContext("nav", "en", ""))->readAll();

        // the page reads the tree again (a second xmldb://pages load)
        $again = $this->activePages($this->openStream(new TransformContext("_", "en", "/t/a13.html"))->readAll());
        $this->assertCount(1, $again);
        $this->assertSame('/t/a13.html', $again[0]->getAttribute('url'));
    }
    // }}}

    // {{{ test a cache hit registers the used document again
    public function testCacheHitRegistersUsedDocument()
    {
        $getter = $this->makeRecordingGetter($this->pagesXml);
        $transformer = $this->makeRecordingTransformer();

        $stream = $this->openStreamWith($getter, $transformer, new TransformContext("_", "en", "/t/a13.html"));
        $stream->readAll();

        $this->assertCount(1, $transformer->usedDocuments, "the first load registers the document");
        $this->assertSame([1], $transformer->usedDocuments);

        // a second open of the same document must not load it again, but it
        // still registers the dependency so the transform cache knows about it
        $stream2 = $this->openStreamWith($getter, $transformer, new TransformContext("_", "en", "/t/a13.html"));
        $stream2->readAll();

        $this->assertSame([1, 1], $transformer->usedDocuments, "a cache hit still registers the dependency");
        $this->assertSame(1, $getter->loadCount, "the document must not be loaded twice");
    }
    // }}}
    // {{{ test the status and raw variants are cached separately
    public function testStatusAndRawVariantsAreCachedSeparately()
    {
        $getter = $this->makeRecordingGetter($this->pagesXml);
        $transformer = $this->makeRecordingTransformer();

        // the page transform loads the statused variant
        $pageStream = $this->openStreamWith($getter, $transformer, new TransformContext("_", "en", "/t/a13.html"));
        $pageXml = $pageStream->readAll();
        $this->assertCount(1, $this->activePages($pageXml));

        // the subdocument loads the raw variant, which is a different cache key
        $navStream = $this->openStreamWith($getter, $transformer, new TransformContext("nav", "en", ""));
        $navXml = $navStream->readAll();
        $this->assertCount(0, $this->activePages($navXml));

        // both variants were loaded once each, not served from each other
        $this->assertSame(2, $getter->loadCount, "each variant is loaded once");
    }
    // }}}
    // {{{ test a different xpath is cached separately
    public function testDifferentXpathIsCachedSeparately()
    {
        $getter = $this->makeRecordingGetter($this->pagesXml);
        $transformer = $this->makeRecordingTransformer();

        // whole document
        $whole = $this->openStreamWith($getter, $transformer, new TransformContext("_", "en", "/t/a13.html"), "xmldb://pages");
        $whole->readAll();

        // partial load through an xpath is a different cache key
        $partial = $this->openStreamWith($getter, $transformer, new TransformContext("_", "en", "/t/a13.html"), "xmldb://pages//pg:page");
        $partial->readAll();

        $this->assertSame(2, $getter->loadCount, "a partial load is cached separately from the whole document");
    }
    // }}}
    // {{{ test a non pages document is served without status
    public function testNonPagesDocumentIsServed()
    {
        $xml = '<settings xmlns:proj="http://cms.depagecms.net/ns/project"><proj:language shortname="en"/></settings>';
        $getter = $this->makeRecordingGetter($xml, "settings");
        $transformer = $this->makeRecordingTransformer();

        $stream = $this->openStreamWith($getter, $transformer, new TransformContext("_", "en", "/"), "xmldb://settings");
        $out = $stream->readAll();

        $this->assertStringContainsString("<settings", $out);
        $this->assertStringNotContainsString("status=", $out, "a non pages document never carries status");
    }
    // }}}
    // {{{ test a missing document fails the open
    public function testMissingDocumentFailsOpen()
    {
        $getter = $this->makeRecordingGetter($this->pagesXml);
        $transformer = $this->makeRecordingTransformer();

        $stream = $this->openStreamWith($getter, $transformer, new TransformContext("_", "en", "/"), "xmldb://does-not-exist");

        $this->assertFalse($stream, "a document that does not exist must fail the open");
    }
    // }}}
    // {{{ test the fallback uses the transformer state without a context
    public function testFallbackUsesTransformerStateWithoutContext()
    {
        $getter = $this->makeRecordingGetter($this->pagesXml);
        $transformer = $this->makeRecordingTransformer();
        $transformer->currentSubtype = "";
        $transformer->currentPath = "/t/a13.html";

        // no funcClass is registered, so the stream falls back to the
        // transformer's state to decide the variant
        $stream = $this->makeStreamWithoutContext($getter, $transformer);
        $openedPath = null;
        $ok = $stream->stream_open("xmldb://pages", "r", 0, $openedPath);

        $this->assertTrue($ok);
        $this->assertCount(1, $this->activePages($stream->readAll()), "the fallback must mark the active page");
    }
    // }}}

    // {{{ openStreamWith()
    /**
     * opens an xmldb url through the real stream with the given getter and
     * transformer, without a pushed context
     *
     * @param object $getter
     * @param object $transformer
     * @param \Depage\Transformer\TransformContext|null $context
     * @param string $url
     *
     * @return object|false  the stream, or false when the open failed
     */
    protected function openStreamWith($getter, $transformer, $context = null, $url = "xmldb://pages")
    {
        $parameters = ["xmldb" => $getter, "transformer" => $transformer];
        if ($context !== null) {
            $funcClass = new XsltFunctions($transformer, null);
            $funcClass->pushContext($context);
            $parameters["funcClass"] = $funcClass;
        }

        XmlDbStream::registerStream("xmldb", $parameters);

        $stream = $this->makeStream();
        $openedPath = null;
        $ok = $stream->stream_open($url, "r", 0, $openedPath);

        return $ok ? $stream : false;
    }
    // }}}
    // {{{ makeStreamWithoutContext()
    protected function makeStreamWithoutContext($getter, $transformer)
    {
        XmlDbStream::registerStream("xmldb", ["xmldb" => $getter, "transformer" => $transformer]);

        return $this->makeStream();
    }
    // }}}
    // {{{ makeRecordingGetter()
    /**
     * builds an xmldb getter that records how often it loaded a document
     *
     * @param string $xml
     * @param string $name
     *
     * @return object
     */
    protected function makeRecordingGetter($xml, $name = 'pages')
    {
        return new class($xml, $name) {
            public $loadCount = 0;
            private $xml;
            private $name;
            public function __construct($xml, $name)
            {
                $this->xml = $xml;
                $this->name = $name;
            }
            public function docExists($name)
            {
                return $name === $this->name ? 1 : false;
            }
            public function getDocXml($name)
            {
                if ($name !== $this->name) {
                    return false;
                }
                $this->loadCount++;
                $doc = new \DOMDocument();
                $doc->loadXML($this->xml);

                return $doc;
            }
            public function getDocXmlXpath($name, $xpath)
            {
                return $this->getDocXml($name);
            }
        };
    }
    // }}}
    // {{{ makeRecordingTransformer()
    /**
     * builds a transformer fake that records the used documents
     *
     * @return object
     */
    protected function makeRecordingTransformer()
    {
        return new class() {
            public $routeHtmlThroughPhp = false;
            public $currentSubtype = "";
            public $currentPath = "";
            public $usedDocuments = [];
            public function addToUsedDocuments(...$docIds)
            {
                foreach ($docIds as $docId) {
                    $this->usedDocuments[] = $docId;
                }
            }
        };
    }
    // }}}
    // {{{ openStream()
    /**
     * opens xmldb://pages through the real stream with the given context
     *
     * @param TransformContext $context
     *
     * @return object  a small reader exposing readAll()
     */
    protected function openStream(TransformContext $context)
    {
        $getter = $this->makeXmlGetter($this->pagesXml);
        $transformer = $this->makeTransformer();
        $funcClass = new XsltFunctions($transformer, null);
        $funcClass->pushContext($context);

        XmlDbStream::registerStream("xmldb", [
            "xmldb" => $getter,
            "transformer" => $transformer,
            "funcClass" => $funcClass,
        ]);

        $stream = $this->makeStream();
        $openedPath = null;
        $ok = $stream->stream_open("xmldb://pages", "r", 0, $openedPath);

        $this->assertTrue($ok, "xmldb://pages must open");

        return $stream;
    }
    // }}}
    // {{{ makeStream()
    protected function makeStream()
    {
        return new class() extends XmlDbStream {
            public function readAll()
            {
                $out = "";
                while (!$this->stream_eof()) {
                    $out .= $this->stream_read(8192);
                }

                return $out;
            }
        };
    }
    // }}}
    // {{{ makeXmlGetter()
    protected function makeXmlGetter($pagesXml)
    {
        return new class($pagesXml) {
            private $pagesXml;
            public function __construct($pagesXml)
            {
                $this->pagesXml = $pagesXml;
            }
            public function docExists($name)
            {
                return $name === 'pages' ? 1 : false;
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
        };
    }
    // }}}
    // {{{ makeTransformer()
    protected function makeTransformer()
    {
        return new class() {
            public $routeHtmlThroughPhp = false;
            public $currentSubtype = "";
            public $currentPath = "";
            public function addToUsedDocuments(...$docIds)
            {
                // dependencies are irrelevant for these tests
            }
        };
    }
    // }}}
    // {{{ activePages()
    protected function activePages($xml)
    {
        $doc = new \DOMDocument();
        $doc->loadXML($xml);

        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace("pg", "http://cms.depagecms.net/ns/page");

        $nodes = $xpath->query("//pg:*[@status='active']");
        $result = [];
        foreach ($nodes as $node) {
            $result[] = $node;
        }

        return $result;
    }
    // }}}
}
