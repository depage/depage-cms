Developer Documentation      {#developer}

============

[TOC]

This area documents how depage-cms works internally. It is written for people
who change the library, a project's stylesheets, or the transform pipeline —
not for editors or integrators, who should start at the user documentation
(`Docs/en/`, `Docs/de/`).

The pages are English only.

## Overview     {#developer-overview}

| Page | Content |
|---|---|
| [Transform Pipeline](@ref transform-pipeline) | how a page becomes html: resolution, stylesheets, subdocuments, caches, invalidation |
| [Xslt Templates](@ref xslt-templates) | how a project's stylesheets are laid out and assembled, including subdocuments |
| [Xslt Functions](@ref xslt-functions) | reference of the `dp:` functions, grouped by topic |
| [Transform Context](@ref transform-context) | the per-invocation state of one transform and the rules for adding new state |
| [Xslt Streams](@ref xslt-streams) | the url schemes a stylesheet can load documents from, and the rules for their urls |
| [Transform Cache](@ref transform-cache) | what is cached, under which key, and how a change invalidates it |
| [Debugging](@ref transform-debugging) | the trace, the failure log, and how to read both |

## Ground rules     {#developer-ground-rules}

A short list of the mistakes that cost the most time in this codebase. The
detailed explanation is in the page given in brackets.

- Transform state belongs to a `TransformContext`, not to `Transformer`.
  Subdocuments run nested inside the page that pulled them in, so shared state
  leaks from the inner transform to the outer one.
  ([Transform Context](@ref transform-context))
- There is exactly one `XsltFunctions` per transformer, because
  `FuncDelegate`'s function table is static and shared by every processor.
  ([Transform Context](@ref transform-context))
- `xmldb://pages` is loaded in two variants: with the `@status` of the active
  url for the page, and without it for subdocuments. They are cached
  separately. ([Xslt Streams](@ref xslt-streams))
- A page and its subdocuments are compiled into one stylesheet each, so the
  last `match="/"` wins. A second root template silently replaces the page
  shell. ([Xslt Templates](@ref xslt-templates))
- A subdocument must not assume a page path, read `@status` or clear caches: it
  runs inside the transform that asked for it.
  ([Xslt Templates](@ref xslt-templates))
- Never return a `DOMDocument` from a php callback used from `select=`: libxslt
  crashes evaluating a node-set it did not build. Use a stream.
  ([Xslt Streams](@ref xslt-streams))
- Never clear the transform cache from inside a subdocument transform; it runs
  inside the page transform. ([Transform Cache](@ref transform-cache))

## Contributing notes     {#developer-contributing}

- `vendor/` is not in the repository. `composer install` or
  `composer dump-autoload` regenerates the classmap, which is how a new class
  under `lib/` becomes autoloadable.
- Run the tests with `make test`. They must not need a database: fake the
  collaborators instead of building a real project. See
  [Transform Cache](@ref transform-cache) for an example of a stream test.
- Errors are logged in every environment. Traces are separate and opt-in
  ([Debugging](@ref transform-debugging)).
