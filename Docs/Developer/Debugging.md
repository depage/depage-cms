Debugging      {#transform-debugging}

==========

[TOC]

The transform fails in ways that are hard to see: libxslt often aborts without a
message, and a page can end up rendered as a fragment with no error anywhere.
This page describes the two logging facilities that exist for it and how to read
them.

## The trace     {#transform-debugging-trace}

The trace is opt-in and separate from every other log:

```
DEPAGE_TRANSFORM_TRACE=1
```

In a php-fpm setup the variable has to be declared in the pool, because
`clear_env` is `yes` by default:

```
env[DEPAGE_TRANSFORM_TRACE] = 1
```

It is written to `logs/transform-trace.log` — not to the web server error log
and not to `logs/depage.log` — through `LogFactory::traceLogger()`. Lines are
prefixed `depage-transform:` (transformer and streams) or
`depage-transform-cache:` (cache).

Add new lines through `Transformer::trace()` or `traceStream()` so they stay
gated. Do not call `error_log()` directly: that puts the line back into the web
server log.

### The lines that matter     {#transform-debugging-lines}

| Line | Shows |
|---|---|
| `url resolved: urlPath=… pageId=… pagedataId=… navNode=… navUrl=…` | how the url was resolved and which tree node was found |
| `getXsltTemplate: template=… subtype=… files=N […]` | the stylesheet set that was compiled for that subtype |
| `transformDoc: … rootNode=… currentPath=…` | the root element of the document that is transformed |
| `transformed stream: url=… docId=… lang=… subtype=…` | every subdocument request of the run |
| `set: transformId=… template=… deps=[…] bytes=…` | what was cached and what it depended on |
| `clearFor: docId=… template LIKE … matched=… […]` | what a document change invalidated |
| `saveTransformed: path=… existed=… bytes=…` | the rendered file that was written |

### Reading a trace     {#transform-debugging-reading}

A page without a body, with the transform reporting no error, is almost always
one of these:

1. **The stylesheet set is wrong.** Compare the `getXsltTemplate` line for
   `subtype='_'` with the one for the subdocuments. A page must be compiled from
   the shared `_` directory plus the top-level templates. If the file list
   contains a second file with a `match="/"`, that file replaces the page shell
   and the page renders as its fragment.
2. **The active page is missing.** If `navNode=-` and `$currentPage` is empty,
   the stylesheet took a branch that does not emit the shell. The cause is
   usually the pages document being served without `@status` — see
   [Xslt Streams](@ref xslt-streams).
3. **The url resolves to another document.** `rootNode` in the `transformDoc`
   line names the root element. A page must start with its page element;
   anything else means the url was resolved to the wrong document.
4. **A subdocument returned nothing.** Every `transformed://` url appears in the
   trace. A missing url means the stylesheet never asked for it; a url that
   appears twice with the same string means two different results were merged by
   libxslt's per-url `document()` cache.

## The failure log     {#transform-debugging-failure}

Errors are logged in every environment, including production:

- `Transformer::logTransformFailure()` records the page, the data document, the
  template, the preview type, the language, the current path, the number of
  registered callbacks and the last callback that was entered. A transform that
  ends with no output and no libxml message usually means a php callback
  misbehaved or a stream could not be opened; the last callback names the part of
  the template that was being evaluated.
- `registerTransformShutdownLogger()` catches a fatal error that ends the process
  before a libxml message exists.
- `FuncDelegate` logs an xsl function that throws (with its arguments) and an
  xsl function that is not callable. `FuncDelegate::lastCalled()` and
  `registeredNames()` are what the failure log reads.

## A minimal reproduction     {#transform-debugging-repro}

For stream and cache behaviour, do not reproduce through a full preview: fake
the collaborators and drive the code directly. `Tests/XmlDbStreamTest.php`
opens the `xmldb://pages` stream with a pushed context and a fake xmldb getter
and asserts which variant is served — cold and warm. A test like that fails in
seconds and points at the variant or the cache key, instead of a rendered page
that only shows the symptom.
