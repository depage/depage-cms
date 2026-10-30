/*
 * vite.config.ts
 *
 * Builds the javascript bundle for the cms interface:
 *
 *   src/js/main.js -> www/framework/Cms/js/interface.js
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
    resolve: {
        alias: {
            // keep using jQuery 1.12.3 from framework/shared; the UMD
            // libraries (jstree, spectrum, selectize, ...) do require("jquery")
            "jquery": resolve(root, "www/framework/shared/jquery-1.12.3.min.js"),
            // the jstree plugins do require("jstree")
            "jstree": resolve(root, "src/js/jstree/jstree.js"),
            // custom lodash build that ships with htmlform
            "lodash": resolve(root, "www/vendor/depage/htmlform/lib/js/lodash.custom.min.js"),
        },
    },
    build: {
        outDir: "www/framework/Cms/js",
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
