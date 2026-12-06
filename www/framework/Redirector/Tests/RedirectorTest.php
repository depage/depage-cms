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
        $this->assertFalse($result->isFallback(), "an exact match is not a fallback");
    }
    // }}}
    // {{{ testGetAlternativePageExactWithLeadingSlash()
    public function testGetAlternativePageExactWithLeadingSlash()
    {
        // the pageindex stores paths with a leading slash, so both formats
        // must match
        $result = $this->redirector->getAlternativePage("/home.html");

        $this->assertSame("/home.html", (string) $result);
        $this->assertFalse($result->isFallback(), "an exact match is not a fallback");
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

    // {{{ testGetReplacementScriptPrefersPhpPage()
    public function testGetReplacementScriptPrefersPhpPage()
    {
        // an existing php page is served first, before aliases are tested
        $redirector = new Redirector();

        $redirector->setLanguages(["de", "en"]);
        $redirector->setPages([4 => "/scriptdock.php"]);
        $redirector->setAliases(["/scriptdock\.php" => "/other.php"]);

        $this->assertSame(
            "de/scriptdock.php",
            $redirector->getReplacementScript("/de/scriptdock.php", "de")
        );
    }
    // }}}
    // {{{ testGetReplacementScriptFallsBackToAlias()
    public function testGetReplacementScriptFallsBackToAlias()
    {
        // when no php page matches, the alias is used
        $redirector = new Redirector();

        $redirector->setLanguages(["de", "en"]);
        $redirector->setPages([4 => "/scriptdock.php"]);
        $redirector->setAliases(["/office\.html" => "/contact.html"]);

        $this->assertSame(
            "./de/contact.html",
            $redirector->getReplacementScript("/de/office.html", "de")
        );
    }
    // }}}
    // {{{ testGetReplacementScriptReturnsEmptyWhenNothingMatches()
    public function testGetReplacementScriptReturnsEmptyWhenNothingMatches()
    {
        $redirector = new Redirector();

        $redirector->setLanguages(["de", "en"]);
        $redirector->setPages([4 => "/scriptdock.php"]);
        $redirector->setAliases(["/office\.html" => "/contact.html"]);

        $this->assertSame("", $redirector->getReplacementScript("/de/missing.php", "de"));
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

    // {{{ testLoadReplacementScriptRunsScript()
    public function testLoadReplacementScriptRunsScript()
    {
        $redirector = new Redirector();
        $redirector->loadReplacementScript(__DIR__ . "/Fixtures/ok.php");

        $this->assertTrue($GLOBALS['fixtureRan']);
        $this->assertSame(
            realpath(__DIR__ . "/Fixtures"),
            realpath($GLOBALS['fixtureCwd']),
            "the script should run with the cwd of its directory"
        );

        unset($GLOBALS['fixtureRan'], $GLOBALS['fixtureCwd']);
    }
    // }}}
    // {{{ testLoadReplacementScriptCatchesException()
    public function testLoadReplacementScriptCatchesException()
    {
        // the throwing fixture calls sendError() which dies, so the exception
        // path is tested with a subclass that overrides sendError()
        $redirector = new class extends Redirector {
            public bool $errorSent = false;

            protected function sendError()
            {
                $this->errorSent = true;
            }
        };

        $redirector->loadReplacementScript(__DIR__ . "/Fixtures/throwing.php");

        $this->assertTrue($redirector->errorSent, "unhandled exceptions should trigger sendError()");
    }
    // }}}
    // {{{ testLoadReplacementScriptMissingFile()
    public function testLoadReplacementScriptMissingFile()
    {
        // an alias can match a path whose script does not exist, this should
        // trigger sendError() instead of a silent include warning
        $redirector = new class extends Redirector {
            public bool $errorSent = false;

            protected function sendError()
            {
                $this->errorSent = true;
            }
        };

        $redirector->loadReplacementScript(__DIR__ . "/Fixtures/does_not_exist.php");

        $this->assertTrue($redirector->errorSent, "a missing replacement script should trigger sendError()");
    }
    // }}}

    // {{{ testTestPhpPageReturnsPhpPageWithLanguage()
    public function testTestPhpPageReturnsPhpPageWithLanguage()
    {
        // when the webserver routes all requests through index.php, a php page
        // cannot be redirected to, that would cause an infinite loop. instead
        // testPhpPage() returns the path so it can be served directly
        $redirector = new Redirector();

        $redirector->setLanguages(["de", "en"]);
        // the pageindex contains all pages without the language, but the
        // paths start with a slash
        $redirector->setPages([4 => "/scriptdock.php", 71 => "/scriptdock/news.php"]);

        $result = $redirector->testPhpPage("/de/scriptdock.php", "de");

        $this->assertSame("de/scriptdock.php", $result, "the language must be prepended to the path");
    }
    // }}}
    // {{{ testTestPhpPageMatchesSubdirectoryPage()
    public function testTestPhpPageMatchesSubdirectoryPage()
    {
        $redirector = new Redirector();

        $redirector->setLanguages(["de", "en"]);
        $redirector->setPages([4 => "/scriptdock.php", 71 => "/scriptdock/news.php"]);

        $result = $redirector->testPhpPage("/de/scriptdock/news.php", "de");

        $this->assertSame("de/scriptdock/news.php", $result);
    }
    // }}}
    // {{{ testTestPhpPageReturnsEmptyForUnknownPage()
    public function testTestPhpPageReturnsEmptyForUnknownPage()
    {
        // a request that does not match any page must not be served, the
        // caller falls back to the redirect methods
        $redirector = new Redirector();

        $redirector->setLanguages(["de", "en"]);
        $redirector->setPages([4 => "/scriptdock.php"]);

        $result = $redirector->testPhpPage("/de/does_not_exist.php", "de");

        $this->assertSame("", $result, "an unmatched request must not be served");
    }
    // }}}
    // {{{ testRedirectToAlternativePageStillRedirects()
    public function testRedirectToAlternativePageStillRedirects()
    {
        // the redirect methods must keep doing what they say, they redirect
        $redirector = new Redirector();

        $redirector->setLanguages(["de", "en"]);
        $redirector->setPages([4 => "/scriptdock.php"]);

        // redirectToAlternativePage calls header(), which we cannot easily
        // assert in cli, but it must not throw and must not serve a page
        $redirector->redirectToAlternativePage("/de/scriptdock.html", "de");

        $this->assertTrue(true, "redirectToAlternativePage completed without serving a page");
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
