<?php

namespace Depage\Transformer\Tests;

use Depage\Transformer\TransformContext;
use Depage\Transformer\XsltFunctions;

/**
 * the xslt functions carry the state of the transform that is currently
 * running. a page transform and the subdocuments it pulls in run nested inside
 * each other on the same processor, so each transform pushes its own context
 * and pops it when it is done; the callbacks always read the top of the stack.
 *
 * the context stack and the url escaping are tested here without a real
 * transformer, since they are pure state.
 */
class XsltFunctionsTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makeFunctions()
    /**
     * builds an XsltFunctions with a minimal transformer fake
     *
     * @param object $transformer
     *
     * @return \Depage\Transformer\XsltFunctions
     */
    protected function makeFunctions($transformer = null)
    {
        if ($transformer === null) {
            $transformer = new class() {
                public $lang = "";
                public $currentPath = "";
                public $useAbsolutePaths = false;
                public $useBaseUrl = false;
            };
        }

        return new XsltFunctions($transformer, null);
    }
    // }}}

    // {{{ test the context stack is empty by default
    public function testContextStackIsEmptyByDefault()
    {
        $functions = $this->makeFunctions();

        // without a pushed context the fallback reads the transformer state
        $context = $functions->context();

        $this->assertInstanceOf(TransformContext::class, $context);
        $this->assertSame("_", $context->subtype);
    }
    // }}}
    // {{{ test push and context read the top of the stack
    public function testPushAndContextReadTheTopOfTheStack()
    {
        $functions = $this->makeFunctions();

        $functions->pushContext(new TransformContext("nav", "en", "/page.html"));

        $context = $functions->context();
        $this->assertSame("nav", $context->subtype);
        $this->assertSame("en", $context->lang);
        $this->assertSame("/page.html", $context->currentPath);
    }
    // }}}
    // {{{ test a nested context shadows the outer one
    public function testNestedContextShadowsTheOuterOne()
    {
        $functions = $this->makeFunctions();

        $functions->pushContext(new TransformContext("_", "en", "/page.html"));
        $functions->pushContext(new TransformContext("nav", "de", ""));

        $context = $functions->context();
        $this->assertSame("nav", $context->subtype, "the inner context is on top");
        $this->assertSame("de", $context->lang);
    }
    // }}}
    // {{{ test pop restores the outer context
    public function testPopRestoresTheOuterContext()
    {
        $functions = $this->makeFunctions();

        $functions->pushContext(new TransformContext("_", "en", "/page.html"));
        $functions->pushContext(new TransformContext("nav", "de", ""));
        $functions->popContext();

        $context = $functions->context();
        $this->assertSame("_", $context->subtype, "the outer context is back on top");
        $this->assertSame("en", $context->lang);
    }
    // }}}
    // {{{ test the outer context keeps its own values after a nested one
    public function testOuterContextKeepsItsOwnValuesAfterANestedOne()
    {
        $functions = $this->makeFunctions();

        $outer = new TransformContext("_", "en", "/page.html");
        $outer->useAbsolutePaths = true;
        $functions->pushContext($outer);

        $inner = new TransformContext("nav", "de", "");
        $inner->useAbsolutePaths = false;
        $functions->pushContext($inner);

        // the inner transform changes only itself
        $this->assertFalse($functions->context()->useAbsolutePaths);

        $functions->popContext();

        // the outer context is untouched, so nothing has to be restored
        $this->assertTrue($functions->context()->useAbsolutePaths);
    }
    // }}}
    // {{{ test the fallback context reads the transformer state
    public function testFallbackContextReadsTheTransformerState()
    {
        $transformer = new class() {
            public $lang = "fr";
            public $currentPath = "/fallback.html";
            public $useAbsolutePaths = true;
            public $useBaseUrl = false;
        };
        $functions = $this->makeFunctions($transformer);

        $context = $functions->context();

        $this->assertSame("fr", $context->lang);
        $this->assertSame("/fallback.html", $context->currentPath);
        $this->assertTrue($context->useAbsolutePaths);
    }
    // }}}
    // {{{ test urlPathEncode escapes only the dangerous characters
    public function testUrlPathEncodeEscapesOnlyTheDangerousCharacters()
    {
        $functions = $this->makeFunctions();

        $this->assertSame("a%20b", $functions->urlPathEncode("a b"));
        $this->assertSame("a%23b", $functions->urlPathEncode("a#b"));
        $this->assertSame("a%3Fb", $functions->urlPathEncode("a?b"));
        $this->assertSame("a%25b", $functions->urlPathEncode("a%b"));
    }
    // }}}
    // {{{ test urlPathEncode keeps slashes and colons
    public function testUrlPathEncodeKeepsSlashesAndColons()
    {
        $functions = $this->makeFunctions();

        // a reference like libref://folder/file.jpg stays readable
        $this->assertSame("libref://folder/file.jpg", $functions->urlPathEncode("libref://folder/file.jpg"));
    }
    // }}}
    // {{{ test urlPathEncode is a no-op on a plain value
    public function testUrlPathEncodeIsANoopOnAPlainValue()
    {
        $functions = $this->makeFunctions();

        $this->assertSame("plain-value_1", $functions->urlPathEncode("plain-value_1"));
    }
    // }}}
}