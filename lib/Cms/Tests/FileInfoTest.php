<?php

namespace Depage\Cms\Tests;

use Depage\Cms\FileInfo;

/**
 * the file info is the record of one stored file. init() derives the
 * extension, the full name and the libid / libref from the raw fields, and
 * toXml() renders the record as the <file> element that the templates read
 * through the fileinfo:// stream.
 */
class FileInfoTest extends \PHPUnit\Framework\TestCase
{
    // {{{ test init derives ext and fullname
    public function testInitDerivesExtAndFullname()
    {
        $info = new FileInfo();
        $info->id = 42;
        $info->hash = "abc123";
        $info->filename = "photo.jpg";

        $info->init("folder/");

        $this->assertSame("jpg", $info->ext);
        $this->assertSame("folder/photo.jpg", $info->fullname);
    }
    // }}}
    // {{{ test init builds libid and libref
    public function testInitBuildsLibidAndLibref()
    {
        $info = new FileInfo();
        $info->id = 42;
        $info->hash = "abc123";
        $info->filename = "photo.jpg";

        $info->init("folder/");

        $this->assertSame("libid://42/abc123", $info->libid);
        $this->assertSame("libref://folder/photo.jpg", $info->libref);
    }
    // }}}
    // {{{ test init converts a string lastmod to a date
    public function testInitConvertsStringLastmodToDate()
    {
        $info = new FileInfo();
        $info->lastmod = "2024-01-15 10:30:00";

        $info->init("");

        $this->assertInstanceOf(\DateTime::class, $info->lastmod);
        $this->assertSame("2024-01-15 10:30:00", $info->lastmod->format("Y-m-d H:i:s"));
    }
    // }}}
    // {{{ test init leaves a date lastmod untouched
    public function testInitLeavesDateLastmodUntouched()
    {
        $date = new \DateTime("2024-01-15 10:30:00");
        $info = new FileInfo();
        $info->lastmod = $date;

        $info->init("");

        $this->assertSame($date, $info->lastmod);
    }
    // }}}
    // {{{ test init leaves a null filename alone
    public function testInitLeavesNullFilenameAlone()
    {
        $info = new FileInfo();
        $info->filename = null;

        $info->init("folder/");

        $this->assertSame("", $info->ext);
        $this->assertSame("", $info->fullname);
    }
    // }}}
    // {{{ test toXml renders the file element
    public function testToXmlRendersTheFileElement()
    {
        $info = new FileInfo();
        $info->id = 42;
        $info->hash = "abc123";
        $info->filename = "photo.jpg";
        $info->mime = "image/jpeg";
        $info->filesize = 12345;
        $info->lastmod = new \DateTime("2024-01-15 10:30:00");

        $info->init("folder/");

        $doc = $info->toXml();
        $node = $doc->documentElement;

        $this->assertSame("file", $node->nodeName);
        $this->assertSame("true", $node->getAttribute("exists"));
        $this->assertSame("photo.jpg", $node->getAttribute("name"));
        $this->assertSame("jpg", $node->getAttribute("extension"));
        $this->assertSame("lib/folder/photo.jpg", $node->getAttribute("fullpath"));
        $this->assertSame("1", $node->getAttribute("isImage"));
        $this->assertSame("", $node->getAttribute("isAudio"));
        $this->assertSame("1705314600", $node->getAttribute("filemtime"));
    }
    // }}}
    // {{{ test toXml marks an audio file
    public function testToXmlMarksAnAudioFile()
    {
        $info = new FileInfo();
        $info->mime = "audio/mpeg";
        $info->init("");

        $node = $info->toXml()->documentElement;

        $this->assertSame("", $node->getAttribute("isImage"));
        $this->assertSame("1", $node->getAttribute("isAudio"));
        $this->assertSame("", $node->getAttribute("isVideo"));
    }
    // }}}
    // {{{ test toXml renders an empty timestamp when lastmod is not a date
    public function testToXmlRendersEmptyTimestampWhenLastmodIsNotADate()
    {
        $info = new FileInfo();
        // lastmod is only converted to a DateTime by init(); a record that
        // never went through init() keeps the raw value, and toXml() must not
        // end the transform over it
        $info->lastmod = "not-a-date";

        $node = $info->toXml()->documentElement;

        $this->assertSame("", $node->getAttribute("filemtime"));
        $this->assertSame("", $node->getAttribute("date"));
    }
    // }}}
    // {{{ test toXml defaults duration and aspect ratio
    public function testToXmlDefaultsDurationAndAspectRatio()
    {
        $info = new FileInfo();
        $info->init("");

        $node = $info->toXml()->documentElement;

        $this->assertSame("-1.00000", $node->getAttribute("duration"));
        $this->assertSame("-1.00000", $node->getAttribute("displayAspectRatio"));
    }
    // }}}
}