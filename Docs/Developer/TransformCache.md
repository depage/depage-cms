Transform Cache      {#transform-cache}

==============

[TOC]

`TransformCache` (lib/Transformer/TransformCache.php) stores the result of one
transform together with the documents it depended on, so a change to any of
those documents invalidates exactly the transforms that used it.

## What is stored     {#transform-cache-storage}

Two stores have to agree:

| Store | Content |
|---|---|
| cache files | the rendered content, at `cache/transform/<project>/<templateName>/<docId>/<subId>` |
| database table | `<prefix>_proj_<project>_transform_used_docs` with `transformId`, `docId`, `template` |

The table row means "the transform identified by `transformId` depended on the
document `docId`". Every dependency of one transform is written with the same
`transformId`, and `template` holds the template name of that transform.

`getCachePathFor()` builds the file path:

```
<templateName>/<docId>/<subId>
```

`templateName` is `<template>-<previewType><publishId>` for a page and
`<template>-<previewType><publishId>-<subtype>` for a subdocument, so a page
and its subdocuments never share an entry. `subId` is the language.

## Reading and writing     {#transform-cache-usage}

`exist($docId, $templateName, $subId)` requires **both** a row in the table and
a file on disk. A row without a file (after a directory was removed by hand, or
after `clearFor()` deleted files but the rows were removed separately) is
treated as a miss and the transform runs again.

`set($docId, $usedDocuments, $content, $templateName, $subId)` writes the file
and then inserts one row per dependency. The transform adds its own document to
the list, so a transform always depends on the document it rendered.

`get()` returns the file content. A subdocument that is served from the cache
also re-registers its dependencies with
`getUsedFor($docId, $templateName)`, so the outer transform still knows what the
cached fragment needed.

## Invalidation     {#transform-cache-invalidation}

A document change calls `onDocumentChange()` on its doctype handler
(`lib/Cms/XmlDocTypes/Base.php`), which runs

```php
$transformCache->clearFor($this->document->getDocId(), "$template-$type");
```

for every template of the project and for the preview types of that handler:
`onDocumentChange()` clears `pre`, `onHistorySave()` clears `live`.

`clearFor()` selects the transforms that **depend on** that document
(`WHERE docId = ?`) with a `LIKE` on the template name, deletes their rows and
their files.

Two effects are intentional:

- `LIKE "$template-%"` also matches the subdocuments of a template
  (`html-pre-nav`, `html-pre-content`), so renaming a page invalidates the
  navigation that reads the tree.
- A content subdocument normally depends only on its own document, so it
  **survives** a change to the page tree while the page itself is cleared. That
  is the point of the subdocuments: relative link handling happens in the main
  transform, so a rename does not have to re-render the content.

`clearAll()` deletes the whole cache (files and rows). It is called when
`getXsltTemplate()` regenerates a compiled stylesheet, because a template
change can change the output of every page. It is also used by administrative
clears.

### Invalidation and the stream cache     {#transform-cache-streams}

The transform cache is not the only cache involved. `Streams\XmlDb` also caches
loaded documents for the lifetime of a request, and `document()` caches per url.
Clearing the transform cache does not touch those, and a subdocument transform
must not reset them mid-request: it runs inside the page transform, and
discarding the pages document there costs the page its active-page status. See
[Xslt Streams](@ref xslt-streams).

## Dependencies of a subdocument     {#transform-cache-deps}

`Transformer::addToUsedDocuments()` records a dependency under `_` always, and
additionally under the subtype of the running context
([Transform Context](@ref transform-context)). `getUsedDocuments($subtype)` is
what `set()` stores.

The `_` bucket is the page's dependency list; the subtype buckets are what a
subdocument transform stores for itself. `clearUsedDocuments("_")` resets
everything for a new page transform, `clearUsedDocuments($subtype)` only the one
bucket of a subdocument.

## Tracing     {#transform-cache-tracing}

With `DEPAGE_TRANSFORM_TRACE=1` the cache writes to `logs/transform-trace.log`
(see [Debugging](@ref transform-debugging)). The useful lines are:

- `set:` — the transform that was written, its template, its size and the
  dependency list. This is what to look at when a page is not invalidated by a
  change it should depend on.
- `clearFor:` — the query and the list of transforms that were actually
  invalidated. An empty list means the dependency was not recorded when the
  transform was cached.

## Testing     {#transform-cache-testing}

The transform cache needs a database and is therefore not covered by the test
suite. Streams that the cache interacts with are tested without one by faking
the collaborators; `Tests/XmlDbStreamTest.php` shows the pattern, and it is the
test that guards the pages-document variant described in
[Xslt Streams](@ref xslt-streams).
