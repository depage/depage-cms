<?php

namespace Depage\Cms\XmlDocTypes\Traits\Tests;

use Depage\Cms\XmlDocTypes\Traits\MultipleLanguages;

/**
 * the multiple languages trait keeps the language variants of a node in sync
 * with the languages configured in the project settings. updateLangNodes()
 * reorders the lang nodes to the configured order and creates the missing
 * languages by cloning an existing variant, so a page that gains a language
 * gets a copy of every field instead of an empty one.
 *
 * the method is static and works on a plain dom tree, so it is tested
 * directly without a database or a project.
 */
class MultipleLanguagesTest extends \PHPUnit\Framework\TestCase
{
    use MultipleLanguages;

    // {{{ makeDoc()
    /**
     * builds a document with a single node that carries one lang variant per
     * language
     *
     * @param array $langs
     *
     * @return \DOMDocument
     */
    protected function makeDoc(array $langs)
    {
        $doc = new \DOMDocument();
        $doc->loadXML("<page><title lang=\"\"/></page>");

        $title = $doc->getElementsByTagName("title")->item(0);

        // the first language is the template that the others are cloned from
        $first = true;
        foreach ($langs as $lang) {
            if ($first) {
                $title->setAttribute("lang", $lang);
                $first = false;
                continue;
            }
            $clone = $title->cloneNode(true);
            $clone->setAttribute("lang", $lang);
            $title->parentNode->insertBefore($clone, $title->nextSibling);
        }

        return $doc;
    }
    // }}}

    // {{{ test an empty language list changes nothing
    public function testEmptyLanguageListChangesNothing()
    {
        $doc = $this->makeDoc(["en"]);

        $changed = self::updateLangNodes($doc->documentElement, []);

        $this->assertFalse($changed);
    }
    // }}}
    // {{{ test matching languages in order change nothing
    public function testMatchingLanguagesInOrderChangeNothing()
    {
        $doc = $this->makeDoc(["en", "de"]);

        $changed = self::updateLangNodes($doc->documentElement, ["en", "de"]);

        $this->assertFalse($changed, "already in the right order");
    }
    // }}}
    // {{{ test a reordered language list is reordered
    public function testReorderedLanguageListIsReordered()
    {
        $doc = $this->makeDoc(["en", "de"]);

        $changed = self::updateLangNodes($doc->documentElement, ["de", "en"]);

        $this->assertTrue($changed, "the order changed");

        $titles = $doc->getElementsByTagName("title");
        $this->assertSame("de", $titles->item(0)->getAttribute("lang"));
        $this->assertSame("en", $titles->item(1)->getAttribute("lang"));
    }
    // }}}
    // {{{ test a missing language is created by cloning
    public function testMissingLanguageIsCreatedByCloning()
    {
        $doc = $this->makeDoc(["en"]);

        $changed = self::updateLangNodes($doc->documentElement, ["en", "fr"]);

        $this->assertTrue($changed, "a language was added");

        $titles = $doc->getElementsByTagName("title");
        $this->assertSame(2, $titles->length);
        $this->assertSame("en", $titles->item(0)->getAttribute("lang"));
        $this->assertSame("fr", $titles->item(1)->getAttribute("lang"));
    }
    // }}}
    // {{{ test an unused language is removed
    public function testUnusedLanguageIsRemoved()
    {
        $doc = $this->makeDoc(["en", "de", "fr"]);

        $changed = self::updateLangNodes($doc->documentElement, ["en", "de"]);

        $this->assertTrue($changed, "a language was removed");

        $titles = $doc->getElementsByTagName("title");
        $this->assertSame(2, $titles->length);
        $langs = [];
        foreach ($titles as $title) {
            $langs[] = $title->getAttribute("lang");
        }
        $this->assertSame(["en", "de"], $langs);
    }
    // }}}
    // {{{ test a node without lang attributes is untouched
    public function testNodeWithoutLangAttributesIsUntouched()
    {
        $doc = new \DOMDocument();
        $doc->loadXML("<page><title>plain</title></page>");

        $changed = self::updateLangNodes($doc->documentElement, ["en"]);

        $this->assertFalse($changed, "a node without lang attributes is left alone");
        $this->assertSame("plain", $doc->getElementsByTagName("title")->item(0)->textContent);
    }
    // }}}
    // {{{ test multiple children with the same language each get a variant
    public function testMultipleChildrenWithTheSameLanguageEachGetAVariant()
    {
        // a section holds several lang nodes, some directly and some nested in
        // a child element. every lang node must gain a variant of its own, so
        // the nested text keeps its own headline and formatted text instead of
        // sharing the section's variants.
        $doc = new \DOMDocument();
        $doc->loadXML(
            '<sec:section xmlns:sec="http://cms.depagecms.net/ns/section"'
            . ' xmlns:edit="http://cms.depagecms.net/ns/edit">'
            . '<edit:type name="Style" options="%var_section-types%" value="centered"/>'
            . '<edit:colorscheme colorscheme="orange" value=""/>'
            . '<edit:text_headline lang="en"><p>Headline english</p></edit:text_headline>'
            . '<sec:text icon="edit_text" name="Text">'
            . '<edit:text_headline lang="en"><p>h2 english</p></edit:text_headline>'
            . '<edit:text_formatted lang="en"><p>test english</p></edit:text_formatted>'
            . '</sec:text>'
            . '</sec:section>'
        );

        $changed = self::updateLangNodes($doc->documentElement, ["en", "de"]);

        $this->assertTrue($changed, "a second language was added");

        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace("sec", "http://cms.depagecms.net/ns/section");
        $xpath->registerNamespace("edit", "http://cms.depagecms.net/ns/edit");

        // the section headline gained a de variant right after the en one
        $headlines = $xpath->query("//sec:section/edit:text_headline");
        $this->assertSame(2, $headlines->length, "the section headline has en and de");
        $this->assertSame("en", $headlines->item(0)->getAttribute("lang"));
        $this->assertSame("de", $headlines->item(1)->getAttribute("lang"));

        // the nested text keeps its own headline and formatted text, each with
        // a de variant cloned from its own en node
        $nested = $xpath->query("//sec:text/*");
        $this->assertSame(4, $nested->length, "the nested text has headline en/de and formatted en/de");
        $this->assertSame("text_headline", $nested->item(0)->localName);
        $this->assertSame("en", $nested->item(0)->getAttribute("lang"));
        $this->assertSame("text_headline", $nested->item(1)->localName);
        $this->assertSame("de", $nested->item(1)->getAttribute("lang"));
        $this->assertSame("text_formatted", $nested->item(2)->localName);
        $this->assertSame("en", $nested->item(2)->getAttribute("lang"));
        $this->assertSame("text_formatted", $nested->item(3)->localName);
        $this->assertSame("de", $nested->item(3)->getAttribute("lang"));

        // the cloned variants keep the content of their own en node
        $this->assertSame("h2 english", $nested->item(1)->textContent);
        $this->assertSame("test english", $nested->item(3)->textContent);

        // the non lang nodes are untouched
        $this->assertSame("Style", $xpath->query("//edit:type")->item(0)->getAttribute("name"));
    }
    // }}}
}