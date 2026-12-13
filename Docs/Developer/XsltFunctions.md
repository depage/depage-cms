Xslt Functions      {#xslt-functions}

==============

[TOC]

Reference of the `dp:` functions defined in `lib/Cms/Xslt/functions.xsl`. The
file is included into every compiled stylesheet of a project, so the functions
are available in all templates. How a stylesheet is assembled, and which
parameters are available, is described in [Xslt Templates](@ref xslt-templates).

Most functions are implemented in php (`lib/Transformer/XsltFunctions.php`) and
reached through `php:function()`. Two properties matter for all of them:

- **They read the running transform's state** (language, path, link mode) from
  the [Transform Context](@ref transform-context), not from the transformer.
  That is what makes them behave correctly inside a subdocument.
- **The result is cached per url by libxslt** when it is loaded with
  `document()`; a function called directly in `select=` runs every time.

The reference is grouped by topic; an alphabetical index is at the end.

## Conditionals and values     {#xslt-functions-values}

| Function | Description |
|---|---|
| `dp:choose(test, a, b)` | `a` when `test` is neither empty nor `false()`, else `b` |
| `dp:value(a, b)` | `a` when it is set and not empty, else `b` |
| `dp:nodetostring(src)` | serialises a result-tree-fragment to a string |
| `dp:tolower(string)` | `mb_strtolower()` |
| `dp:urlencode(url)` | `rawurlencode()` of a url |
| `dp:isListCharacter(text)` | `true` when the first character is a list marker (`-`, `*`, `•`, `–`, `—`) |

`dp:choose()` and `dp:value()` differ only in the second argument's meaning:
`dp:choose()` tests a condition, `dp:value()` tests the value itself and returns
it unchanged when it is present.

## Language     {#xslt-functions-language}

| Function | Description |
|---|---|
| `dp:hasLangContent(node, lang)` | `true` when `node` has content and `@lang` equals `lang` |
| `dp:pageHasLang(pageNode, lang)` | `true` unless the page sets `nav_no_<lang>` |
| `dp:pageVisible(pageNode, lang)` | `true` when the page is not hidden and has content in `lang` |
| `dp:autokeywords(keywords, contentNode)` | the keywords from `keywords` that appear in `contentNode` |

`lang` defaults to `$currentLang` in all four, which is the language of the
**running** transform — a subdocument transformed in another language sees its
own.

`dp:pageVisible()` is what the navigation uses to decide whether a page is
listed. A page that is hidden (`@nav_hidden`) or has no content in the current
language is not visible, and that is also why a page can be missing from the
navigation without being unpublished.

## Pages and the tree     {#xslt-functions-pages}

| Function | Description |
|---|---|
| `dp:getPage(pageid, xpath)` | the content document of a page, optionally one xpath into it |
| `dp:getPageNode(pageid)` | the tree node of a page |
| `dp:getPageByDocName(docname)` | the tree node with a given `@db:docref` |
| `dp:getPageMeta(pageId)` | the `pg:meta` element of a page |
| `dp:getPageIdFromRef(url)` | the page id of a `pageref://` url |
| `dp:getDocument(docref, xpath)` | a document of the project database |
| `dp:getpage(pageid)` | **deprecated** alias of `dp:getPage()` |

### `dp:getPage()`     {#xslt-functions-getpage}

```xsl
<xsl:apply-templates select="dp:getPage($blogid)//sec:section" />
```

`pageid` is a page id (`@db:id`), not a document name. The function looks up the
tree node, takes its `@db:docref` and loads that document; `xpath` selects a
part of it and defaults to the whole document.

An unknown page id produces `<error>` and a libxml message rather than an empty
result, so a wrong id is visible instead of silently empty.

`dp:getPageNode()` and `dp:getPageByDocName()` use the `xsl:key` indexes
`page-by-id` and `page-by-docname`, which are declared in `functions.xsl` over
`pg:page | pg:folder | pg:redirect`. They first try the key in the **current**
document and fall back to the pages tree, so they work both while transforming
the tree itself and from a page.

### `dp:getDocument()`     {#xslt-functions-getdocument}

```xsl
<xsl:variable name="nav" select="dp:getDocument('pages')" />
```

Loads `xmldb://<docref>/<xpath>`. An empty `docref` yields an empty node-set, so
a missing reference does not abort the transform. Prefer this or
`dp:transformDoc()` over a php callback that returns a document; see
[Xslt Streams](@ref xslt-streams) for why.

## References and the file library     {#xslt-functions-references}

| Function | Description |
|---|---|
| `dp:getRef(url, lang, absolute, hash)` | resolves any reference to a url |
| `dp:getLibRef(url, absolute)` | the url of a `libref://` or `libid://` reference |
| `dp:getHashFromRef(url)` | the fragment (`#…`) of a reference |
| `dp:changesrc(src)` | rewrites `libref://` references inside an html attribute to relative urls |
| `dp:srcset(realSrc, sizes, ext, action, center)` | builds a `srcset` from a size list |
| `dp:fileinfo(path, extended)` | the file information of a reference as xml |
| `dp:filesInFolder(folderId)` | the file information of all files in a folder |
| `dp:urlinfo(url)` | analysis of an external url |
| `dp:includeUnparsed(path)` | the raw content of a file below `lib/` |
| `dp:fileinfoFunc(path, extended)` | **legacy** callback variant of `dp:fileinfo()` |

### `dp:getRef()`     {#xslt-functions-getref}

The one function to use for any reference in a template:

```xsl
<xsl:attribute name="href"><xsl:value-of select="dp:getRef(@href)" /></xsl:attribute>
```

It dispatches on the prefix: `libid://` and `libref://` go to `dp:getLibRef()`,
`pageref://` to `dp:getPageRef()` (keeping the fragment), `mailto:` through
`dp:replaceEmailChars()`, anything else is returned unchanged. That makes it
safe to pass a reference of unknown type.

`dp:getLibRef()` and `dp:getPageRef()` are the underlying functions. Both
resolve against the **current path** of the running transform, so a
subdocument — which has no page path — gets urls relative to the base url.
`absolute` accepts `true`, `false` or `relative`; when it is not set, the link
mode of the running transform decides (see below).

### `dp:fileinfo()`     {#xslt-functions-fileinfo}

```xsl
<xsl:apply-templates select="dp:fileinfo(@src)/file" />
```

Loads `fileinfo://ref/<reference>`. The result is always a valid `<file>`
element: a lookup that fails, a database error or a broken file record is
reported as `exists="false"` and logged, instead of ending the transform.

`extended` is kept for source compatibility only. The information comes from the
database, so there is no basic and extended variant and the argument has no
effect.

## Subdocuments     {#xslt-functions-subdocs}

| Function | Description |
|---|---|
| `dp:transformDoc(docId, lang, subtype)` | a transformed subdocument |
| `dp:transformDocFunc(docId, lang, subtype)` | **legacy** callback variant |

### `dp:transformDoc()`     {#xslt-functions-transformdoc}

```xsl
<xsl:apply-templates select="dp:transformDoc($currentPagedataId, $currentLang, 'content')/content/*" mode="subdoc" />
```

| Argument | Meaning |
|---|---|
| `docId` | a document id or a document name (`pages`) |
| `lang` | the language, defaults to `$currentLang` |
| `subtype` | the subdocument type: `content`, `nav`, `teaser`, … |

The url is `transformed://doc/<docId>/<lang>/<subtype>`; empty arguments become
the markers `none` and `empty`. **An empty subtype means the whole document** —
the page template — not a fragment. Name the subtype when you want a fragment.

The result is cached per subtype and per url, so the same subdocument requested
twice in one page is transformed once. Subdocuments run inside the transform
that asked for them; the rules they have to follow are in
[Xslt Templates](@ref xslt-templates).

`dp:transformDocFunc()` returns a `DOMDocument` from a php callback. That hands
libxslt a node-set it did not build and crashes the xpath dispatcher on some
libxml2 versions. It is kept only for stylesheets that still call it.

## Link mode     {#xslt-functions-linkmode}

| Function | Description |
|---|---|
| `dp:setUseAbsolutePaths()` | make links absolute, turn the base url off |
| `dp:getUseAbsolutePaths()` | whether links are absolute |
| `dp:setUseBaseUrl()` | keep the base url, turn absolute paths off |
| `dp:getUseBaseUrl()` | whether links keep the base url |
| `dp:useBaseUrl()` | alias of `dp:setUseBaseUrl()` |

These mutate the state of the **running** transform, which is why a
subdocument can switch to absolute links without affecting the page around it.
They are meant to be called from a template that wraps the rest of the output,
so the mode applies to everything rendered after the call.

The default for a page follows the transformer's configuration; a subdocument
starts with the base url on and absolute paths off, because it has no page path
to relativise against.

## Escaping and text     {#xslt-functions-escaping}

| Function | Description |
|---|---|
| `dp:phpEscape(arg)` | `var_export()` |
| `dp:jsEscape(arg)` | `json_encode()` for javascript |
| `dp:cssEscape(arg)` | escapes a value for a css identifier or url |
| `dp:replaceEmailChars(email)` | replaces `@`, `.`, `-`, `_` with spoken words, per language |
| `dp:atomizeText(text)` | splits text into `<span>` elements, one per word |
| `dp:formatDate(date, format)` | formats a date, defaults to the current time |
| `dp:color(name, colorscheme)` | the value of a named color in a colorscheme |

`dp:replaceEmailChars()` and `dp:color()` read the language and the colorscheme
of the running transform. `dp:color()` looks in the named colorscheme first and
falls back to the default one, and returns lowercase hex.

## Index     {#xslt-functions-index}

| Function | Topic |
|---|---|
| `dp:atomizeText` | [Escaping and text](#xslt-functions-escaping) |
| `dp:autokeywords` | [Language](#xslt-functions-language) |
| `dp:changesrc` | [References](#xslt-functions-references) |
| `dp:choose` | [Values](#xslt-functions-values) |
| `dp:color` | [Escaping and text](#xslt-functions-escaping) |
| `dp:cssEscape` | [Escaping and text](#xslt-functions-escaping) |
| `dp:fileinfo` | [References](#xslt-functions-references) |
| `dp:fileinfoFunc` | [References](#xslt-functions-references) (legacy) |
| `dp:filesInFolder` | [References](#xslt-functions-references) |
| `dp:formatDate` | [Escaping and text](#xslt-functions-escaping) |
| `dp:getDocument` | [Pages](#xslt-functions-pages) |
| `dp:getHashFromRef` | [References](#xslt-functions-references) |
| `dp:getLibRef` | [References](#xslt-functions-references) |
| `dp:getPage` | [Pages](#xslt-functions-pages) |
| `dp:getPageByDocName` | [Pages](#xslt-functions-pages) |
| `dp:getPageIdFromRef` | [Pages](#xslt-functions-pages) |
| `dp:getPageMeta` | [Pages](#xslt-functions-pages) |
| `dp:getPageNode` | [Pages](#xslt-functions-pages) |
| `dp:getPageRef` | [References](#xslt-functions-references) |
| `dp:getRef` | [References](#xslt-functions-references) |
| `dp:getUseAbsolutePaths` | [Link mode](#xslt-functions-linkmode) |
| `dp:getUseBaseUrl` | [Link mode](#xslt-functions-linkmode) |
| `dp:getpage` | [Pages](#xslt-functions-pages) (deprecated) |
| `dp:hasLangContent` | [Language](#xslt-functions-language) |
| `dp:includeUnparsed` | [References](#xslt-functions-references) |
| `dp:isListCharacter` | [Values](#xslt-functions-values) |
| `dp:jsEscape` | [Escaping and text](#xslt-functions-escaping) |
| `dp:nodetostring` | [Values](#xslt-functions-values) |
| `dp:pageHasLang` | [Language](#xslt-functions-language) |
| `dp:pageVisible` | [Language](#xslt-functions-language) |
| `dp:phpEscape` | [Escaping and text](#xslt-functions-escaping) |
| `dp:replaceEmailChars` | [Escaping and text](#xslt-functions-escaping) |
| `dp:setUseAbsolutePaths` | [Link mode](#xslt-functions-linkmode) |
| `dp:setUseBaseUrl` | [Link mode](#xslt-functions-linkmode) |
| `dp:srcset` | [References](#xslt-functions-references) |
| `dp:tolower` | [Values](#xslt-functions-values) |
| `dp:transformDoc` | [Subdocuments](#xslt-functions-subdocs) |
| `dp:transformDocFunc` | [Subdocuments](#xslt-functions-subdocs) (legacy) |
| `dp:urlencode` | [Values](#xslt-functions-values) |
| `dp:urlinfo` | [References](#xslt-functions-references) |
| `dp:useBaseUrl` | [Link mode](#xslt-functions-linkmode) |
| `dp:value` | [Values](#xslt-functions-values) |
