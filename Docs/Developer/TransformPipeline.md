Transform Pipeline      {#transform-pipeline}

==================

[TOC]

This page follows one preview request from the url to the html that is served.
It describes the pieces involved and the invariants each one depends on.

## The path of a request     {#transform-request-path}

```
Preview                 lib/Cms/Ui/Preview.php
  └─ Transformer::factory()      Live, Preview, History or Dev
      └─ Transformer::display($urlPath, $lang)
          ├─ transformUrl()      resolve the url, then transformDoc()
          │   ├─ getPageIdFor()  url -> page id -> data document
          │   └─ transformDoc()  the page
          └─ saveTransformed()   write the rendered file
```

`transformUrl()` sets `$this->lang` and `$this->currentPath`, rebuilds the
navigation snapshot (`$this->xmlnav = null`) and resets the cached stream
documents, so a request never sees the tree of a previous one. It then
computes the output path

```
<project>/cache-<template>-<lang><currentPath>
```

which is the file the web server serves for the preview url. It is a plain
output file, not a cache that is consulted on its own: every preview request
runs the transform again.

## Resolving the url     {#transform-url-resolution}

`getPageIdFor()` looks the url up in the pages tree:

1. `XmlNav::getPageId($urlPath)` — the stored url.
2. If html pages are routed through php (`.php`), the `.html` and `.php`
   variants are tried, because the requested url and the stored url differ.
3. Project aliases, registered through `registerAliases()`.

The result is a page id (`@db:id`) and the page's **data document**
(`getPageDataId()`, which is `@db:docref` in the pages tree). Renaming or
moving a page changes neither: only `@url`, `@name` and the position in the
tree.

`getPageDataId()` returns the *numeric* document id, which `XmlNav::getPageInfo()`
fills in from `XmlDb::getDocInfo()`. That is a second lookup, so a page whose
data document cannot be found resolves to `false` rather than to a document
id that does not exist.

## Compiling the stylesheet     {#transform-stylesheet}

`getXsltTemplate($template, $subtype)` builds one compiled stylesheet and
`getXsltProc($subtype)` imports it into an `XSLTProcessor`.

The file list depends on the subtype:

| subtype | shared | extra |
|---|---|---|
| `_` (the page) | `<template>/_/*.xsl` | `<template>/*.xsl` |
| `content`, `nav`, … | `<template>/_/*.xsl` | `<template>/<subtype>/*.xsl` |

All of them are added to the generated stylesheet as `xsl:include` children —
they are not imported. The compiled file is named

```
<project>/<template>/<previewType>_<subtype>_<hash>.xsl
```

where the hash is `sha1()` over the **file paths**. It is regenerated when the
hash changes or when a source file is newer than the compiled file.

Two consequences:

- **The last `match="/"` wins.** Because every file is included into one
  stylesheet, a file that defines a root template overrides the one that came
  before it. If a page's file list contains a second root template, the page
  renders as that fragment instead of as a page. A page that suddenly has no
  body is the classic symptom.
- **Regeneration clears the whole transform cache.** A template change can
  change the output of every page, so `getXsltTemplate()` calls
  `TransformCache::clearAll()` when it regenerates. This is intentional.

## Transforming the page     {#transform-page}

`transformDoc($pageId, $pagedataId, $lang)`:

1. asks the transform cache for `<templateName>/<pagedataId>/<lang>` and
   returns the cached content when it exists;
2. loads the data document (`xmlGetter->getDocXml()`) and checks its root
   element — a page must start with its page element;
3. pushes a `TransformContext` for the page (see
   [Transform Context](@ref transform-context));
4. runs the transform with the page parameters (`currentLang`,
   `currentPageId`, `currentPagedataId`, `currentPath`, `baseUrl`, …);
5. cleans the result with `Html\Cleaner` and writes it to the transform cache.

`templateName` is `<template>-<previewType><publishId>` for a page and
`<template>-<previewType><publishId>-<subtype>` for a subdocument, which is
what keeps a page and its subdocuments in different cache entries.

## Subdocuments     {#transform-subdocs}

A stylesheet pulls in a subdocument with `dp:transformDoc($docId, $lang,
$subtype)`, which loads

```
transformed://doc/<docId>/<lang>/<subtype>
```

through `document()`. The stream calls `transformSubdoc()`, which compiles the
stylesheet of that subtype, transforms the document and caches the result under
its own key.

Subdocuments run **nested inside the transform that asked for them**: the page
stylesheet is being evaluated when the subdocument is loaded, and the page
continues afterwards. That nesting is the reason for

- the per-invocation [Transform Context](@ref transform-context),
- never clearing the stream document cache or the transform cache from inside a
  subdocument transform,
- the `xmldb://pages` stream serving two variants (see
  [Xslt Streams](@ref xslt-streams)).

The page and the subdocument may use different link rules: a subdocument
transforms with `useBaseUrl` and no page path, because it is not rendered
against a page url. That is context state, not transformer state.

## Output and caches     {#transform-caches}

Three different things are cached during a request, and they are easy to
confuse:

| Cache | Location | Lifetime |
|---|---|---|
| compiled stylesheet | `cache/xslt/` | until the sources change |
| transform result | `cache/transform/<project>/` + the used-docs table | until a dependency changes |
| preview output | `<project>/cache-<template>-<lang>/…` | rewritten on every request |

Only the middle one is invalidated by dependency tracking; see
[Transform Cache](@ref transform-cache).

## Failure     {#transform-failure}

When a transform produces no output, libxslt often reports no message: the
processor aborts when a php callback misbehaves or a stream cannot be opened.
`logTransformFailure()` then records the page, the template, the preview type,
the language, the number of registered callbacks and the last callback that was
entered, so the failing part of the template can be found afterwards. The
shutdown logger catches a fatal error that ends the process before a libxml
message exists.

See [Debugging](@ref transform-debugging) for the trace that shows the same
information as it happens.
