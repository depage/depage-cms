Transform Context      {#transform-context}

================

[TOC]

`TransformContext` holds the state that belongs to **one** transform. It
exists because a subdocument transform runs nested inside the page transform
that pulled it in, and the two must not share mutable state.

## Why the state moved     {#transform-context-why}

Before the context, the language, the path, the subtype and the link settings
were properties of `Transformer`. Every subdocument transform had to save the
values of the outer transform, overwrite them, and restore them afterwards:

```php
$oldUseAbsolutePath = $this->useAbsolutePaths;
$this->useAbsolutePaths = false;
// … transform …
$this->useAbsolutePaths = $oldUseAbsolutePath;
```

That pattern fails in three ways:

- **It is easy to forget one.** The language was never restored, so a
  subdocument transformed in another language left the outer page reading the
  wrong one.
- **It is not exception safe.** A transform that throws leaves the outer state
  changed.
- **It does not scale to deeper nesting.** A subdocument that pulls in another
  subdocument has to restore its own value, not a fixed default.

## The context     {#transform-context-object}

`lib/Transformer/TransformContext.php` carries exactly the per-invocation
state:

| Field | Meaning |
|---|---|
| `subtype` | `"_"` for the page, `content`/`nav`/… otherwise |
| `lang` | the language of this transform |
| `currentPath` | the url of the page being transformed; empty for subdocuments |
| `useAbsolutePaths` | whether links are made absolute |
| `useBaseUrl` | whether links keep the base url |

Everything else is configuration of the transformer and stays on it: `baseUrl`,
`baseUrlStatic`, `routeHtmlThroughPhp`, `isLive`, `previewType`, `project`,
`fl`, `template`, `publishId`.

## The stack     {#transform-context-stack}

`XsltFunctions` keeps a stack of contexts. `transformDoc()`, `transform()` and
`transformSubdoc()` push one before the transform and pop it afterwards:

```php
$this->funcClass->pushContext(new TransformContext("_", $this->lang, $this->currentPath));
try {
    $content = $this->runTransform($xsltProc, $pageXml, [...]);
} finally {
    $this->funcClass->popContext();
}
```

A callback reads `end($this->contexts)` — the transform that is currently
running. An inner transform pushes its own context on top; when it returns, the
outer transform's context is untouched, and nothing has to be restored.

`XsltFunctions::context()` falls back to a context built from the transformer
when the stack is empty, so a callback reached without a pushed context does not
break the transform.

## One `XsltFunctions` per transformer     {#transform-context-funcdelegate}

`FuncDelegate` (lib/Cms/Xslt/FuncDelegate.php) keeps its function table in a
**static** property, and every `php:function()` call is dispatched through it.
The table is therefore shared by all `XSLTProcessor` instances of a request.

If each processor had its own `XsltFunctions`, building the processor of a
subdocument would rebind the callbacks of the **running page processor** to the
subdocument's instance — the page would then be transformed with the
subdocument's state, which is exactly the interference this refactor removes.

So there is one `XsltFunctions` per transformer, created in
`lateInitialize()`, and the context stack decides whose state a callback sees.

## Adding new state     {#transform-context-new}

1. Add the field to `TransformContext` with a sensible default.
2. Read it in `XsltFunctions` through `$this->context()`, never through
   `$this->transformer`.
3. If a transform must start with a different value, set it on the context that
   `transformDoc()`/`transformSubdoc()` pushes — not on the transformer.

Do not add it to `Transformer`. A property there is shared by the page and every
subdocument that runs inside it, and the save/restore dance is what caused the
bugs described above.

## Where the context is read     {#transform-context-readers}

- `XsltFunctions`: `getLibRef()`, `getPageRef()`, `changeSrc()`,
  `replaceEmailChars()`, `setUseAbsolutePaths()`, `getUseAbsolutePaths()`,
  `setUseBaseUrl()`, `getUseBaseUrl()`.
- `Streams\Pageref`: resolves the language from the running context when the url
  does not name one.
- `Streams\XmlDb`: decides whether the pages document is served with `@status`
  (only the page transform reads it) — see
  [Xslt Streams](@ref xslt-streams).
- `Transformer::addToUsedDocuments()`: records dependencies under the subtype of
  the running context.

## Testing     {#transform-context-testing}

The stack is cheap to test on its own: create an `XsltFunctions` with a stub
transformer, push two contexts with different values, mutate the inner one, pop
it, and assert the outer one is unchanged. `Tests/XmlDbStreamTest.php` shows how
to drive the streams with a pushed context without a database.
