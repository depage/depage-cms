<?php

namespace Depage\Cms\Streams\Tests;

use Depage\Cms\Streams\Fileinfo;

/**
 * the fileinfo:// stream exposes the file info of a library reference as an xml
 * document, so templates can read it with document('fileinfo://…') instead of
 * calling dp:fileinfo(). the url carries the reference after a fixed "ref/"
 * marker, so the reference is always the whole remaining path and never has to
 * be parsed for delimiters. it may therefore contain slashes and, as in
 * 'libref://folder/file.jpg', a scheme of its own.
 *
 * the stream is driven with a faked funcClass, so no transformer or database
 * is needed.
 */
class FileinfoStreamTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makeStream()
    /**
     * opens a fileinfo:// url through the real stream
     *
     * @param string $url
     * @param object $funcClass
     *
     * @return \Depage\Cms\Streams\Fileinfo
     */
    protected function openStream($url, $funcClass)
    {
        Fileinfo::registerStream("fileinfo", ["funcClass" => $funcClass]);

        $stream = $this->makeStream();
        $openedPath = null;
        $ok = $stream->stream_open($url, "r", 0, $openedPath);

        return [$ok, $stream];
    }
    // }}}
    // {{{ makeStream()
    protected function makeStream()
    {
        return new class() extends Fileinfo {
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
     * a fixed file info document
     *
     * @param \DOMDocument $doc
     *
     * @return object
     */
    protected function makeFuncClass($doc)
    {
        return new class($doc) {
            public $calls = [];
            private $doc;
            public function __construct($doc)
            {
                $this->doc = $doc;
            }
            public function fileinfo($path)
            {
                $this->calls[] = $path;

                return $this->doc;
            }
        };
    }
    // }}}
    // {{{ makeDoc()
    protected function makeDoc($xml = '<file exists="true"><filename>x.jpg</filename></file>')
    {
        $doc = new \DOMDocument();
        $doc->loadXML($xml);

        return $doc;
    }
    // }}}

    // {{{ test the ref marker is stripped and the path is passed on
    public function testRefMarkerIsStrippedAndPathPassedOn()
    {
        $funcClass = $this->makeFuncClass($this->makeDoc());
        $this->openStream("fileinfo://ref/libref://folder/file.jpg", $funcClass);

        $this->assertCount(1, $funcClass->calls);
        $this->assertSame("libref://folder/file.jpg", $funcClass->calls[0]);
    }
    // }}}
    // {{{ test the reference may contain slashes
    public function testReferenceMayContainSlashes()
    {
        $funcClass = $this->makeFuncClass($this->makeDoc());
        $this->openStream("fileinfo://ref/libref://a/b/c/d.jpg", $funcClass);

        $this->assertSame("libref://a/b/c/d.jpg", $funcClass->calls[0]);
    }
    // }}}
    // {{{ test an empty reference answers with exists=false
    public function testEmptyReferenceAnswersWithExistsFalse()
    {
        $funcClass = $this->makeFuncClass($this->makeDoc());
        [$ok, $stream] = $this->openStream("fileinfo://ref/", $funcClass);

        $this->assertTrue($ok);
        $this->assertCount(0, $funcClass->calls, "an empty reference must not reach the funcClass");
        $this->assertStringContainsString('exists="false"', $stream->readAll());
    }
    // }}}
    // {{{ test the empty marker answers with exists=false
    public function testEmptyMarkerAnswersWithExistsFalse()
    {
        $funcClass = $this->makeFuncClass($this->makeDoc());
        [$ok, $stream] = $this->openStream("fileinfo://ref/empty", $funcClass);

        $this->assertTrue($ok);
        $this->assertCount(0, $funcClass->calls);
        $this->assertStringContainsString('exists="false"', $stream->readAll());
    }
    // }}}
    // {{{ test the file info document is served
    public function testFileInfoDocumentIsServed()
    {
        $funcClass = $this->makeFuncClass($this->makeDoc('<file exists="true"><filename>pic.jpg</filename></file>'));
        [$ok, $stream] = $this->openStream("fileinfo://ref/libref://folder/pic.jpg", $funcClass);

        $this->assertTrue($ok);
        $this->assertStringContainsString("<filename>pic.jpg</filename>", $stream->readAll());
    }
    // }}}
}