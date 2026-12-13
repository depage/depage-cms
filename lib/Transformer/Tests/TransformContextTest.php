<?php

namespace Depage\Transformer\Tests;

use Depage\Transformer\TransformContext;

/**
 * a transform context holds the per-invocation state of one xsl transform:
 * language, subtype, path and the link settings. a page transform and the
 * subdocuments it triggers run nested inside each other, so every transform
 * gets its own instance and nothing has to be saved and restored around a
 * nested call.
 */
class TransformContextTest extends \PHPUnit\Framework\TestCase
{
    // {{{ test the constructor sets subtype, language and path
    public function testConstructorSetsSubtypeLanguageAndPath()
    {
        $context = new TransformContext("nav", "en", "/t/a13.html");

        $this->assertSame("nav", $context->subtype);
        $this->assertSame("en", $context->lang);
        $this->assertSame("/t/a13.html", $context->currentPath);
    }
    // }}}
    // {{{ test the path defaults to empty
    public function testPathDefaultsToEmpty()
    {
        $context = new TransformContext("_", "de");

        $this->assertSame("", $context->currentPath);
    }
    // }}}
    // {{{ test the link settings default to false
    public function testLinkSettingsDefaultToFalse()
    {
        $context = new TransformContext("_", "en");

        $this->assertFalse($context->useAbsolutePaths);
        $this->assertFalse($context->useBaseUrl);
    }
    // }}}
    // {{{ test two contexts are independent
    public function testTwoContextsAreIndependent()
    {
        $page = new TransformContext("_", "en", "/page.html");
        $subdoc = new TransformContext("nav", "de", "");

        $page->useAbsolutePaths = true;
        $subdoc->lang = "fr";

        $this->assertTrue($page->useAbsolutePaths, "the page keeps its own setting");
        $this->assertFalse($subdoc->useAbsolutePaths, "the subdocument is untouched by the page");
        $this->assertSame("fr", $subdoc->lang, "the subdocument changes only itself");
        $this->assertSame("en", $page->lang, "the page keeps its own language");
    }
    // }}}
}