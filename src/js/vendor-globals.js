/*
 * vendor-globals.js
 *
 * Sets globals for the UMD versions of squire and purify: they export
 * themselves instead of setting globals when bundled, but effect.js
 * references them as globals.
 *
 * This module must be imported before effect.js: effect.js registers
 * extensions on Squire.prototype in a top level
 * `if (typeof Squire !== 'undefined')` block. With classic scripts that
 * check passed because squire was loaded through its own <script> tag
 * first; with es module bundling all imports are evaluated before the
 * entry module's body runs, so the globals have to be set by a module
 * that is evaluated before effect.js.
 */

import Squire from "../../www/vendor/depage/htmlform/lib/js/squire-raw.js";
import DOMPurify from "../../www/vendor/depage/htmlform/lib/js/purify.js";

window.Squire = Squire;
window.DOMPurify = DOMPurify;
