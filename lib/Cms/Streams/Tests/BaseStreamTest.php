<?php

namespace Depage\Cms\Streams\Tests;

use Depage\Cms\Streams\Base;

/**
 * the base stream keeps the read position of the serialized document and
 * answers the stream_read / stream_seek / stream_eof contract that php calls
 * for every stream wrapper. the position math is where an off-by-one hides, so
 * it is tested directly against a concrete subclass.
 */
class BaseStreamTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makeStream()
    /**
     * builds a concrete stream that serves the given data
     *
     * @param string $data
     *
     * @return \Depage\Cms\Streams\Base
     */
    protected function makeStream($data)
    {
        return new class($data) extends Base {
            public function __construct($data)
            {
                $this->data = $data;
            }
            public function stream_open($path, $mode, $options, &$opened_path)
            {
                return true;
            }
        };
    }
    // }}}

    // {{{ test read returns the data in order
    public function testReadReturnsDataInOrder()
    {
        $stream = $this->makeStream("abcdef");

        $this->assertSame("abc", $stream->stream_read(3));
        $this->assertSame("def", $stream->stream_read(3));
        $this->assertSame("", $stream->stream_read(3));
    }
    // }}}
    // {{{ test read clamps at the end
    public function testReadClampsAtEnd()
    {
        $stream = $this->makeStream("abc");

        $this->assertSame("abc", $stream->stream_read(100));
        $this->assertSame("", $stream->stream_read(1));
    }
    // }}}
    // {{{ test eof is true only at the end
    public function testEofOnlyAtEnd()
    {
        $stream = $this->makeStream("abc");

        $this->assertFalse($stream->stream_eof(), "not at the end before reading");
        $stream->stream_read(3);
        $this->assertTrue($stream->stream_eof(), "at the end after reading everything");
    }
    // }}}
    // {{{ test tell follows the position
    public function testTellFollowsPosition()
    {
        $stream = $this->makeStream("abcdef");

        $this->assertSame(0, $stream->stream_tell());
        $stream->stream_read(2);
        $this->assertSame(2, $stream->stream_tell());
        $stream->stream_read(2);
        $this->assertSame(4, $stream->stream_tell());
    }
    // }}}
    // {{{ test seek set
    public function testSeekSet()
    {
        $stream = $this->makeStream("abcdef");

        $this->assertTrue($stream->stream_seek(2, SEEK_SET));
        $this->assertSame("cd", $stream->stream_read(2));

        // seeking past the end is rejected
        $this->assertFalse($stream->stream_seek(100, SEEK_SET));
        // a negative offset is rejected
        $this->assertFalse($stream->stream_seek(-1, SEEK_SET));
    }
    // }}}
    // {{{ test seek cur
    public function testSeekCur()
    {
        $stream = $this->makeStream("abcdef");

        $this->assertTrue($stream->stream_seek(2, SEEK_CUR));
        $this->assertSame("cdef", $stream->stream_read(4));

        $this->assertTrue($stream->stream_seek(1, SEEK_CUR));
        $this->assertSame("", $stream->stream_read(1));
    }
    // }}}
    // {{{ test seek end
    public function testSeekEnd()
    {
        $stream = $this->makeStream("abcdef");

        $this->assertTrue($stream->stream_seek(-2, SEEK_END));
        $this->assertSame("ef", $stream->stream_read(2));

        $this->assertTrue($stream->stream_seek(0, SEEK_END));
        $this->assertTrue($stream->stream_eof());
    }
    // }}}
    // {{{ test write is a no-op
    public function testWriteIsNoop()
    {
        $stream = $this->makeStream("abc");

        $this->assertSame(0, $stream->stream_write("xyz"));
        $this->assertSame("abc", $this->readAll($stream));
    }
    // }}}

    // {{{ readAll()
    protected function readAll(Base $stream)
    {
        $out = "";
        while (!$stream->stream_eof()) {
            $out .= $stream->stream_read(8192);
        }

        return $out;
    }
    // }}}
}