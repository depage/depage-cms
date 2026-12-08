/*
 * vite.css.config.ts
 *
 * Builds the css for the cms interface:
 *
 *   src/sass/interface.scss -> public/assets/css/interface.css
 *
 * Sass load paths are configured so that the scss files can import from
 * the htmlform vendor package without long
 * relative paths.
 */
import { defineConfig } from "vite";
import { fileURLToPath } from "node:url";
import { resolve } from "node:path";

const root = fileURLToPath(new URL(".", import.meta.url));

export default defineConfig({
    // the repository has a public/ directory, but it is the docroot and not
    // vite's static asset directory: without this vite would copy the whole
    // docroot into the build output on every run
    publicDir: false,
    // use relative urls in the css, the cms is not served from the
    // webserver root necessarily
    base: "./",
    css: {
        preprocessorOptions: {
            scss: {
                loadPaths: [
                    resolve(root, "vendor/depage/htmlform/src/sass"),
                    // allow @import "@melloware/coloris/dist/coloris.css"
                    resolve(root, "node_modules"),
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
            },
        },
    },
    build: {
        outDir: "public/assets",
        emptyOutDir: false,
        sourcemap: true,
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
