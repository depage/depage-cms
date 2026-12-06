/*
 * vite.config.ts
 *
 * Builds the javascript bundle for the cms interface:
 *
 *   src/js/main.js -> public/assets/js/interface.js
 *
 * The output keeps the name and location that html.tpl expects, so no
 * php/template changes are needed. Run "bun run build" to build,
 * "bun run watch" to rebuild on changes.
 */
import { defineConfig } from "vite";
import { fileURLToPath } from "node:url";
import { resolve } from "node:path";

const root = fileURLToPath(new URL(".", import.meta.url));

export default defineConfig({
    // use relative urls for the generated chunks, the cms is not served
    // from the webserver root necessarily (same as vite.css.config.ts)
    base: "./",
    resolve: {
        alias: {
            // the jquery-free htmlform module ships with the composer
            // package depage/htmlform
            "@depage/htmlform": resolve(root, "vendor/depage/htmlform/src/htmlform.js"),
            // the jstree plugins do require("jstree")
            "jstree": resolve(root, "src/js/jstree/jstree.js"),
            // custom lodash build that ships with htmlform
            "lodash": resolve(root, "vendor/depage/htmlform/lib/js/lodash.custom.min.js"),
        },
    },
    // the repository has a public/ directory, but it is the docroot and not
    // vite's static asset directory: without this vite would copy the whole
    // docroot into the build output on every run
    publicDir: false,
    build: {
        outDir: "public/assets/js",
        emptyOutDir: false,
        sourcemap: true,
        rollupOptions: {
            input: {
                interface: resolve(root, "src/js/main.js"),
            },
            output: {
                // output an es module, loaded via <script type="module">
                format: "es",
                entryFileNames: "[name].js",
            },
        },
    },
});
