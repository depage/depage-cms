Xslt Templates      {#xslt-templates}

==============

[TOC]

This page describes how a project's stylesheets are laid out and how the
transform assembles them, including the subdocuments a page pulls into itself.
The reference of the individual functions is
[Xslt Functions](@ref xslt-functions); the caches involved are described in
[Transform Pipeline](@ref transform-pipeline) and
[Transform Cache](@ref transform-cache).

## What a template is     {#xslt-templates-what}

A template is a directory below `xslt/` in a project that contains stylesheets
directly:

```
<project>/xslt/
├── html/          a template
│   ├── _/         shared stylesheets
│   ├── content/   a subdocument type
│   ├── nav/       a subdocument type
│   └── teaser/    a subdocument type
├── atom/          a template
├── css/           a template
├── sitemap/       a template
└── debug/         a template
```

`Project::getXslTemplates()` lists a directory as a template when it contains
`*.xsl` directly. That is why `html/_/` and `html/content/` are not templates
of their own: they belong to `html`.

A template is chosen per request (the preview url names it), and the transform
cache keys are per template, so the templates of one project do not invalidate
each other.

## The directory layout     {#xslt-templates-layout}

| Path | Compiled into |
|---|---|
| `xslt/<template>/_/*.xsl` | **every** subtype of that template |
| `xslt/<template>/*.xsl` | the page (subtype `_`) |
| `xslt/<template>/<subtype>/*.xsl` | that subdocument type only |

The `_` directory holds what a page and its subdocuments both need: the shared
helpers, the import of the framework stylesheets, the image and headline
helpers. Everything in it is compiled into every stylesheet of the template, so
it must not depend on page-only variables.

`getXsltTemplate()` builds the file list for a subtype as

```
glob("<template>/_/*.xsl")  +  glob("<template>/<subtype or empty>/*.xsl")
```

For the page the second glob is the template directory itself, for a subdocument
it is that subtype's directory. Only `*.xsl` directly in those directories is
picked up — **subdirectories below the subtype directory are not**, so a
`content/sections/` directory would silently not be compiled.

## How the stylesheet is assembled     {#xslt-templates-assembly}

The selected files are combined into **one** stylesheet:

- a generated `<xsl:stylesheet>` element declares the namespaces and the
  `extension-element-prefixes`,
- the framework's `functions.xsl` is included first (that is where the
  `dp:` functions and the `xsl:key` indexes come from),
- every selected file is then added as an `xsl:include`, shared files first.

The compiled file is cached as

```
cache/xslt/<project>/<template>/<previewType>_<subtype>_<hash>.xsl
```

where the hash is `sha1()` over the file paths. It is regenerated when the hash
changes or when one of the source files is newer. Regeneration clears the whole
transform cache, because a template change can change the output of every page.

### One root template per set     {#xslt-templates-root}

Because every file is `xsl:include`d into one stylesheet, and XSLT lets several
templates match the same pattern, **the last `match="/"` wins**.

A page must therefore have exactly one root template in its file set — the one
that emits `<html>`, `<head>` and `<body>` and applies the page content. If a
file in the page's directory also defines `match="/"`, it replaces the shell and
the page renders as that fragment: no `<html>`, no body, no error.

This is the usual reason a page suddenly has no body. Check the compiled file
list with a trace (see [Debugging](@ref transform-debugging)).

### Includes and imports     {#xslt-templates-includes}

`xsl:include` is only allowed as the first child of `<xsl:stylesheet>`. The
generator therefore adds the framework functions and the project files **before**
the parameters and variables it declares itself. A project file that adds
`<xsl:include>` of its own has to follow the same rule, or libxslt ignores it.

## Parameters available to a template     {#xslt-templates-params}

`transformDoc()` sets these for a page:

| Parameter | Content |
|---|---|
| `currentLang` | the language of the request |
| `currentPageId` | the page id (`@db:id` of the tree node) |
| `currentPagedataId` | the document that holds the page content |
| `currentPath` | the url of the page, used to relativise links |
| `currentContentType`, `currentEncoding` | `text/html`, `UTF-8` |
| `projectName`, `depageVersion`, `depageIsLive`, `depagePreviewType` | context about the run |
| `baseUrl`, `baseUrlStatic` | the base urls of the installation |
| `currentColorscheme` | set when a colourscheme is requested in the preview |

`transformSubdoc()` sets the same list, with two differences:

- `currentPath` is **empty**. A subdocument is not rendered against a page url,
  so its links are made relative to the base url.
- there is no `currentPageId` and no `currentColorscheme`.

The language of a subdocument is its own, so `currentLang` can differ from the
page's. Everything that depends on the language or the path therefore has to
read the running transform's state — see
[Transform Context](@ref transform-context).

## Subdocuments     {#xslt-templates-subdocs}

A stylesheet pulls in a subdocument with

```xsl
<xsl:apply-templates select="dp:transformDoc($docId, $currentLang, 'nav')/nav/*" mode="subdoc" />
```

`dp:transformDoc()` loads `transformed://doc/<docId>/<lang>/<subtype>`, which
runs `transformSubdoc()` and caches the result under the subtype's own key. The
usual split in a project is

| Subtype | Purpose |
|---|---|
| `content` | the content of a page, so the shell stays small |
| `nav` | the navigation, read from the pages tree |
| `teaser` | a teaser of another page |

### Why subdocuments exist     {#xslt-templates-subdocs-why}

Each subtype is cached separately, and the cache is invalidated per dependency
([Transform Cache](@ref transform-cache)). That is what makes the split worth
the extra transform:

- renaming a page changes the pages tree, which invalidates the page and the
  navigation that reads it;
- the content of a page normally depends only on its own document, so it
  **survives** the rename and is not re-rendered.

Relativising links happens in the main transform, which is why the subdocuments
can stay small and independent.

### Rules for a subdocument     {#xslt-templates-subdocs-rules}

A subdocument runs **inside** the transform that asked for it. It must therefore

- not assume a page path (`currentPath` is empty) or a page id;
- not read `@status` from the pages tree — only the page transform receives a
  tree with status (see [Xslt Streams](@ref xslt-streams));
- not clear caches or reset the stream documents: that would discard the state of
  the transform that is still running;
- define its own root template (`match="/"`) in its own directory, and nothing
  else, so the set has exactly one root.

Nested subdocuments are fine: a teaser page can pull in the teaser of another
page. Each level pushes its own state, so the outer transform keeps its values.

### An empty subtype     {#xslt-templates-subdocs-empty}

`dp:transformDoc($docId, $lang)` without a subtype means **the whole document**,
i.e. the page template. It does not mean `content`, and it does not mean "no
subtype" in the sense of an empty directory: an empty subtype resolves to the
same file set as the page.

If you want a fragment, name the subtype.

## Adding a subtype     {#xslt-templates-new}

1. Create `xslt/<template>/<subtype>/`.
2. Add a stylesheet with a root template:

   ```xsl
   <xsl:template match="/">
       <content>
           <xsl:apply-templates select="/pg:page_data/*"/>
       </content>
   </xsl:template>
   ```

3. Call it from the page with `dp:transformDoc($currentPagedataId, $currentLang,
   '<subtype>')`.
4. The new subtype gets its own cache key, so nothing already cached is reused.

Keep the shared helpers in `_` so both the page and the new subtype can use
them; a file that only the subtype needs belongs in the subtype directory.

## Common mistakes     {#xslt-templates-mistakes}

| Symptom | Cause |
|---|---|
| a page renders without `<html>` and without a body | a second `match="/"` in the page's file set |
| a page renders without a body after a rename | the pages document was served without `@status` ([Xslt Streams](@ref xslt-streams)) |
| a stylesheet change has no effect | the compiled stylesheet is cached. It is regenerated when a **listed** source file is newer or when the file list changes — a file added to a subdirectory is not listed, so it is never compiled |
| a subdocument shows the wrong language or links | the template read transformer state instead of the running context ([Transform Context](@ref transform-context)) |
| a fragment appears where a page should be | an empty or missing subtype in `dp:transformDoc()` |
