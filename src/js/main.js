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
 * - htmlform libraries from vendor
 * - the cms interface files (xmldb, locale, jstree and plugins, spectrum)
 * - interface.js itself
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

// {{{ htmlform libraries
import "../../www/vendor/depage/htmlform/lib/js/validator.js";
import "../../www/vendor/depage/htmlform/lib/js/selectize.js";
import "../../www/vendor/depage/htmlform/lib/js/squire-raw.js";
import "../../www/vendor/depage/htmlform/lib/js/purify.js";
import "../../www/vendor/depage/htmlform/lib/js/effect.js";
// }}}

// {{{ cms interface
import "./xmldb.js";
import "./locale.js";

import "./jstree/jstree.js";
import "./jstree/jstree.contextmenu.js";
import "./jstree/jstree.dnd.js";
import "./jstree/jstree.search.js";
import "./jstree/jstree.sort.js";
import "./jstree/jstree.state.js";
import "./jstree/jstree.focus.js";
import "./jstree/jstree.toolbar.js";
import "./jstree/jstree.nodeActions.js";
import "./jstree/jstree.nodeNavigation.js";
import "./jstree/jstree.nodeTypes.js";
import "./jstree/jstree.deltaUpdates.js";
import "./jstree/jstree.types.js";
import "./jstree/jstree.unique.js";
import "./jstree/vakata-jstree.js";

import "./depage.jstree.js";
import "./spectrum.js";

import "./interface.js";
// }}}

// {{{ globals for modules that were loaded as classic scripts before
//
// the UMD versions of squire and purify export themselves instead of
// setting globals when bundled, but effect.js references them as globals
import Squire from "../../www/vendor/depage/htmlform/lib/js/squire-raw.js";
import DOMPurify from "../../www/vendor/depage/htmlform/lib/js/purify.js";

window.Squire = Squire;
window.DOMPurify = DOMPurify;
// }}}
