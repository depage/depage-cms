# AGENTS.md

Guidance for working on depage-cms. Detailed topics live in
`Docs/Developer/` (English only).

## Repository

| Path | Content |
|---|---|
| `lib/` | the library; autoloaded as a composer classmap |
| `lib/**/Tests/` | the phpunit suite, one `Tests/` dir per tested subtree |
| `Tests/` | phpunit bootstrap, configuration and the database test infrastructure |
| `Docs/Developer/` | developer documentation, English only |
| `Docs/en/`, `Docs/de/` | the user documentation, rendered by Doxygen |
| `public/projects/` | project installations, not part of the repository |
| `cache/` | xslt and transform caches, not part of the repository |

`vendor/` is gitignored, so `composer install` or `composer dump-autoload`
runs on deploy. A new class needs a classmap regeneration to be autoloaded.

## Tests

```
make test
vendor/bin/phpunit --configuration Tests/PhpUnit.xml
```

Tests live next to the code they test, in `lib/**/Tests/` (e.g.
`lib/Cms/Streams/Tests/`), each in a namespace mirroring its location
(`Depage\Cms\Streams\Tests`). `Tests/` holds the bootstrap, the configuration
and the database test infrastructure (`DatabaseTestCase`, see
`Tests/README.md`). A new test class needs a classmap regeneration
(`composer dump-autoload`) to be autoloaded; CI runs `composer install`, so it
is covered there.

CI runs php 8.3, 8.4 and 8.5 (`.github/workflows/ci.yml`). The suite needs a
MySQL or MariaDB server: the database-backed tests (the transform cache
eviction, the project rights) run against a real database, the rest fake the
collaborators (xmldb getter, transformer) instead of building a real project.
The connection is configured in `Tests/PhpUnit.xml` and can be overridden by
the `DB_DSN`, `DB_USER`, `DB_PASSWD` and `DB_DBNAME` environment variables;
see `Tests/README.md` for the details.

## Git

Commits are made by the repository owner, never by an agent. The working tree
often carries unrelated changes from other sessions (`lib/Cms/Api/`, locales,
`public/assets/js/interface.js`). **Never `git add -A`** — always name the
files that belong to the change.

## The transform

`Transformer` turns a page into html. `transformDoc()` renders a page,
`transformSubdoc()` renders a subdocument, and subdocuments are pulled into a
page from within its stylesheet. They therefore run **nested inside each
other**: page → `document('transformed://…')` → stream → subdoc transform →
page continues.

Read `Docs/Developer/TransformPipeline.md` for the full picture. These are the
rules that keep it correct.

### Per-transform state

Use `TransformContext`, pushed on the `XsltFunctions` context stack, for state
that belongs to one transform: language, path, subtype, `useAbsolutePaths`,
`useBaseUrl`. **Do not add such state to `Transformer` as a property and then
save and restore it around a nested call.** An inner transform overwrites the
value and the outer one reads it back wrong; `lang` leaked that way, and
nothing restored it.

```php
$this->funcClass->pushContext(new TransformContext($subtype, $lang, $currentPath));
try {
    // transform
} finally {
    $this->funcClass->popContext();
}
```

Read-only configuration (`baseUrl`, `baseUrlStatic`, `routeHtmlThroughPhp`,
`isLive`, `previewType`, `project`, `fl`) stays on the transformer.

### One `XsltFunctions` per transformer

`FuncDelegate`'s function table is **static and shared by every processor**. If
each `XSLTProcessor` had its own `XsltFunctions`, building a subdoc processor
would rebind the callbacks of the running page processor. There is exactly one
`XsltFunctions` per transformer, created in `lateInitialize()`; the context
stack decides whose state a callback sees.

### `xmldb://pages` has two variants

The page transform reads the pages tree with the `@status` of the active url
(`$currentPage`, `parent-of-active`); subdocuments only need the tree and never
read `@status`. Both run in the same request, so the stream caches the variants
**separately**, keyed by document, xpath and variant (`status:<url>` or
`raw`). Consequences:

- Never call `XmlDb::resetDocuments()` inside `transformSubdoc()`. It runs
  inside the page transform and throws away the pages document the page
  already loaded, with its status.
- A raw copy is served only to a context whose subtype is not `"_"`.

### Stylesheets and cache keys

- Page and subdoc stylesheets are compiled from different globs
  (`<template>/_` + `<template>/` for the page, `<template>/_` +
  `<template>/<subtype>/` for a subdoc) into **one** stylesheet.
- Every file is `xsl:include`d, so **the last `match="/"` wins**. A second root
  template silently replaces the page shell and the page loses its body.
- The transform cache key is `<templateName>/<docId>/<subId>`; the subtype is
  part of `templateName`, so a page and its subdocs never share an entry.
- An empty subtype means the page (`"_"`). `dp:transformDoc($id, $lang)`
  without a subtype renders a page, not a fragment.
- `getXsltTemplate()` clears the whole transform cache when it regenerates a
  compiled stylesheet. That is intentional: a template change can change every
  page. Do not remove it.

## XSL functions and streams

- Never return a `DOMDocument` from a php callback. libxslt then evaluates an
  xpath expression over a node-set it did not build, which crashes
  (`php_dom_xpath_callback_dispatch`) on libxml2 2.16. Use a stream and
  `document()`; the callback variants are kept as `…Func` for existing
  projects.
- `document()` caches per url for the whole transform run, so a url must carry
  **every** argument that influences the result.
- Do not `rawurlencode()` a stream url: libxslt percent-decodes the url once
  before calling the stream, so a full encoding breaks again. Use
  `urlPathEncode()`, which escapes only `%`, space, `#` and `?`.
- Empty url segments are ambiguous, so `none` and `empty` are used as markers.

## Logging and tracing

Errors are logged in production, not only during development
(`Transformer::logTransformFailure()`, the shutdown logger in
`registerTransformShutdownLogger()`).

Traces are separate and opt-in:

```
DEPAGE_TRANSFORM_TRACE=1
```

They go to `logs/transform-trace.log`, not to the web server error log and not
to `logs/depage.log`. Write new traces through `Transformer::trace()` or
`traceStream()` so they stay gated. Useful lines: the compiled stylesheet file
list (`getXsltTemplate`), the cache lifecycle (`set`, `clearFor`) and every
`transformed://` url.
