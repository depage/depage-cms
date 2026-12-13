<?php

namespace Depage\Cms\XmlDocTypes\Traits\Tests;

use Depage\Cms\XmlDocTypes\Traits\UniqueNames;

/**
 * the unique names trait keeps the child names of a node unique: when two
 * children on the same level carry the same name, the later one is renamed by
 * appending or incrementing a number ("Foo" becomes "Foo 2", "Foo 2" becomes
 * "Foo 3"). the names are tracked per db-id, so a node keeps its name across
 * calls.
 *
 * the trait works on a plain dom tree, so it is tested directly without a
 * database or a project.
 */
class UniqueNamesTest extends \PHPUnit\Framework\TestCase
{
    // {{{ makeHolder()
    /**
     * builds an object that uses the trait, with the node storage filled for
     * the given nodes
     *
     * the trait methods are not used by the test class itself, because their
     * test* names would make phpunit treat them as test methods.
     *
     * @param array $nodes
     *
     * @return object
     */
    protected function makeHolder(array $nodes)
    {
        $holder = new class() {
            use UniqueNames;

            public function setNodes(array $nodes)
            {
                $this->nodes = new \SplObjectStorage();
                foreach ($nodes as $node) {
                    $this->nodes->offsetSet($node, null);
                }
            }
        };

        $holder->setNodes($nodes);

        return $holder;
    }
    // }}}
    // {{{ makeDoc()
    protected function makeDoc($xml)
    {
        $doc = new \DOMDocument();
        $doc->loadXML($xml);

        return $doc;
    }
    // }}}

    // {{{ test unique names are left alone
    public function testUniqueNamesAreLeftAlone()
    {
        $doc = $this->makeDoc('<page><a name="Foo"/><a name="Bar"/></page>');
        $children = [$doc->getElementsByTagName("a")->item(0), $doc->getElementsByTagName("a")->item(1)];
        $holder = $this->makeHolder($children);

        $changed = $holder->testChildNodeNames($doc->documentElement);

        $this->assertFalse($changed);
        $this->assertSame("Foo", $doc->getElementsByTagName("a")->item(0)->getAttribute("name"));
        $this->assertSame("Bar", $doc->getElementsByTagName("a")->item(1)->getAttribute("name"));
    }
    // }}}
    // {{{ test a duplicate name is renamed with a two
    public function testADuplicateNameIsRenamedWithATwo()
    {
        $doc = $this->makeDoc('<page><a name="Foo"/><a name="Foo"/></page>');
        $children = [$doc->getElementsByTagName("a")->item(0), $doc->getElementsByTagName("a")->item(1)];
        $holder = $this->makeHolder($children);

        $changed = $holder->testChildNodeNames($doc->documentElement);

        $this->assertTrue($changed);
        $this->assertSame("Foo", $doc->getElementsByTagName("a")->item(0)->getAttribute("name"));
        $this->assertSame("Foo 2", $doc->getElementsByTagName("a")->item(1)->getAttribute("name"));
    }
    // }}}
    // {{{ test a numbered duplicate is incremented
    public function testANumberedDuplicateIsIncremented()
    {
        $doc = $this->makeDoc('<page><a name="Foo 2"/><a name="Foo 2"/></page>');
        $children = [$doc->getElementsByTagName("a")->item(0), $doc->getElementsByTagName("a")->item(1)];
        $holder = $this->makeHolder($children);

        $holder->testChildNodeNames($doc->documentElement);

        $this->assertSame("Foo 2", $doc->getElementsByTagName("a")->item(0)->getAttribute("name"));
        $this->assertSame("Foo 3", $doc->getElementsByTagName("a")->item(1)->getAttribute("name"));
    }
    // }}}
    // {{{ test three duplicates are numbered in order
    public function testThreeDuplicatesAreNumberedInOrder()
    {
        // the names are tracked per db-id, so the nodes need distinct ids the
        // way they have in a real document
        $doc = $this->makeDoc(
            '<page xmlns:db="http://cms.depagecms.net/ns/database">'
            . '<a db:id="1" name="Foo"/><a db:id="2" name="Foo"/><a db:id="3" name="Foo"/>'
            . '</page>'
        );
        $children = [
            $doc->getElementsByTagName("a")->item(0),
            $doc->getElementsByTagName("a")->item(1),
            $doc->getElementsByTagName("a")->item(2),
        ];
        $holder = $this->makeHolder($children);

        $holder->testChildNodeNames($doc->documentElement);

        $this->assertSame("Foo", $doc->getElementsByTagName("a")->item(0)->getAttribute("name"));
        $this->assertSame("Foo 2", $doc->getElementsByTagName("a")->item(1)->getAttribute("name"));
        $this->assertSame("Foo 3", $doc->getElementsByTagName("a")->item(2)->getAttribute("name"));
    }
    // }}}
    // {{{ test a node without a name is left alone
    public function testANodeWithoutANameIsLeftAlone()
    {
        $doc = $this->makeDoc('<page><a/><a/></page>');
        $children = [$doc->getElementsByTagName("a")->item(0), $doc->getElementsByTagName("a")->item(1)];
        $holder = $this->makeHolder($children);

        $changed = $holder->testChildNodeNames($doc->documentElement);

        $this->assertFalse($changed, "a node without a name is left alone");
    }
    // }}}
    // {{{ test a node that is not in the storage is left alone
    public function testANodeThatIsNotInTheStorageIsLeftAlone()
    {
        $doc = $this->makeDoc('<page><a name="Foo"/><a name="Foo"/></page>');
        // only the first child is tracked, so the duplicate is not renamed
        $holder = $this->makeHolder([$doc->getElementsByTagName("a")->item(0)]);

        $changed = $holder->testChildNodeNames($doc->documentElement);

        $this->assertFalse($changed, "an untracked duplicate is left alone");
        $this->assertSame("Foo", $doc->getElementsByTagName("a")->item(1)->getAttribute("name"));
    }
    // }}}
    // {{{ test testUniqueNames collects the nodes and renames duplicates
    public function testTestUniqueNamesCollectsTheNodesAndRenamesDuplicates()
    {
        // testUniqueNames attaches the nodes the query matches and then checks
        // the children of each of them, so the query has to match both the
        // parent and its children — the way the pages doctype queries the
        // pages struct and the page nodes together
        $doc = $this->makeDoc(
            '<page xmlns:db="http://cms.depagecms.net/ns/database">'
            . '<a db:id="1" name="Foo"/><a db:id="2" name="Foo"/>'
            . '</page>'
        );
        $holder = $this->makeHolder([]);

        $changed = $holder->testUniqueNames($doc->documentElement, "//page | //a");

        $this->assertTrue($changed);
        $this->assertSame("Foo", $doc->getElementsByTagName("a")->item(0)->getAttribute("name"));
        $this->assertSame("Foo 2", $doc->getElementsByTagName("a")->item(1)->getAttribute("name"));
    }
    // }}}
}