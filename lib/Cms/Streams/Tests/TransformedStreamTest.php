<?php

namespace Depage\Cms\Streams\Tests;

use Depage\Cms\Streams\Transformed;

/**
 * the transformed:// stream exposes a transformed subdocument as an xml
 * document, so templates can read it with document('transformed://…') instead
 * of calling dp:transformDoc(). the url carries every argument that influences
 * the result — docId, language and subtype — because document() caches per url
 * for the whole transform run.
 *
 * the stream is driven with a faked transformer, so no transformer, database
 * or stylesheet is needed.
 */
class TransformedStreamTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makeStream()
    /**
     * opens a transformed:// url through the real stream
     *
     * @param string $url
     * @param object $transformer
     *
     * @return \Depage\Cms\Streams\Transformed
     */
    protected function openStream($url, $transformer)
    {
        Transformed::registerStream("transformed", ["transformer" => $transformer]);

        $stream = $this->makeStream();
        $openedPath = null;
        $ok = $stream->stream_open($url, "r", 0, $openedPath);

        return [$ok, $stream];
    }
    // }}}
    // {{{ makeStream()
    protected function makeStream()
    {
        return new class() extends Transformed {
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
    // {{{ makeTransformer()
    /**
     * builds a transformer fake that records the transformSubdoc call and
     * returns a fixed document
     *
     * @param \DOMDocument|null $doc
     *
     * @return object
     */
    protected function makeTransformer($doc = null)
    {
        return new class($doc) {
            public $calls = [];
            public $traces = [];
            private $doc;
            public function __construct($doc)
            {
                $this->doc = $doc;
            }
            public function transformSubdoc($docId, $lang, $subtype)
            {
                $this->calls[] = ["docId" => $docId, "lang" => $lang, "subtype" => $subtype];

                return $this->doc;
            }
            public function traceStream($message)
            {
                $this->traces[] = $message;
            }
        };
    }
    // }}}
    // {{{ makeDoc()
    protected function makeDoc($xml = "<document><node/></document>")
    {
        $doc = new \DOMDocument();
        $doc->loadXML($xml);

        return $doc;
    }
    // }}}

    // {{{ test the url parts are passed to transformSubdoc
    public function testUrlPartsPassedToTransformSubdoc()
    {
        $transformer = $this->makeTransformer($this->makeDoc());
        $this->openStream("transformed://doc/42/en/nav", $transformer);

        $this->assertCount(1, $transformer->calls);
        $this->assertSame("42", $transformer->calls[0]["docId"]);
        $this->assertSame("en", $transformer->calls[0]["lang"]);
        $this->assertSame("nav", $transformer->calls[0]["subtype"]);
    }
    // }}}
    // {{{ test the doc marker is the host and is stripped from the path
    public function testDocMarkerIsStripped()
    {
        $transformer = $this->makeTransformer($this->makeDoc());
        $this->openStream("transformed://doc/pages/en/nav", $transformer);

        $this->assertSame("pages", $transformer->calls[0]["docId"]);
    }
    // }}}
    // {{{ test the doc marker is required for the docId to be the first segment
    public function testWithoutDocMarkerTheHostIsDiscarded()
    {
        // the xsl always emits the doc/ marker (transformed://doc/<docId>/…),
        // so the host is the marker and the docId is the first path segment.
        // without the marker the host would be taken as the docId, which is
        // not a url the xsl ever produces.
        $transformer = $this->makeTransformer($this->makeDoc());
        $this->openStream("transformed://pages/en/nav", $transformer);

        // the host "pages" is discarded and the first path segment becomes
        // the docId
        $this->assertSame("en", $transformer->calls[0]["docId"]);
    }
    // }}}
    // {{{ test the none marker becomes an empty language
    public function testNoneMarkerBecomesEmptyLanguage()
    {
        $transformer = $this->makeTransformer($this->makeDoc());
        $this->openStream("transformed://doc/42/none/nav", $transformer);

        $this->assertSame("", $transformer->calls[0]["lang"]);
    }
    // }}}
    // {{{ test the none marker becomes an empty subtype
    public function testNoneMarkerBecomesEmptySubtype()
    {
        $transformer = $this->makeTransformer($this->makeDoc());
        $this->openStream("transformed://doc/42/en/none", $transformer);

        $this->assertSame("", $transformer->calls[0]["subtype"]);
    }
    // }}}
    // {{{ test an empty docId answers with an empty document
    public function testEmptyDocIdAnswersWithEmptyDocument()
    {
        $transformer = $this->makeTransformer($this->makeDoc());
        [$ok, $stream] = $this->openStream("transformed://doc/empty/en/nav", $transformer);

        $this->assertTrue($ok);
        $this->assertCount(0, $transformer->calls, "an empty docId must not reach transformSubdoc");
        $this->assertStringContainsString("<document", $stream->readAll());
    }
    // }}}
    // {{{ test the transformed document is served
    public function testTransformedDocumentIsServed()
    {
        $transformer = $this->makeTransformer($this->makeDoc("<document><node>hi</node></document>"));
        [$ok, $stream] = $this->openStream("transformed://doc/42/en/nav", $transformer);

        $this->assertTrue($ok);
        $this->assertStringContainsString("<node>hi</node>", $stream->readAll());
    }
    // }}}
    // {{{ test a failed transform fails the open
    public function testFailedTransformFailsOpen()
    {
        $transformer = $this->makeTransformer(null);
        [$ok, $stream] = $this->openStream("transformed://doc/42/en/nav", $transformer);

        $this->assertFalse($ok, "a transform that returns no document must fail the open");
    }
    // }}}
    // {{{ test the url is traced
    public function testUrlIsTraced()
    {
        $transformer = $this->makeTransformer($this->makeDoc());
        $this->openStream("transformed://doc/42/en/nav", $transformer);

        $this->assertCount(1, $transformer->traces);
        $this->assertStringContainsString("docId='42'", $transformer->traces[0]);
    }
    // }}}
}