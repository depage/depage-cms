<?php

namespace Depage\Cms\Streams\Tests;

use Depage\Cms\Streams\Libref;

/**
 * the libref:// stream resolves a library reference to its path and wraps it
 * in a <return> element. the whole path is the reference, so it is handed to
 * the funcClass unchanged.
 *
 * the stream is driven with a faked funcClass, so no transformer or database
 * is needed.
 */
class LibrefStreamTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makeStream()
    /**
     * opens a libref:// url through the real stream
     *
     * @param string $url
     * @param object $funcClass
     *
     * @return \Depage\Cms\Streams\Libref
     */
    protected function openStream($url, $funcClass)
    {
        Libref::registerStream("libref", ["funcClass" => $funcClass]);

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
        return new class() extends Libref {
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
     * builds a funcClass that records the path it was called with and returns
     * a fixed reference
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
            public function getLibRef($path)
            {
                $this->calls[] = $path;

                return $this->ref;
            }
        };
    }
    // }}}

    // {{{ test the path is handed to the funcClass unchanged
    public function testPathIsHandedUnchanged()
    {
        $funcClass = $this->makeFuncClass("/lib/folder/file.jpg");
        $this->openStream("libref://folder/file.jpg", $funcClass);

        $this->assertCount(1, $funcClass->calls);
        $this->assertSame("libref://folder/file.jpg", $funcClass->calls[0]);
    }
    // }}}
    // {{{ test the result is wrapped and escaped
    public function testResultIsWrappedAndEscaped()
    {
        $funcClass = $this->makeFuncClass('<a href="x">&y</a>');
        $stream = $this->openStream("libref://folder/file.jpg", $funcClass);

        $xml = $stream->readAll();

        $this->assertStringStartsWith("<return>", $xml);
        $this->assertStringEndsWith("</return>", $xml);
        $this->assertStringNotContainsString("<a href", $xml, "the reference must be escaped");
        $this->assertStringContainsString("&lt;a href", $xml);
    }
    // }}}
    // {{{ test a plain reference is returned verbatim
    public function testPlainReferenceReturnedVerbatim()
    {
        $funcClass = $this->makeFuncClass("/lib/folder/file.jpg");
        $stream = $this->openStream("libref://folder/file.jpg", $funcClass);

        $this->assertSame("<return>/lib/folder/file.jpg</return>", $stream->readAll());
    }
    // }}}
}