/*
 * globals.js
 *
 * Sets up the globals that the legacy (non-module) libraries expect.
 * This must be the first module imported by the bundle entry, so that
 * window.jQuery / window.$ are defined before any plugin file runs.
 *
 * The UMD builds of jquery and lodash do not attach themselves to
 * window when loaded through a module bundler, so we do it here.
 */
import jQuery from "jquery";
import lodash from "lodash";

window.jQuery = window.$ = jQuery;
window._ = lodash;
