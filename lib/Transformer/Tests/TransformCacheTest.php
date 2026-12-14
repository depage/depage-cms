<?php

namespace Depage\Transformer\Tests;

use Depage\Cms\Tests\DatabaseTestCase;
use Depage\Transformer\TransformCache;

/**
 * the transform cache stores a rendered page and the documents it depended
 * on, so that a change to one of those documents invalidates exactly the
 * pages that used it. the eviction is the part that is easy to get wrong: a
 * transform whose dependency was never recorded keeps its stale render after
 * the page tree changed, which is the bug the trace logging was added for.
 *
 * the cache is exercised against a real database (the dependency table) and a
 * real file cache (in a temporary directory), so the eviction is tested for
 * real rather than against a mock.
 */
class TransformCacheTest extends DatabaseTestCase
{
    /**
     * the cache under test
     *
     * @var \Depage\Transformer\TransformCache
     */
    protected $cache = null;

    /**
     * the temporary directory the file cache writes to
     *
     * @var string
     */
    protected $cacheDir = null;

    // {{{ setUp
    protected function setUp(): void
    {
        parent::setUp();

        // the file cache writes to a private temporary directory, so a test
        // never sees the entries of another test or of a previous run
        $this->cacheDir = sys_get_temp_dir() . "/depage-transform-cache-test-" . uniqid();
        mkdir($this->cacheDir, 0777, true);

        $this->cache = new TransformCache($this->pdo, "test");

        // point the cache at the temporary directory; the constructor builds
        // it from the default cache path, which the test does not control
        $cache = \Depage\Cache\Cache::factory("transform/test", [
            "cachepath" => $this->cacheDir,
            "disposition" => "file",
        ]);
        $prop = new \ReflectionProperty(TransformCache::class, "cache");
        $prop->setValue($this->cache, $cache);
    }
    // }}}
    // {{{ tearDown
    protected function tearDown(): void
    {
        $this->removeDir($this->cacheDir);

        parent::tearDown();
    }
    // }}}

    // {{{ test set records the transform and its dependencies
    public function testSetRecordsTheTransformAndItsDependencies()
    {
        $this->cache->set(100, [1, 2], "<html>page</html>", "html-pre_");

        // the transform itself and both dependencies are recorded
        $this->assertSame([1, 2, 100], $this->usedDocIds());
    }
    // }}}
    // {{{ test the cache round trip
    public function testTheCacheRoundTrip()
    {
        $this->cache->set(100, [1], "<html>page</html>", "html-pre_");

        $this->assertTrue($this->cache->exist(100, "html-pre_"));
        $this->assertSame("<html>page</html>", $this->cache->get(100, "html-pre_"));
    }
    // }}}
    // {{{ test a missing entry does not exist
    public function testAMissingEntryDoesNotExist()
    {
        $this->assertFalse($this->cache->exist(999, "html-pre_"));
    }
    // }}}
    // {{{ test clearFor evicts the transforms that depended on the document
    public function testClearForEvictsTheTransformsThatDependedOnTheDocument()
    {
        // page 100 depends on documents 1 and 2, page 200 only on document 2
        $this->cache->set(100, [1, 2], "<html>page1</html>", "html-pre_");
        $this->cache->set(200, [2], "<html>page2</html>", "html-pre_");

        // document 1 changed, so only page 100 is invalidated
        $this->cache->clearFor(1, "html-pre_");

        $this->assertFalse($this->cache->exist(100, "html-pre_"), "the page that depended on document 1 is evicted");
        $this->assertTrue($this->cache->exist(200, "html-pre_"), "the page that did not depend on document 1 is kept");
    }
    // }}}
    // {{{ test clearFor evicts every template variant of a document
    public function testClearForEvictsEveryTemplateVariantOfADocument()
    {
        // the same document is used by two templates
        $this->cache->set(100, [1], "<html>pre</html>", "html-pre_");
        $this->cache->set(100, [1], "<html>live</html>", "html-live_");

        $this->cache->clearFor(1, "html-");

        $this->assertFalse($this->cache->exist(100, "html-pre_"));
        $this->assertFalse($this->cache->exist(100, "html-live_"));
    }
    // }}}
    // {{{ test a transform without a recorded dependency is not evicted
    public function testATransformWithoutARecordedDependencyIsNotEvicted()
    {
        // the page is cached, but its dependency was never recorded (the
        // stale-render bug): clearing the document cannot find the transform
        $this->cache->set(100, [], "<html>page</html>", "html-pre_");

        $this->cache->clearFor(1, "html-pre_");

        // the transform keeps its stale render, because the dependency was
        // not recorded when it was cached
        $this->assertTrue($this->cache->exist(100, "html-pre_"), "a transform without a recorded dependency is not evicted");
    }
    // }}}
    // {{{ test getUsedFor returns the dependencies
    public function testGetUsedForReturnsTheDependencies()
    {
        $this->cache->set(100, [1, 2, 3], "<html>page</html>", "html-pre_");

        $used = $this->cache->getUsedFor(100, "html-pre_");

        sort($used);
        $this->assertSame([1, 2, 3, 100], $used);
    }
    // }}}
    // {{{ test clearAll empties the cache and the dependency table
    public function testClearAllEmptiesTheCacheAndTheDependencyTable()
    {
        $this->cache->set(100, [1], "<html>page</html>", "html-pre_");

        $this->cache->clearAll();

        $this->assertFalse($this->cache->exist(100, "html-pre_"));
        $this->assertSame([], $this->usedDocIds());
    }
    // }}}

    // {{{ usedDocIds()
    /**
     * reads the transformId/docId pairs from the dependency table
     *
     * @return array
     */
    protected function usedDocIds()
    {
        $rows = $this->pdo->query(
            "SELECT docId FROM {$this->pdo->prefix}_proj_test_transform_used_docs ORDER BY docId"
        )->fetchAll(\PDO::FETCH_COLUMN);

        return array_map("intval", $rows);
    }
    // }}}
    // {{{ removeDir()
    protected function removeDir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) as $entry) {
            if ($entry === "." || $entry === "..") {
                continue;
            }
            $path = $dir . "/" . $entry;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
    // }}}
}