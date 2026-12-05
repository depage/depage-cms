<?php

namespace Depage\Redirector\Tests;

use PHPUnit\Framework\TestCase;
use Depage\Redirector\Redirector;
use Depage\Redirector\Result;

/**
 * Tests for the redirector class.
 **/
class RedirectorTest extends TestCase
{
    protected Redirector $redirector;

    // {{{ setUp()
    protected function setUp(): void
    {
        $this->redirector = new Redirector();

        $this->redirector
            ->setBaseUrl("http://domain.com")
            ->setLanguages(["en", "de", "fr"])
            ->setPages([
                "/home.html",
                "/contact.html",
                "/contact/imprint.html",
                "/sub1/sub2/sub3/content.html",
                "/sub1/sub2/sub3/content2.html",
            ])
            ->setAliases([
                "/office.html" => "/contact.html",
            ]);
    }
    // }}}

    // {{{ testSetBaseUrlParsesParts()
    public function testSetBaseUrlParsesParts()
    {
        $redirector = (new Redirector())->setBaseUrl("https://example.com:8443/cms");

        $this->assertSame("/cms/", $redirector->getBasePath());
    }
    // }}}
    // {{{ testSetBaseUrlAddsTrailingSlash()
    public function testSetBaseUrlAddsTrailingSlash()
    {
        $this->assertSame("/", (new Redirector())->setBaseUrl("http://example.com")->getBasePath());
        $this->assertSame("/cms/", (new Redirector())->setBaseUrl("http://example.com/cms")->getBasePath());
    }
    // }}}
    // {{{ testSetBaseUrlIsFluent()
    public function testSetBaseUrlIsFluent()
    {
        $redirector = new Redirector();

        $this->assertSame($redirector, $redirector->setBaseUrl("http://example.com"));
    }
    // }}}

    // {{{ testGetLanguageByBrowserMatches()
    public function testGetLanguageByBrowserMatches()
    {
        $this->assertSame("de", $this->redirector->getLanguageByBrowser("de-DE,de;q=0.9,en;q=0.8"));
    }
    // }}}
    // {{{ testGetLanguageByBrowserFallsBackToFirst()
    public function testGetLanguageByBrowserFallsBackToFirst()
    {
        // an empty accept string falls back to the first configured language
        $this->assertSame("en", $this->redirector->getLanguageByBrowser(""));

        // a non empty one is scanned for a match and the last match wins,
        // because the loop does not break on the fallback
        $this->assertSame("fr", $this->redirector->getLanguageByBrowser("fr-FR,es;q=0.9"));
    }
    // }}}
    // {{{ testGetLanguageByBrowserEmptyAcceptString()
    public function testGetLanguageByBrowserEmptyAcceptString()
    {
        $this->assertSame("en", $this->redirector->getLanguageByBrowser(""));
    }
    // }}}

    // {{{ testGetAlternativePageExact()
    public function testGetAlternativePageExact()
    {
        $result = $this->redirector->getAlternativePage("home.html");

        $this->assertSame("/home.html", (string) $result);
    }
    // }}}
    // {{{ testGetAlternativePageIsCaseInsensitive()
    public function testGetAlternativePageIsCaseInsensitive()
    {
        $this->assertSame("/home.html", (string) $this->redirector->getAlternativePage("HOME.HTML"));
    }
    // }}}
    // {{{ testGetAlternativePageFallsBackToIndex()
    public function testGetAlternativePageFallsBackToIndex()
    {
        $result = $this->redirector->getAlternativePage("does/not/exist.html");

        $this->assertSame("/home.html", (string) $result);
        $this->assertTrue($result->isFallback());
    }
    // }}}
    // {{{ testGetIndexPage()
    public function testGetIndexPage()
    {
        $result = $this->redirector->getIndexPage();

        $this->assertSame("/home.html", (string) $result);
        $this->assertTrue($result->isFallback());
    }
    // }}}

    // {{{ testTestAliasesMatches()
    public function testTestAliasesMatches()
    {
        $this->assertSame("./en/contact.html", $this->redirector->testAliases("/office.html"));
    }
    // }}}
    // {{{ testTestAliasesNoMatch()
    public function testTestAliasesNoMatch()
    {
        $this->assertSame("", $this->redirector->testAliases("/home.html"));
    }
    // }}}

    // {{{ testResultToString()
    public function testResultToString()
    {
        $this->assertSame("/a.html", (string) new Result("/a.html"));
    }
    // }}}
    // {{{ testResultIsFallback()
    public function testResultIsFallback()
    {
        $this->assertFalse((new Result("/a.html"))->isFallback());
        $this->assertTrue((new Result("/a.html", true))->isFallback());
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
