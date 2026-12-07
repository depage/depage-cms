/**
 * @file    depage-jstree
 *
 * Depage jstree - wraps the jstree in the depage namespace adding custom configuration and functionality.
 *
 * @copyright (c) 2006-2018 Frank Hellenkamp [jonas@depage.net]
 *
 * @author Frank Hellenkamp
 * @author Ben Wallis
 */

// must come first: the jstree plugins below read window.depageCMSlocale
// when they are evaluated
import "./locale.js";

import $ from "jquery";
import { Xmldb } from "./xmldb.js";
import { copyToClipboard } from "./clipboard.js";

// jstree core, plugins and helpers. The core must be evaluated first,
// the plugins register themselves on $.jstree when they are loaded.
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

(function($){

    if(!$.depage){
        $.depage = {};
    }

    var lang = $('html').attr('lang');
    var locale = depageCMSlocale[lang];

    var decodeEntities = (function() {
        // this prevents any overhead from creating the object each time
        var element = document.createElement('div');

        function decodeHTMLEntities (str) {
            if(str && typeof str === 'string') {
                // strip script/html tags
                str = str.replace(/<script[^>]*>([\S\s]*?)<\/script>/gmi, '');
                element.innerHTML = str;
                str = element.textContent;
                element.textContent = '';
            }

            return str;
        }

        return decodeHTMLEntities;
    })();

    /**
     * jstree
     *
     * @param el - file input
     * @param index
     * @param options
     */
    $.depage.jstree = function(el, index, options) {
        // To avoid scope issues, use 'base' instead of 'this' to reference this class from internal events and functions.
        var base = this;

        // Access to jQuery and DOM versions of element
        base.$el = $(el);
        base.el = el;

        base.projectName = "";
        base.docName = "";

        var baseUrl = $("base").attr("href");
        var xmldb;
        var jstree;
        var nodeToActivate = false;

        // Add a reverse reference to the DOM object
        base.$el.data("depage.jstree", base);

        // {{{ init()
        /**
         * Init
         *
         * Get the plugin options.
         *
         * @return void
         */
        base.init = function(){
            base.options = $.extend({}, $.depage.jstree.defaultOptions, options);

            xmldb = new Xmldb(baseUrl, base.$el.data("projectname"), base.$el.data("docname"));

            base.$el
                .on("ready.jstree", base.onReady)
                .on("rename_node.jstree", base.onRename)
                .on("delete_node.jstree", base.onDelete)
                .on("move_node.jstree", base.onMove)
                .on("copy_node.jstree", base.onCopy)
                .on("create_node.jstree", base.onCreate)
                .on("activate_node.jstree", base.onActivate)
                .on("refresh.jstree", base.onRefresh)
                .on("dblclick.jstree", ".jstree-anchor", base.onNodeDblClick);

            base.options.contextmenu.items = base.contextMenuItems;

            // init the tree
            jstree = base.$el.jstree(base.options).jstree(true);

            // cmd/ctrl-c and cmd/ctrl-v copy and paste the xml of the
            // selected node while the tree has focus; namespaced per tree, so
            // several trees do not stack handlers and destroy can remove it
            var ns = "depagejstree" + (base.el.id || "");
            $(document).on("keydown." + ns, base.onTreeKeydown);
            base.$el.on("destroy.jstree", function() {
                $(document).off("keydown." + ns, base.onTreeKeydown);
            });
        };
        // }}}

        // {{{ onTreeKeydown
        /**
         * Handle cmd/ctrl-c and cmd/ctrl-v while the tree has focus
         *
         * Only content trees are handled; in the other trees the browser's
         * own copy and paste keep working as before.
         *
         * @param e the keydown event
         */
        base.onTreeKeydown = $.proxy(function(e) {
            if (!base.isContentTree() || !base.hasFocus()) {
                return;
            }
            if (!(e.ctrlKey || e.metaKey) || e.shiftKey || e.altKey) {
                return;
            }

            // do not hijack the keys while the user types somewhere
            var $target = $(e.target);
            if ($target.is("input, textarea, select") || $target.closest("[contenteditable=true]").length > 0) {
                return;
            }

            var key = (e.key || "").toLowerCase();
            var node = jstree.get_selected(true)[0];

            if (key === "c") {
                if (!node || jstree.getNodeType(node).indexOf("sec:") !== 0) {
                    return;
                }

                e.preventDefault();
                base.copyNodeXml(node);
            } else if (key === "v") {
                if (!node) {
                    // nothing selected, paste into the root of the document
                    e.preventDefault();
                    base.pasteNodeXmlIntoRoot();

                    return;
                }

                e.preventDefault();
                base.pasteNodeXml(node);
            }
        }, base);
        // }}}

        // {{{ hasFocus
        /**
         * Whether this tree is the one the user is currently working in
         *
         * @return bool
         */
        base.hasFocus = function() {
            if (!base.$el || !base.$el.length) {
                return false;
            }

            // the focus plugin marks the active tree, and the element has
            // the browser focus while one of its anchors is active
            return base.$el.hasClass("jstree-focus") || base.$el.is(":focus");
        };
        // }}}

        // {{{ onReady
        base.onReady = $.proxy(function(e, param) {
            var nodeId = base.$el.attr("data-selected-nodes");
            var node = jstree.get_node(nodeId);

            if (node) {
                jstree.activate_node(node);
            }
        }, base);
        // }}}
        // {{{ onRename
        base.onRename = $.proxy(function(e, param) {
            if (param.text == param.old) {
                return;
            }
            xmldb.renameNode(param.node.data.nodeId, decodeEntities(param.text));
            // @todo updated page status in pg-meta element

            jstree.disable_node(param.node);
        }, base);
        // }}}
        // {{{ onDelete
        base.onDelete = $.proxy(function(e, param) {
            var nodeId = param.node.id;
            var prevId = jstree.get_node(jstree.get_prev_dom(nodeId, true)).id;
            var nextId = jstree.get_node(jstree.get_next_dom(nodeId, true)).id;
            var parentId = jstree.get_parent(nodeId);

            // @todo add dialog to make sure you want to delete node
            // @todo select sibling/parent after node is deleted
            xmldb.deleteNode(param.node.data.nodeId);

            if (typeof prevId !== 'undefined') {
                jstree.activate_node(prevId);
            } else if (typeof nextId !== 'undefined') {
                jstree.activate_node(nextId);
            } else {
                jstree.activate_node(parentId);
            }
        }, base);
        // }}}
        // {{{ onMove
        base.onMove = $.proxy(function(e, param) {
            var nodeId = param.node.id;
            var prevId = jstree.get_node(jstree.get_prev_dom(nodeId, true)).id;
            var nextId = jstree.get_node(jstree.get_next_dom(nodeId, true)).id;
            var parentId = jstree.get_parent(nodeId);

            if (typeof prevId !== 'undefined') {
                xmldb.moveNodeAfter(nodeId, prevId);
            } else if (typeof nextId !== 'undefined') {
                xmldb.moveNodeBefore(nodeId, nextId);
            } else {
                xmldb.moveNodeIn(nodeId, parentId);
                jstree.open_node(parentId);
            }

            jstree.disable_node(param.node);
        }, base);
        // }}}
        // {{{ onCopy
        base.onCopy = $.proxy(function(e, param) {
            var originalId = param.original.data.nodeId;
            var nodeId = param.node.id;
            var prevId = jstree.get_node(jstree.get_prev_dom(nodeId, true)).id;
            var nextId = jstree.get_node(jstree.get_next_dom(nodeId, true)).id;
            var parentId = jstree.get_parent(nodeId);

            if (typeof prevId !== 'undefined') {
                xmldb.copyNodeAfter(originalId, prevId, base.afterCreate);
            } else if (typeof nextId !== 'undefined') {
                xmldb.copyNodeBefore(originalId, nextId, base.afterCreate);
            } else {
                xmldb.copyNodeIn(originalId, parentId, base.afterCreate);
                jstree.open_node(parentId);
            }

            jstree.disable_node(param.node);
        }, base);
        // }}}
        // {{{ onCreate
        base.onCreate = $.proxy(function(e, param) {
            var nodeId = param.node.id;
            var prevId = jstree.get_node(jstree.get_prev_dom(nodeId, true)).id;
            var nextId = jstree.get_node(jstree.get_next_dom(nodeId, true)).id;
            var parentId = jstree.get_parent(nodeId);

            if (typeof prevId !== 'undefined') {
                xmldb.createNodeAfter(param.node.li_attr.newNodeId, prevId, base.afterCreate, param.node.li_attr.xmlTemplateData);
            } else if (typeof nextId !== 'undefined') {
                xmldb.createNodeBefore(param.node.li_attr.newNodeId, nextId, base.afterCreate, param.node.li_attr.xmlTemplateData);
            } else {
                jstree.open_node(parentId);
                xmldb.createNodeIn(param.node.li_attr.newNodeId, parentId, base.afterCreate, param.node.li_attr.xmlTemplateData);
            }

            jstree.disable_node(param.node);
        }, base);
        // }}}
        // {{{ afterCreate
        base.afterCreate = $.proxy(function(data) {
            if (data.status) {
                nodeToActivate = data.id;
            }
        }, base);
        // }}}
        // {{{ onRefresh
        base.onRefresh = $.proxy(function(e, param) {
            if (nodeToActivate) {
                var node = jstree.get_node(nodeToActivate);
                if (!node) return;

                var nodeType = node.li_attr.rel;

                jstree.activate_node(node);
                jstree.open_node(node);
                if (nodeType == "pg:page" || nodeType == "pg:folder" || nodeType == "proj:folder" || nodeType == "proj:colorscheme") {
                    jstree.edit(node);
                }
                nodeToActivate = false;
            }
        }, base);
        // }}}
        // {{{ onActivate
        base.onActivate = $.proxy(function(e, param) {
            nodeToActivate = false;
        }, base);
        // }}}
        // {{{ onNodeDblClick
        base.onNodeDblClick = $.proxy(function(e, param) {
            var $target = $(e.target);
            var $label;

            if ($(e.target).hasClass("jstree-icon")) {
                jstree.toggle_node(e.target);

                return;
            } else if ($(e.target).hasClass("hint")) {
                $target = $target.parent();
            }

            if (window.matchMedia("(max-width: 765px)").matches) {
                $target.parent().children(".jstree-node-navigation").click();
            } else {
                setTimeout(function() {
                    jstree.edit($target);
                }, 50);
            }

        }, base);
        // }}}

        // {{{ contextMenuItems
        base.contextMenuItems = function(o, cb) {
            var inst = jstree;

            var defaultItems = {
                create : {
                        "separator_after": true,
                        "label": locale.create,
                        "action": false,
                        "submenu": inst.getCreateMenu(inst, inst.getAvailableNodesFor(o), inst.insertCallback(o, "last"))
                },
                rename: {
                    "label": locale.rename,
                    "_disabled": function(data) {
                        var obj = inst.get_node(data.reference);

                        return !inst.check("rename_node", data.reference, inst.get_parent(data.reference), "");
                    },
                    "action": function (data) {
                        var obj = inst.get_node(data.reference);
                        inst.edit(obj);
                    }
                },
                duplicate: {
                    "label": locale.duplicate,
                    "action": function (data) {
                        var obj = inst.get_node(data.reference);

                        inst.copy_node(obj, obj, "after");
                    }
                },
                remove: {
                    "label": locale.delete,
                    "_disabled": function(data) {
                        var obj = inst.get_node(data.reference);

                        return !inst.check("delete_node", data.reference, inst.get_parent(data.reference), "");
                    },
                    "action": function (data) {
                        var obj = inst.get_node(data.reference);

                        inst.askDelete(obj);
                    }
                },
                copy: {
                    "label": locale.copy,
                    "_disabled": function (data) {
                        if (!base.isContentTree()) {
                            return false;
                        }

                        // in the content tree the xml clipboard is used, it
                        // only holds content nodes
                        return inst.getNodeType(inst.get_node(data.reference)).indexOf("sec:") !== 0;
                    },
                    "action": function (data) {
                        var obj = inst.get_node(data.reference);

                        if (base.isContentTree()) {
                            base.copyNodeXml(obj);

                            return;
                        }

                        if (inst.is_selected(obj)) {
                            inst.copy(inst.get_top_selected());
                        } else {
                            inst.copy(obj);
                        }
                    }
                },
                paste: {
                    "label": locale.paste,
                    "_disabled": function (data) {
                        if (base.isContentTree()) {
                            // the xml clipboard can be pasted where a content
                            // node may be placed; pasting on the meta node
                            // goes into the root
                            return !base.canContainContentNode(base.resolvePasteTarget(inst.get_node(data.reference)));
                        }

                        return !$.jstree.reference(data.reference).can_paste();
                    },
                    "action": function (data) {
                        var obj = inst.get_node(data.reference);

                        if (base.isContentTree()) {
                            base.pasteNodeXml(obj);

                            return;
                        }

                        inst.paste(obj);
                    }
                }
            };

            // cutting goes through the tree's own buffer, which only the
            // non-content trees still use for pasting
            if (!base.isContentTree()) {
                defaultItems.cut = {
                    "label": locale.cut,
                    "separator_before": true,
                    "action": function (data) {
                        var obj = inst.get_node(data.reference);

                        if (inst.is_selected(obj)) {
                            inst.cut(inst.get_top_selected());
                        } else {
                            inst.cut(obj);
                        }
                    }
                };
            }

            return defaultItems;
        };
        // }}}

        // {{{ getRootPasteXmlMenuItem
        /**
         * Build the paste item for the create menu at the end of the tree,
         * which pastes into the root node of the document
         *
         * @return object the context menu item
         */
        base.getRootPasteXmlMenuItem = function() {
            return {
                "label": locale.paste,
                "separator_before": true,
                "_disabled": function () {
                    return !base.isContentTree() || !base.canContainContentNode(jstree.get_node(base.$el));
                },
                "action": function () {
                    base.pasteNodeXmlIntoRoot();
                }
            };
        };
        // }}}

        // {{{ isContentTree
        /**
         * Whether the tree shows the content of a page or newsletter
         * document; the pages, library and colors trees do not.
         *
         * @return bool
         */
        base.isContentTree = function() {
            var docName = base.$el.data("docname");

            return docName !== "pages" && docName !== "lib" && docName !== "colors";
        };
        // }}}

        // {{{ canContainContentNode
        /**
         * Whether a content node (sec:*) may be placed in a node, checked
         * against the validParents of the tree settings
         *
         * @param obj the target node
         * @return bool
         */
        base.canContainContentNode = function(obj) {
            var targetType = (obj.li_attr && typeof obj.li_attr.rel !== "undefined") ? obj.li_attr.rel : base.$el.attr("rel");
            var settings;
            try {
                settings = JSON.parse(base.$el.attr("data-tree-settings"));
            } catch (e) {
                settings = {};
            }

            var validParents = (settings && settings.validParents) || {};
            for (var name in validParents) {
                if (name.indexOf("sec:") !== 0) continue;

                var allowedParents = validParents[name] || [];
                if (allowedParents.indexOf(targetType) !== -1 || allowedParents.indexOf('*') !== -1) {
                    return true;
                }
            }

            return false;
        };
        // }}}

        // {{{ copyNodeXml
        /**
         * Copy the xml of a content node to the system clipboard
         *
         * @param obj the node to copy
         */
        base.copyNodeXml = function(obj) {
            var nodeId = base.getNodeId(obj);

            if (!nodeId) {
                return;
            }

            xmldb.getNodeXml(nodeId, function(data) {
                if (data.status && data.xml) {
                    copyToClipboard(data.xml);
                }
            });
        };
        // }}}

        // {{{ getNodeId
        /**
         * Get the xml node id of a tree node. The root node is not part of
         * the tree model data, so its id is read from the tree element.
         *
         * @param obj the node
         * @return string|bool the xml node id, false if the node has none
         */
        base.getNodeId = function(obj) {
            if (obj && obj.data && obj.data.nodeId) {
                return obj.data.nodeId;
            }

            if (!obj || !jstree || obj.id === $.jstree.root) {
                // the root node (or no node at all)
                return base.$el.attr("data-node-id") || false;
            }

            // fall back to the node id stored in the rendered list item
            return jstree.get_node(obj, true).attr("data-node-id") || false;
        };
        // }}}

        // {{{ pasteNodeXmlIntoRoot
        /**
         * Paste xml into the root node of the document
         */
        base.pasteNodeXmlIntoRoot = function() {
            base.pasteNodeXml(jstree.get_node(base.$el));
        };
        // }}}

        // {{{ pasteNodeXml
        /**
         * Paste the xml from the system clipboard into a node
         *
         * The async clipboard api only returns content that the browser
         * itself copied, or that the user granted read access to. When the
         * browser refuses the read (firefox and safari do for content from
         * other applications) there is no way to ask the user for it in a
         * non-technical way, so the change is pointed out through the
         * keyboard shortcut instead.
         *
         * @param obj the node to paste into
         */
        base.pasteNodeXml = function(obj) {
            if (typeof navigator.clipboard === 'undefined' || typeof navigator.clipboard.readText !== 'function') {
                base.showPasteNotAvailable();

                return;
            }

            var target = base.resolvePasteTarget(obj);

            navigator.clipboard.readText().then(function(text) {
                base.pasteNodeXmlText(target, text);
            }).catch(function() {
                base.showPasteNotAvailable();
            });
        };
        // }}}

        // {{{ resolvePasteTarget
        /**
         * Resolve the node a paste goes into. The meta node cannot contain
         * anything and is selected first when the tree loads, so a paste
         * that targets it goes into the root of the document instead.
         *
         * @param obj the node the paste was invoked on
         * @return the node to paste into
         */
        base.resolvePasteTarget = function(obj) {
            if (!obj || !jstree) {
                return obj;
            }

            var node = jstree.get_node(obj);

            if (node && node.li_attr && node.li_attr.rel === "pg:meta") {
                return jstree.get_node(base.$el);
            }

            return node || obj;
        };
        // }}}

        // {{{ showPasteNotAvailable
        /**
         * Tell the user that the clipboard cannot be read by the browser and
         * that the keyboard shortcut has to be used instead
         */
        base.showPasteNotAvailable = function() {
            $.depage.growl(locale.paste, {
                message: locale.pasteXmlUseShortcut,
                backend: "html",
            });
        };
        // }}}

        // {{{ pasteNodeXmlText
        /**
         * Paste xml into a node
         *
         * @param obj the node to paste into
         * @param xml the xml to paste
         */
        base.pasteNodeXmlText = function(obj, xml) {
            var nodeId = base.getNodeId(obj);

            if (!nodeId) {
                return;
            }

            // validate on the client side before sending it to the server
            var error = base.validatePasteXml(obj, xml);
            if (error) {
                $.depage.growl(locale.paste, {
                    message: error,
                    backend: 'html'
                });

                return;
            }

            xmldb.pasteNodeXml(nodeId, xml, function(data) {
                if (data.status) {
                    nodeToActivate = data.id;
                } else {
                    $.depage.growl(locale.paste, {
                        message: data.error || locale.pasteXmlFailed,
                        backend: 'html'
                    });
                }
            });
        };
        // }}}

        // {{{ validatePasteXml
        /**
         * Check the xml to paste on the client side: it must be well-formed
         * and its root element must be an allowed child of the target node.
         * The server validates the xml again.
         *
         * @param obj the node to paste into
         * @param xml the xml to paste
         * @return string|null the error message, or null if the xml can be
         *         pasted
         */
        base.validatePasteXml = function(obj, xml) {
            var doc;
            try {
                doc = new DOMParser().parseFromString(xml, "text/xml");
            } catch (e) {
                return locale.pasteXmlInvalid;
            }

            var root = doc.documentElement;
            if (!root || root.nodeName === "parsererror" || doc.getElementsByTagName("parsererror").length > 0) {
                return locale.pasteXmlInvalid;
            }

            // the type of the pasted node is the qualified name of its root
            // element, e.g. "sec:article"
            var pastedType = root.prefix ? root.prefix + ":" + root.localName : root.localName;

            // only content nodes (sec:*) are pasted, like on the server
            if (pastedType.indexOf("sec:") !== 0) {
                return locale.pasteXmlNotAllowed;
            }

            // the type of the target node, like jstree.nodeTypes getNodeType()
            var targetType = (obj.li_attr && typeof obj.li_attr.rel !== "undefined") ? obj.li_attr.rel : base.$el.attr("rel");

            var settings;
            try {
                settings = JSON.parse(base.$el.attr("data-tree-settings"));
            } catch (e) {
                settings = {};
            }

            // the same check the create menu uses (jstree.nodeTypes
            // checkTypes): the valid parents of the pasted node type
            var validParents = (settings && settings.validParents) || {};
            var allowedParents = validParents[pastedType] || validParents['*'] || [];

            if (allowedParents.indexOf(targetType) === -1 && allowedParents.indexOf('*') === -1) {
                return locale.pasteXmlNotAllowed;
            }

            return null;
        };
        // }}}
        // }}}

        // go!
        base.init();
    };
    // }}}

    // defaultOptions {{{
    /**
     * Default Options
     *
     * @var object
     */
    $.depage.jstree.defaultOptions = {
        /**
         * Plugins
         *
         * The list of plugins to include
         */
        plugins: [
            "dnd",
            "contextmenu",

            // custom plugins
            "focus",
            "toolbar",
            "nodeActions",
            "nodeNavigation",
            "nodeTypes",
            "deltaUpdates",
        ],

        /**
         * Core
         */
        core: {
            animation : 100,
            multiple: false,
            dblclick_toggle: false,
            force_text: false,
            data: {
                url: function(node) {
                    var id = node.id != '#' ? node.id + '/' : '';
                    return this.element.attr("data-tree-url") + "nodes/" + id;
                },
            },
            keyboard: {
                'ctrl-space': function (e) {
                    // aria defines space only with Ctrl
                    e.type = "click";
                    $(e.currentTarget).trigger(e);
                },
                'enter': function (e) {
                    // enter
                    e.type = "click";
                    $(e.currentTarget).trigger(e);
                },
                'left': function (e) {
                    // left
                    e.preventDefault();
                    if(this.is_open(e.currentTarget)) {
                        this.close_node(e.currentTarget);
                    } else {
                        var o = this.get_parent(e.currentTarget);
                        if (o && o.id !== $.jstree.root) { this.get_node(o, true).children('.jstree-anchor').click(); }
                    }
                },
                'up': function (e) {
                    // up
                    e.preventDefault();
                    var o = this.get_prev_dom(e.currentTarget);
                    if (o && o.length) { o.children('.jstree-anchor').click(); }
                },
                'right': function (e) {
                    // right
                    e.preventDefault();
                    if(this.is_closed(e.currentTarget)) {
                            this.open_node(e.currentTarget, function (o) { this.get_node(o, true).children('.jstree-anchor').focus(); });
                    }
                    else if (this.is_open(e.currentTarget)) {
                            var o = this.get_node(e.currentTarget, true).children('.jstree-children')[0];
                            if(o) { $(this._firstChild(o)).children('.jstree-anchor').click(); }
                    }
                },
                'down': function (e) {
                    // down
                    e.preventDefault();
                    var o = this.get_next_dom(e.currentTarget);
                    if(o && o.length) { o.children('.jstree-anchor').click(); }
                },
                '*': function (e) {
                    // aria defines * on numpad as open_all - not very common
                    this.open_all();
                },
                'home': function (e) {
                    // home
                    e.preventDefault();
                    var o = this._firstChild(this.get_container_ul()[0]);
                    if(o) { $(o).children('.jstree-anchor').filter(':visible').click(); }
                },
                'end': function (e) {
                    // end
                    e.preventDefault();
                    this.element.find('.jstree-anchor').filter(':visible').last().click();
                },
                'delete': function (e) {
                    e.preventDefault();
                    this.askDelete(e.currentTarget);
                },
                'f2': function (e) {
                    // f2 - safe to include - if check_callback is false it will fail
                    e.preventDefault();
                    this.edit(e.currentTarget);
                }
            },
        },
        dnd: {
            inside_pos: "last",
            touch: "selected"
        },
        contextmenu: {
        }
    };
    // }}}

    $.fn.depageTree = function(options){
        return this.each(function(index){
            (new $.depage.jstree(this, index, options));
        });
    };

})($);

/* vim:set ft=javascript sw=4 sts=4 fdm=marker : */
