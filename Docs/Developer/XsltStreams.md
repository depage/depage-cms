Xslt Streams      {#xslt-streams}

============

[TOC]

A stylesheet loads documents from url schemes that depage-cms implements as php
stream wrappers. They are registered by `Transformer::registerStreams()` for
every processor, and only the schemes below are accepted by the external entity
loader (`Transformer::externalEntitiyLoader()`).

## The schemes     {#xslt-streams-schemes}

| Scheme | Registered by | Loads |
|---|---|---|
| `xmldb://` | `Streams\XmlDb` | a document of the project database, optionally one xpath |
| `transformed://` | `Streams\Transformed` | a transformed subdocument |
| `fileinfo://` | `Streams\Fileinfo` | the file information of a reference |
| `pageref://` | `Streams\Pageref` | the url of a page |
| `libref://`, `libid://` | `Streams\Libref` | a reference from the file library |
| `xslt://` | the loader itself | an internal stylesheet, not a stream |
| `file://` | the loader itself | a file below the framework or project path |

## Why streams instead of php callbacks     {#xslt-streams-why}

The obvious implementation of `dp:transformDoc()` is a php function that
returns a `DOMDocument`. That crashes.

libxslt receives a node-set that php built, not one it built itself. When an
xpath expression is later evaluated over it — which any `select=`, `test=` or
position step does — the dispatcher dereferences a null pointer
(`php_dom_xpath_callback_dispatch`) and takes the worker down. It was observed
with libxml2 2.16; the exact libxml version is not what makes the difference,
only whether the node-set is walked.

`document()` goes through libxslt's normal entity loader and returns a regular
node-set, so the crash cannot happen. `dp:transformDocFunc()` and
`dp:fileinfoFunc()` keep the callback variants for projects that still call
them, but new stylesheets should use the stream versions.

## `document()` caches per url     {#xslt-streams-cache}

libxslt caches the result of `document()` by the **url string** for the whole
transform run. Two consequences:

- A url must carry **every argument that influences the result**. If two
  different requests would produce different documents, they must have
  different urls, or the first one is served for both.
- The same subdocument requested several times in one page (a navigation in the
  header and the footer, repeated teasers) is transformed only once, which is
  what makes this cache useful.

The preview type and the publish id are not part of the url: they belong to the
transformer and to the transform cache key.

## Url shapes     {#xslt-streams-urls}

```
transformed://doc/<docId>/<lang>/<subtype>
fileinfo://ref/<reference>
xmldb://<documentName>[/<xpath>]
pageref://<pageId>/<lang>/<absolute>
```

The first path segment is a fixed marker (`doc`, `ref`). Without it, a document
**name** and a document **id** cannot be told apart, because both are legal
first segments.

### Empty arguments     {#xslt-streams-markers}

An empty path segment is ambiguous: `//` can be a missing argument or a missing
document. The url builders therefore substitute markers, and the stream
translates them back:

| Marker | Means |
|---|---|
| `none` | the argument is empty (language, subtype) |
| `empty` | the argument may not be empty (document id, reference) |

`fileinfo://ref/empty` and `transformed://doc/empty/…` answer with an empty
document (`<file exists="false"/>`, `<document/>`) instead of failing, so one
broken reference cannot end the transform.

### Encoding     {#xslt-streams-encoding}

Use `urlPathEncode()`, **not** `rawurlencode()`:

- libxslt percent-decodes the url exactly once before calling the stream.
- `rawurlencode()` escapes `:` and `/`, so a reference like
  `libref://folder/file.jpg` is broken after that single decode.
- `urlPathEncode()` escapes only the characters that cannot appear in a path
  segment: `%`, space, `#` and `?`.

## The pages document has two variants     {#xslt-streams-pages}

`Streams\XmlDb` does more than read a document. When the document is the pages
tree (`proj:pages_struct`), it adds `@status` attributes so the stylesheet can
find the active page:

```xsl
<xsl:param name="currentPage" select="$navigation//pg:*[@status = 'active']"/>
```

Only the **page** transform reads `@status`. A subdocument (navigation,
content, teaser) only needs the tree, and it may be loaded while the page
transform is running. Because `document()` and the stream's own document cache
are both keyed by url, and every stylesheet writes the same
`xmldb://pages`, one variant can be served where the other is needed.

The stream therefore keys its cache by document, xpath **and variant**:

```
<documentName>\0<xpath>\0status:<currentPath>     the page transform
<documentName>\0<xpath>\0raw                      a subdocument
```

The variant follows the running [Transform Context](@ref transform-context):
only a context whose subtype is `_` gets the statused copy, and it is keyed by
the url of the page being transformed, so two pages in one request do not
share a status.

Rules that follow:

- **Never call `XmlDb::resetDocuments()` inside `transformSubdoc()`.** It runs
  inside the page transform and discards the pages document the page already
  loaded, with its status. The page then reads a tree without `@status`, finds
  no active page, and renders without its body.
- A raw copy is only served to a context whose subtype is not `_`.

## Writing a new stream     {#xslt-streams-new}

1. Extend `Streams\Base`, implement `stream_open()`, and fill `$this->data`.
   The base class provides reading, seeking and eof against that string.
2. Register it in `Transformer::registerStreams()` with the collaborators it
   needs (`xmldb`, `transformer`, `funcClass`).
3. Add the scheme to the whitelist in `Transformer::externalEntitiyLoader()`.
4. Put every argument that influences the result into the url, and use a fixed
   first segment plus `none`/`empty` markers where an argument may be empty.
5. If the document is derived from state that changes between two loads in the
   same request, make that state part of the cache key — see the pages document
   above.

## Testing a stream     {#xslt-streams-testing}

Streams are testable without a database: the collaborators are injected through
`registerStream()`, so a fake `xmldb` getter and a stub transformer are enough.
`Tests/XmlDbStreamTest.php` opens the real `xmldb://pages` stream with a pushed
context and asserts which variant is served, with cold and warm caches.
