/*
 * @file    js/clipboard.js
 *
 * clipboard helpers shared by the interface and the tree
 *
 * copyright (c) 2026 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

// {{{ copyToClipboard()
/**
 * Copies a text to the system clipboard, using the async clipboard api
 * where available and falling back to a hidden textarea for older
 * browsers.
 *
 * @param text the text to copy
 */
export function copyToClipboard(text) {
    if (typeof navigator.clipboard !== 'undefined') {
        // Clipboard API
        navigator.clipboard.writeText(text);
    } else if (window.clipboardData && window.clipboardData.setData) {
        // IE specific code path to prevent textarea being shown while dialog is visible.
        return window.clipboardData.setData("Text", text);
    } else if (document.queryCommandSupported && document.queryCommandSupported("copy")) {
        var textarea = document.createElement("textarea");
        textarea.textContent = text;
        textarea.style.position = "fixed";  // Prevent scrolling to bottom of page in MS Edge.
        document.body.appendChild(textarea);
        textarea.select();
        try {
            return document.execCommand("copy");  // Security exception may be thrown by some browsers.
        } catch (ex) {
            console.warn("Copy to clipboard failed.", ex);
            return false;
        } finally {
            document.body.removeChild(textarea);
        }
    }
}
// }}}

// vim:set ft=javascript sw=4 sts=4 fdm=marker :