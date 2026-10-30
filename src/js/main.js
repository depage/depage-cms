/*
 * main.js
 *
 * Bundle entry for the depage-cms interface.
 *
 * Imports the legacy script files in the same order in which they were
 * previously loaded through the @require comments that
 * \Depage\Html\Html::includeJs() used to resolve, i.e.:
 *
 * - jquery and globals setup
 * - shared libraries and depage jquery plugins from src/js/shared
 * - depage.jstree.js, which pulls in locale, xmldb, the jstree core
 *   and its plugins
 * - spectrum and interface.js itself
 *
 * Form enhancement (validation, autosave, richtext, selects) comes from
 * the jquery-free "@depage/htmlform" module, imported by interface.js.
 */

// must come first: sets window.jQuery, window.$ and window._
import "./globals.js";

// {{{ shared libraries
import "./shared/jquery-sortable.js";

import "./shared/depage-jquery-plugins/depage-details.js";
import "./shared/depage-jquery-plugins/depage-growl.js";
import "./shared/depage-jquery-plugins/depage-live-filter.js";
import "./shared/depage-jquery-plugins/depage-live-help.js";
import "./shared/depage-jquery-plugins/depage-markerbox.js";
import "./shared/depage-jquery-plugins/depage-tooltip.js";
import "./shared/depage-jquery-plugins/depage-shy-dialogue.js";
import "./shared/depage-jquery-plugins/depage-uploader.js";
// }}}

// {{{ cms interface
import "./depage.jstree.js";
import "./spectrum.js";

import "./interface.js";
// }}}
