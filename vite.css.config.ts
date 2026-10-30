/*
 * vite.css.config.ts
 *
 * Builds the css for the cms interface:
 *
 *   src/sass/interface.scss -> www/framework/Cms/css/interface.css
 *
 * Sass load paths are configured so that the scss files can import from
 * framework/shared and from the htmlform vendor package without long
 * relative paths.
 */
import { defineConfig } from "vite";
import { fileURLToPath } from "node:url";
import { resolve } from "node:path";

const root = fileURLToPath(new URL(".", import.meta.url));

export default defineConfig({
    // use relative urls in the css, the cms is not served from the
    // webserver root necessarily
    base: "./",
    css: {
        preprocessorOptions: {
            scss: {
                loadPaths: [
                    resolve(root, "www/framework/shared"),
                    resolve(root, "www/vendor/depage/htmlform/lib/sass"),
                ],
                // silence warnings for legacy sass patterns used in the
                // old stylesheets; migrating @import to @use, lighten/
                // darken to color.adjust etc. is a separate task
                silenceDeprecations: [
                    "import",
                    "global-builtin",
                    "color-functions",
                    "slash-div",
                ],
                // compress with dart-sass itself, like the old Makefile
                // did; the vite minifiers stumble over old IE hacks
                // (*display, *zoom) in the shared mixins
                style: "compressed",
            },
        },
    },
    build: {
        outDir: "www/framework/Cms",
        emptyOutDir: false,
        sourcemap: true,
        cssMinify: false,
        rollupOptions: {
            input: {
                interface: resolve(root, "src/sass/interface.scss"),
            },
            output: {
                assetFileNames: (assetInfo) => {
                    // the css entry lands in css/, url() assets like
                    // icon_sprite.svg next to the other cms images; the
                    // css-relative url stays ../images/... as before
                    if (assetInfo.name?.endsWith(".css")) {
                        return "css/[name][extname]";
                    }
                    return "images/[name][extname]";
                },
            },
        },
    },
});
