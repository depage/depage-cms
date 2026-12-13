<?php

namespace Depage\Cms\Streams\Tests;

use Depage\Cms\Streams\Pageref;

/**
 * the pageref:// stream resolves a page reference to a url and wraps it in a
 * <return> element. the url carries the page id as the host and an optional
 * language and absolute flag as path segments; the language is resolved from
 * the running transform's context when the url does not name one, so a nested
 * subdocument keeps its own language instead of the transformer's last one.
 *
 * the stream is driven with a faked funcClass, so no transformer or database
 * is needed.
 */
class PagerefStreamTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makeStream()
    /**
     * opens a pageref:// url through the real stream
     *
     * @param string $url
     * @param object $funcClass
     *
     * @return \Depage\Cms\Streams\Pageref
     */
    protected function openStream($url, $funcClass)
    {
        Pageref::registerStream("pageref", ["funcClass" => $funcClass]);

        $stream = $this->makeStream();
        $openedPath = null;
        $ok = $stream->stream_open($url, "r", 0, $openedPath);

        $this->assertTrue($ok, "the stream must open");

        return $stream;
    }
    // }}}
    // {{{ makeStream()
    protected function makeStream()
    {
        return new class() extends Pageref {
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
    // {{{ makeFuncClass()
    /**
     * builds a funcClass that records the arguments it was called with and
     * returns a fixed reference
     *
     * @param string $ref
     *
     * @return object
     */
    protected function makeFuncClass($ref)
    {
        return new class($ref) {
            public $calls = [];
            private $ref;
            public function __construct($ref)
            {
                $this->ref = $ref;
            }
            public function getPageRef($pageId, $lang = null, $absolute = false)
            {
                $this->calls[] = ["pageId" => $pageId, "lang" => $lang, "absolute" => $absolute];

                return $this->ref;
            }
        };
    }
    // }}}

    // {{{ test page id is taken from the host
    public function testPageIdIsTakenFromHost()
    {
        $funcClass = $this->makeFuncClass("/target.html");
        $this->openStream("pageref://42", $funcClass);

        $this->assertCount(1, $funcClass->calls);
        $this->assertSame("42", $funcClass->calls[0]["pageId"]);
    }
    // }}}
    // {{{ test language from the first path segment
    public function testLanguageFromFirstPathSegment()
    {
        $funcClass = $this->makeFuncClass("/target.html");
        $this->openStream("pageref://42/en", $funcClass);

        $this->assertSame("en", $funcClass->calls[0]["lang"]);
    }
    // }}}
    // {{{ test empty language segment falls back to null
    public function testEmptyLanguageSegmentFallsBackToNull()
    {
        $funcClass = $this->makeFuncClass("/target.html");
        $this->openStream("pageref://42/", $funcClass);

        // an empty segment is not a language, so the context decides
        $this->assertNull($funcClass->calls[0]["lang"]);
    }
    // }}}
    // {{{ test absolute flag from the second path segment
    public function testAbsoluteFlagFromSecondPathSegment()
    {
        $funcClass = $this->makeFuncClass("/target.html");
        $this->openStream("pageref://42/en/absolute", $funcClass);

        $this->assertSame("absolute", $funcClass->calls[0]["absolute"]);
    }
    // }}}
    // {{{ test missing absolute segment is an empty string
    public function testMissingAbsoluteSegmentIsEmptyString()
    {
        $funcClass = $this->makeFuncClass("/target.html");
        $this->openStream("pageref://42/en", $funcClass);

        $this->assertSame("", $funcClass->calls[0]["absolute"]);
    }
    // }}}
    // {{{ test the result is wrapped and escaped
    public function testResultIsWrappedAndEscaped()
    {
        $funcClass = $this->makeFuncClass('<a href="x">&y</a>');
        $stream = $this->openStream("pageref://42", $funcClass);

        $xml = $stream->readAll();

        $this->assertStringStartsWith("<return>", $xml);
        $this->assertStringEndsWith("</return>", $xml);
        $this->assertStringNotContainsString("<a href", $xml, "the reference must be escaped");
        $this->assertStringContainsString("&lt;a href", $xml);
    }
    // }}}
    // {{{ test the reference is returned verbatim when plain
    public function testPlainReferenceReturnedVerbatim()
    {
        $funcClass = $this->makeFuncClass("/some/page.html");
        $stream = $this->openStream("pageref://42/en", $funcClass);

        $this->assertSame("<return>/some/page.html</return>", $stream->readAll());
    }
    // }}}
}