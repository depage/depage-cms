/*
 * @file    js/global.js
 *
 * copyright (c) 2006-2018 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

import { Xmldb as DepageXmldb } from "./xmldb.js";
import { copyToClipboard } from "./clipboard.js";
import { fetchText, fetchJson, postForm, apiPost, loadInto } from "./fetch-helpers.js";

// jquery-free form enhancement (validation, autosave, richtext, selects)
import DepageForm, { setup, setupForm } from "@depage/htmlform";

// color picker (replaces the old bundled spectrum/tinycolor); the coloris
// stylesheet is compiled into interface.css via src/sass/interface.scss
import Coloris from "@melloware/coloris";

// build the picker dialog once; Coloris() itself only binds fields
Coloris.init();

// bind Coloris to a single input element with per-field options. Coloris
// keeps its theme/format/alpha/swatches as globals, so instead of calling
// Coloris({el: ...}) for every field (which would let the last bound field
// win for all of them), we register a virtual instance keyed on a unique
// selector. The instance is applied when the picker opens for that field.
var colorisFieldCounter = 0;
var colorisInstances = [];
var pruneColorisInstances = function() {
    var keep = [];
    colorisInstances.forEach(function(entry) {
        if (entry.element.isConnected) {
            keep.push(entry);
        } else {
            Coloris.removeInstance(entry.selector);
        }
    });
    colorisInstances = keep;
};
var bindColorPicker = function(field, options) {
    pruneColorisInstances();

    var instanceOptions = {
        alpha: options.alpha === true,
        swatches: Array.isArray(options.swatches) ? options.swatches : [],
    };

    // drop a stale instance if this element was bound before
    if (field.dataset.colorisId) {
        var stale = "[data-coloris-id='" + field.dataset.colorisId + "']";
        Coloris.removeInstance(stale);
        colorisInstances = colorisInstances.filter(function(entry) {
            return entry.selector !== stale;
        });
    }

    colorisFieldCounter++;
    var selector = "[data-coloris-id='clr-" + colorisFieldCounter + "']";
    field.setAttribute("data-coloris-id", "clr-" + colorisFieldCounter);
    Coloris.setInstance(selector, instanceOptions);
    colorisInstances.push({
        element: field,
        selector: selector,
    });

    Coloris({
        el: field,
        theme: "polaroid",
        format: "hex",
    });

    // Coloris paints the swatch from the current `color` of the .clr-field
    // wrapper (set from the input value at wrap time). Sync it explicitly so
    // the swatch always reflects the stored value, even if the value was
    // (re)assigned after wrapping or lacked a leading "#".
    var syncSwatch = function() {
        var wrapper = field.closest(".clr-field");
        if (!wrapper) return;

        var value = field.value.trim();
        if (value !== "" && value[0] !== "#") {
            value = "#" + value;
        }
        wrapper.style.color = value;
    };
    // Coloris() wraps the field asynchronously via DOMReady; retry after the
    // wrapping has happened as well as synchronously (when the document is
    // already loaded, e.g. for content fetched over ajax).
    syncSwatch();
    Coloris.ready(syncSwatch);
    if (window.requestAnimationFrame) {
        window.requestAnimationFrame(syncSwatch);
    }
    field.addEventListener("input", syncSwatch);
    field.addEventListener("change", syncSwatch);
};

// use TipTap (ProseMirror) as the richtext backend: schema-driven with
// native table editing support. Set to "squire" to switch back to the
// previous editor — both backends stay available.
DepageForm.defaultEditor = "tiptap";
//DepageForm.defaultEditor = "squire";

var depageCMS = (function() {
    "use strict";
    /*jslint browser: true*/
    /*global $:false */

    var lang = $('html').attr('lang');
    var locale = depageCMSlocale[lang];
    var baseUrl = $("base").attr("href");
    var projectName;
    var currentPreviewUrl,
        currentLoadedUrl,
        currentColorScheme,
        currentDocId,
        currentDocPropertyId,
        currentPreviewLang,
        currentLibPath = "",
        currentLibAccept = "",
        currentLibForceSize = "",
        currentTasksTimeout = null,
        currentTasks = {},
        previewStarted = 0,
        previewLoading = false,
        previewLoadTime = 0,
        previewUpdateTimer;
    var $html;
    var $window;
    var $body;
    var $previewFrame;
    var $toolbarLeft,
        $toolbarPreview,
        $toolbarRight;
    var availableLayouts;

    var mobileMediaQuery = window.matchMedia("(max-width: 765px)");

    var $pageTreeContainer,
        $pagedataTreeContainer,
        $docPropertiesContainer;

    var jstreePages,
        jstreePagedata,
        jstreeLibrary,
        jstreeColors;

    // various helper functions
    // {{{ $.scrollParent
    jQuery.fn.scrollParent = function() {
        var position = this.css( "position" ),
        excludeStaticParent = position === "absolute",
        scrollParent = this.parents().filter( function() {
            var parent = $( this );
            if ( excludeStaticParent && parent.css( "position" ) === "static" ) {
            return false;
            }
            return (/(auto|scroll)/).test( parent.css( "overflow" ) + parent.css( "overflow-y" ) + parent.css( "overflow-x" ) );
        }).eq( 0 );

        return position === "fixed" || !scrollParent.length ? $( this[ 0 ].ownerDocument || document ) : scrollParent;
    };
    // }}}
    // {{{ requestAnimationFrame()
    (function( window, Date ) {
        // feature testing
        var raf = window.requestAnimationFrame     ||
                window.mozRequestAnimationFrame    ||
                window.webkitRequestAnimationFrame ||
                window.msRequestAnimationFrame     ||
                window.oRequestAnimationFrame;

        window.animLoop = function(render) {
            var running, lastFrame = +(new Date());
            function loop( now ) {
                if (running !== false) {
                    raf ?
                        raf(loop) :
                        // fallback to setTimeout
                        setTimeout(loop, 16);

                    // Make sure to use a valid time, since:
                    // - Chrome 10 doesn't return it at all
                    // - setTimeout returns the actual timeout
                    now = +(new Date());
                    var deltaT = now - lastFrame;

                    // do not render frame when deltaT is too high
                    if (deltaT < 160) {
                        running = render(deltaT, now);
                    }
                    lastFrame = now;
                }
            }
            loop();
        };
    })(window, Date);
    // }}}
    // {{{ lerp()
    function lerp(min, max, fraction) {
        return (max - min) * fraction + min;
    }
    // }}}
    // {{{ escapeRegExp
    function escapeRegExp(string) {
        return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); // $& means the whole matched string
    }
    // }}}

    // local Project instance that holds all variables and function
    var localJS = {
        // {{{ ready
        ready: function() {
            $window = $(window);

            $html = $("html");
            $html.addClass("javascript");
            $body = $("body").addClass("layout-root");
            $previewFrame = $("#previewFrame");

            localJS.setup();

            // setup global events
            $window.on("statechangecomplete", localJS.setup);
            $body.on("switchLayout", localJS.switchLayout);

            mobileMediaQuery.addEventListener('change', localJS.onMobileSwitch);
            localJS.onMobileSwitch(mobileMediaQuery);

            // setup ajax timers
            setTimeout(localJS.updateAjaxContent, 1000);
        },
        // }}}
        // {{{ setup
        setup: function() {
            var matches = window.location.href.match(/project\/([^\/]*)\/.*/);
            if (matches !== null)  {
                projectName = matches[1];
            }

            localJS.setupVarious();
            localJS.setupLoginCheck();
            localJS.setupToolbar();
            localJS.setupPreviewLinks();
            localJS.setupTooltips();
            localJS.setupProjectList();
            localJS.setupUserList();
            localJS.setupNewsletterList();
            localJS.setupNewsletterPublish();
            localJS.setupSortables();
            localJS.setupForms();
            localJS.setupHelp();
            localJS.setupTrees();
            localJS.setupLibrary();
            localJS.setupColorSchemes();
            localJS.setupDropTargets();
            localJS.setupNotifications();
        },
        // }}}
        // {{{ setupAjaxContent
        setupAjaxContent: function() {
            localJS.setupPreviewLinks();
            localJS.setupTooltips();
            localJS.setupNewsletterList();
        },
        // }}}
        // {{{ setupVarious
        setupVarious: function() {
            $("#logout").click( function() {
                localJS.logout();

                return false;
            });

            // add click event for teaser
            $(".teaser").click( function() {
                document.location = $("a", this)[0].href;
            });
            $(document).on("context_show.vakata show.shydialogue", function(e) {
                if (mobileMediaQuery.matches) {
                    $("<div id=\"depage-live-help\"></div>").appendTo("body").addClass("visible");
                }
            });
            $(document).on("context_hide.vakata hide.shydialogue", function(e) {
                if (mobileMediaQuery.matches) {
                    $("#depage-live-help").remove();
                }
            });
        },
        // }}}
        // {{{ setupLoginCheck
        setupLoginCheck: function() {
            var checkTime = 10000;
            var lastTime = (new Date()).getTime();
            var $input = $("#login-formCsrfToken");

            setInterval(function() {
                // renew csrfToken of login form for long open pages
                $input.each(function() {
                    fetchText(window.location + "?ajax=true").then(function(data) {
                        var $new = $($.parseHTML(data)).find("#login-formCsrfToken");

                        if ($new.length == 1) {
                            $input.attr("value", $new.attr("value"));
                        }
                    }).catch(function() {
                        // ignore errors for background CSRF renewal
                    });
                });

                var currentTime = (new Date()).getTime();
                if (currentTime > (lastTime + checkTime * 2)) {  // ignore small delays
                    // Probably just woke up!
                    setTimeout(localJS.wakeFromSleep, 100);
                }
                lastTime = currentTime;

                // we already show a login box
                if ($input.length > 0) return;

                // check if user is logged in
                fetchJson(baseUrl + "api/-/user/status/").then(function(data) {
                    if (!data.loggedin) {
                        var unprotectedUrls = [
                            'login',
                            'logout'
                        ];
                        var action = window.location.toString().match(new RegExp(escapeRegExp(baseUrl) + "([^/]*)(/.*)?"));
                        if (unprotectedUrls.indexOf(action[1]) == -1) {
                            window.location = baseUrl + "login/?loggedOut&redirectTo=" + encodeURIComponent(window.location);
                        }
                    }
                }).catch(function() {
                    // ignore errors for background login check
                });

            }, checkTime);
        },
        // }}}
        // {{{ setupNotifications
        setupNotifications: function() {
            if (!window.WebSocket) {
                return;

            }

            var ws = null;
            var webSocketUrl = baseUrl.replace(/^(http)/, "ws") + "notifications";

            ws = new WebSocket(webSocketUrl);
            ws.onmessage = function(e) {
                try {
                    var data = JSON.parse(e.data);

                    if (data.type == "notification") {
                        localJS.handleNotifications(data);
                    } else {
                        localJS.handleTaskMessage(data);
                    }
                } catch (exeption) {
                    return true;
                }
            };
            ws.onerror = function(e) {
                console.log("websocket error");
                console.log(e);
            };
            ws.onclose = function() {
                setTimeout(function() {
                    localJS.setupNotifications();
                }, 1000);
            };
        },
        // }}}
        // {{{ setupToolbar
        setupToolbar: function() {
            $toolbarLeft = $("#toolbarmain > .toolbar > menu.left");
            $toolbarPreview = $("#toolbarmain > .toolbar > menu.preview");
            $toolbarRight = $("#toolbarmain > .toolbar > menu.right");

            // setupToolbar() is not idempotent by itself: remove the
            // elements that a previous run of setup() added, so that
            // running it again does not duplicate them
            $("#toolbarmain li.tree-actions").remove();
            $("#toolbarmain li.preview-buttons").remove();
            $("#toolbarmain li.zoom").remove();
            $body.children("menu.layout-buttons").remove();

            var $toolbarLayout = $("<menu class=\"toolbar layout-buttons\" data-live-help=\"" + locale.layoutSwitchHelp + "\"></menu>").insertAfter("#toolbarmain");

            // add tree actions
            $toolbarLeft.append("<li class=\"tree-actions\"></li>");

            localJS.updateLayoutButtons($body);

            // add button placeholder
            var $previewButtons = $("<li class=\"preview-buttons\"></li>").prependTo($toolbarPreview);

            // add edit button
            var $editButton = $("<a class=\"button\" data-live-help=\"" + locale.editHelp + "\" data-tooltip=\"" + locale.editTooltip + "\">" + locale.edit + "</a>")
                .appendTo($previewButtons)
                .on("click", function() {
                    var url = "";
                    try {
                        url = $previewFrame[0].contentWindow.location.href;
                    } catch(error) {
                    }
                    var matches = url.match(/project\/([^\/]*)\/preview\/[^\/]*\/[^\/]*\/[^\/]*(\/.*)/);

                    if (matches) {
                        var project = matches[1];
                        var page = matches[2];

                        localJS.edit(project, page);
                    }
                });

            // add reload button
            var $reloadButton = $("<a class=\"button icon-reload icon-only\" data-live-help=\"" + locale.reloadHelp + "\" data-tooltip=\"" + locale.reloadTooltip + "\">" + locale.reload + "</a>")
                .appendTo($previewButtons)
                .on("click", function() {
                    if ($previewFrame.length > 0) {
                        $previewFrame[0].contentWindow.location.reload();
                    }
                });

            // add zoom select
            var zooms = [100, 75, 50];
            var $zoomMenu = $("<li class=\"zoom\"><a data-live-help=\"" + locale.zoomHelp + "\">" + zooms[0] + "%</a><menu class=\"popup\"></menu></li>").appendTo($toolbarPreview).find("menu");
            var $zoomMenuLabel = $zoomMenu.siblings("a");

            $(zooms).each(function() {
                var zoom = this;
                var $zoomButton = $("<li><a>" + zoom + "%</a></li>").appendTo($zoomMenu).find("a");
                $zoomButton.on("click", function() {
                    $("div.preview").removeClass("zoom100 zoom75 zoom50")
                        .addClass("zoom" + zoom);
                    $zoomMenuLabel.text(zoom + "%");
                });
            });

            // add live filter to projects menu (skip menus that were
            // already enhanced by a previous run)
            $("menu .projects").not(":has(.depage-live-filter)").depageLiveFilter("li", "a", {
                placeholder: locale.projectFilter,
                attachInputInside: true,
                onSelect: function($item) {
                    var $link = $item.find("a").first();
                    if ($link.click()) {
                        window.location = $link[0].href;
                    }
                }
            });

            // add menu navigation
            var $menus = $("#toolbarmain > .toolbar > menu > li");
            var menuOpen = false;

            $menus.each(function() {
                var $entry = $(this);
                var $sub = $entry.find("menu");

                if ($sub.length > 0) {
                    $entry.children("a").on("click", function(e) {
                        var $input = $entry.find("input");
                        if (!menuOpen) {
                            // open submenu if there is one
                            $menus.removeClass("open");
                            $entry.addClass("open");

                            $input.focus();
                        } else {
                            // close opened submenu
                            $menus.removeClass("open");
                            $input.blur();
                        }
                        menuOpen = !menuOpen;

                        return false;
                    });
                    $entry.children("a").on("mouseenter", function(e) {
                        // open submenu on hover if a menu is already open
                        if (menuOpen) {
                            $menus.removeClass("open");
                            $entry.addClass("open");
                        }
                    });
                    $sub.on("click", function(e) {
                        e.stopPropagation();
                    });
                    $sub.find("a").on("click", function(e) {
                        if (menuOpen) {
                            $menus.removeClass("open");
                            menuOpen = false;
                        }
                    });
                }
            });

            $html.on("click", function() {
                // close menu when clicking outside
                $menus.removeClass("open");
                menuOpen = false;
            });
        },
        // }}}
        // {{{ setupProjectList
        setupProjectList: function() {
            var $projects = $(".projectlist");
            var $projectGroups = $projects.children(".projectgroup");

            $projects.depageDetails();

            $projects.find(".buttons .button").on("click", function(e) {
                e.stopPropagation();
            });
            $projects.find(".buttons .button.shortcuts").on("click", function(e) {
                var projectName = $(this).parents("dt").data("project");

                $.vakata.context.show($(this), null, {
                    '_add-title': {
                        label: locale.createNew,
                        action: false,
                        _disabled: true,
                        separator_after: true
                    },
                    '_add-post': {
                        label: locale.newPost,
                        action: function() {
                            localJS.addNewPost(projectName);
                        }
                    }
                });
            });

            $projects.on("depage.detail-opened", function(e, $head, $detail) {
                var project = $head.data("project");
                var projectNewsletter = $head.data("project-newsletter");
                var changesUrl;

                if (project) {
                    localJS.loadProjectDetails(baseUrl + "project/" + project + "/details/200/?ajax=true", $detail);
                } else if (projectNewsletter) {
                    localJS.loadProjectDetails(baseUrl + "project/" + projectNewsletter + "/newsletters/?ajax=true", $detail);
                }
            });

            $projects.depageLiveFilter("dt", "strong", {
                placeholder: locale.projectFilter,
                autofocus: true
            });
            $projects.on("depage.filter-shown depage.filter-hidden", function(e, $item) {
                // show and hide headlines for project-groups
                $projectGroups.each(function() {
                    var $group = $(this);
                    var $headline = $group.children("h2");

                    if ($group.find("dt:visible").length > 0) {
                        $headline.show();
                    } else {
                        $headline.hide();
                    }
                });
            });
            $projects.on("depage.filter-hidden", function(e, $item) {
                // close details for hidden items
                $projects.data("depage.details").hideDetail($item);
            });
        },
        // }}}
        // {{{ setupUserList
        setupUserList: function() {
            $("table.users").depageLiveFilter("tbody tr", "td", {
                placeholder: locale.userFilter,
                autofocus: true
            });
        },
        // }}}
        // {{{ setupNewsletterList
        setupNewsletterList: function() {
            var $newsletters = $(".newsletter.recent-changes tr:has(td.url)").each(function() {
                var $row = $(this);
                var projectName = $row.data("project");
                var newsletterName = $row.data("newsletter");
                var xmldb = new DepageXmldb(baseUrl, projectName, newsletterName);

                var $duplicateButton = $("<a class=\"button icon-duplicate\">" + locale.duplicate + "</a>")
                    .appendTo($row.find(".buttons"))
                    .depageShyDialogue({
                        ok: {
                            title: locale.duplicate,
                            classes: 'default',
                            click: function(e) {
                                xmldb.duplicateDocument(function(e) {
                                    if (e.status) {
                                        window.location = baseUrl + "project/" + projectName + "/newsletter/" + e.info.name + "/edit/";
                                    } else {
                                        localJS.loadProjectDetails(baseUrl + "project/" + projectName + "/newsletters/?ajax=true", $row.parents("dd"));
                                    }
                                });

                                return true;
                            }
                        },
                        cancel: {
                            title: locale.cancel
                        }
                    },{
                        title: locale.duplicate,
                        message : locale.duplicateQuestion,
                        actionActiveTimeout: 1000,
                        directionMarker: true
                    });
                var $deleteButton = $("<a class=\"button icon-delete\">" + locale.delete + "</a>")
                    .appendTo($row.find(".buttons"))
                    .depageShyDialogue({
                        ok: {
                            title: locale.delete,
                            classes: 'default',
                            click: function(e) {
                                xmldb.deleteDocument();

                                // @todo remove only if operation was successful
                                $row.remove();

                                return true;
                            }
                        },
                        cancel: {
                            title: locale.cancel
                        }
                    },{
                        title: locale.delete,
                        message : locale.deleteQuestion,
                        actionActiveTimeout: 1000,
                        directionMarker: true
                    });
            });
        },
        // }}}
        // {{{ setupNewsletterPublish
        setupNewsletterPublish: function() {
            $(".depage-form.newsletter.publish").each(function() {
                var $form = $(this);
                var $submit = $form.find(".submit input")
                    .depageShyDialogue({
                        ok: {
                            title: locale.sendNow,
                            classes: 'default',
                            click: function(e) {
                                $form.submit();

                                return true;
                            }
                        },
                        cancel: {
                            title: locale.cancel
                        }
                    },{
                        title: locale.sendNow + "?",
                        message: function() {
                            var rec = $form.find(".recipients input:checked").parent().attr("title") || "";
                            return locale.sendConfirmQuestion + " '" + rec + "'";
                        },
                        actionActiveTimeout: 1000,
                        directionMarker: true
                    });
            });
        },
        // }}}
        // {{{ setupPreviewLinks
        setupPreviewLinks: function() {
            $("a.preview").on("click", function(e) {
                if (e.ctrlKey || e.shiftKey || e.altKey || e.metaKey) return;

                var currentLayout = $body.data("currentLayout");
                if (mobileMediaQuery.matches) {
                    $body.triggerHandler("switchLayout", "preview");
                } else if (currentLayout != "split" && currentLayout != "tree-split" && currentLayout != "preview") {
                    $body.triggerHandler("switchLayout", "split");
                }
                localJS.preview(this.href);

                return false;
            });
        },
        // }}}
        // {{{ setupSortables
        setupSortables: function() {
            $(".sortable-forms").each(function() {
                var currentPos, newPos;
                var $sortable = $(this);

                var $form = $sortable.find("form");
                var xmldb = new DepageXmldb(baseUrl, $form.attr("data-project"), $form.attr("data-document"));

                $sortable.find(".sortable").each( function() {
                    var $container = $(this);
                    var $head = $container.find("h1");

                    $head.on("click", function() {
                        if ($container.hasClass("active")) {
                            $container.removeClass("active");
                        } else {
                            $(".sortable.active").removeClass("active");
                            $container.addClass("active");
                        }
                    });

                    if (!$container.hasClass("new")) {
                        // @todo make last element undeletable
                        var $deleteButton = $("<a class=\"button delete\">" + locale.delete + "</a>");

                        $deleteButton.appendTo($container.find("p.submit"));
                        $deleteButton.depageShyDialogue({
                            ok: {
                                title: locale.delete,
                                classes: 'default',
                                click: function(e) {
                                    var $input = $container.find("p.node-name");

                                    xmldb.deleteNode($input.data("nodeid"));

                                    // @todo remove only if operation was successful
                                    $container.remove();

                                    return true;
                                }
                            },
                            cancel: {
                                title: locale.cancel
                            }
                        },{
                            title: locale.delete,
                            message : locale.deleteQuestion,
                            actionActiveTimeout: 1000,
                            directionMarker: true
                        });
                    }
                });
                $sortable.sortable({
                    itemSelector: ".sortable:not(.new)",
                    containerSelector: ".sortable-forms",
                    nested: false,
                    handle: "h1",
                    pullPlaceholder: false,
                    placeholder: '<div class="placeholder"></div>',
                    tolerance: 40,
                    onDragStart: function($item, container, _super, event) {
                        currentPos = $item.index();

                        _super($item, container);
                    },
                    onDrag: function ($item, position, _super, event) {
                        position.left = 5;
                        position.top -= 10;

                        $item.css(position);
                        $(".placeholder").text($item.find("h1").text());
                    },
                    onDrop: function($item, container, _super, event) {
                        var $input = $item.find("p.node-name");

                        xmldb.moveNode($input.data("nodeid"), $input.data("parentid"), newPos);

                        _super($item, container);
                    },
                    afterMove: function ($placeholder, container, $closestItemOrContainer) {
                        newPos = $placeholder.index();
                    }
                });
            });
        },
        // }}}
        // {{{ setupForms
        setupForms: function() {
            // clear password inputs on user edit page to reset autofill
            setTimeout(function() {
                $(".depage-form.edit-user input[type=password]").each(function() {
                    this.value = "";
                });
            }, 300);

            // add select-all button
            $("form fieldset.select-all").each(function() {
                var $boolean = $(this).find(".input-boolean");
                var $button = $("<p class=\"select-all\"><button>" + locale.selectAll + "</button></p>").insertAfter($(this).find("legend").next()).find("button");
                var allSelected = false;

                $button.on("click", function() {
                    if (!allSelected) {
                        $boolean.find("input").val(["true"]);
                        $button.html(locale.deselectAll);
                    } else {
                        $boolean.find("input").val(["false"]);
                        $button.html(locale.selectAll);
                    }

                    allSelected = !allSelected;

                    return false;
                });
            });

            $("fieldset.detail").depageDetails({
                head: "legend"
            });

            // {{{ depageForm.showLinkDialog
            // dispatched by @depage/htmlform's richtext editors (both the
            // squire and the tiptap backend) when a link should be added
            // or edited — opens the link dialog
            document.addEventListener("depageForm.showLinkDialog", (e) => {
                var { href, callback, editor } = e.detail;

                e.preventDefault();

                var pos = editor.getPosBySelection();

                $body.depageShyDialogue({
                    ok: {
                        title: locale.ok,
                        classes: "default",
                        click: function(e) {
                            callback($("#depage-shy-dialogue input")[0].value);
                        }
                    },
                    cancel: {
                        title: locale.cancel,
                        click: function(e) {
                            editor.focus();
                        }
                    }
                },{
                    bind_el: false,
                    direction: "TC",
                    directionMarker: true,
                    inputs: {
                        href: {
                            placeholder: 'http://domain.com',
                            classes: 'edit-href',
                            value: href
                        }
                    }
                });

                $body.data("depage.shyDialogue").showDialogue(pos.left, pos.top);
            });
            // }}}
        },
        // }}}
        // {{{ setupHelp
        setupHelp: function() {
            $("#help").depageLivehelp({});
        },
        // }}}
        // {{{ setupTooltips
        setupTooltips: function() {
            $("*[data-tooltip]").each(function() {
                var $t = $(this);
                var dir = $t.attr("data-pos") || "BC";

                $t.depageTooltip({
                    direction: dir,
                    directionMarker: true,
                    positionOffset: 20,
                    message: function() {
                        return $t.attr("data-tooltip")
                    }
                });
            });
        },
        // }}}
        // {{{ setupTrees
        setupTrees: function() {
            $pageTreeContainer = $(".tree.pages");
            $pagedataTreeContainer = $(".tree.pagedata");
            $docPropertiesContainer = $(".doc-properties");

            localJS.loadPageTree();
            localJS.loadNewsletterTree();
        },
        // }}}
        // {{{ setupDropTargets
        setupDropTargets: function() {
            $(document)
                .on("dnd_move.vakata.jstree", function(e, data) {
                    var $target = $(data.event.target);
                    var $parent = $target.parent().parent();

                    if (($target.hasClass("edit-href") || $parent.hasClass("edit-href")) && data.element.href.indexOf("pageref://") === 0) {
                        $target.addClass("dnd-hover");
                    } else {
                        $("input.dnd-hover").removeClass("dnd-hover");
                    }
                })
                .on('dnd_stop.vakata.jstree', function (e, data) {
                    var $target = $(data.event.target);
                    var $parent = $target.parent().parent();

                    if (($target.hasClass("edit-href") || $parent.hasClass("edit-href")) && data.element.href.indexOf("pageref://") === 0) {
                        $target[0].value = data.element.href;
                        $target.removeClass("dnd-hover");
                        localJS.triggerNativeChange($target[0]);
                    }
                });
        },
        // }}}
        // {{{ setupLibrary
        setupLibrary: function() {
            var $libraryTreeContainer = $(".tree.library .jstree-container");
            var $fileContainer = $(".files .file-list");
            var $toolbar = $("<span class=\"toolbar-filelist\"></span>").appendTo("#toolbarmain .tree-actions");
            var $deleteButton = localJS.addToolbarButton($toolbar, locale.delete, "icon-delete", localJS.deleteSelectedFiles);
            var last = false;
            var cto = null;
            var ex = null;
            var ey = null;

            jstreeLibrary = $libraryTreeContainer.depageTree()
                .on("activate_node.jstree", function(e, data) {
                    var path = data.node.a_attr.href.replace(/libref:\/\//, "");

                    if (currentLibPath != path) {
                        currentLibPath = path;

                        localJS.loadLibraryFiles(path);
                    }
                })
                .on("refresh.jstree", function() {
                    var selected = jstreeLibrary.get_selected(true);

                    if (typeof selected[0] == 'undefined') return;
                    var path = selected[0].a_attr.href.replace(/libref:\/\//, "");

                    if (currentLibPath != path) {
                        currentLibPath = path;

                        localJS.loadLibraryFiles(path);
                    }
                })
                .on("ready.jstree", function() {
                    $fileContainer.click();

                    if ($body.data("currentLayout") == "pages") {
                        jstreeLibrary.gainFocus();
                    }
                })
                .on("focus.jstree", function() {
                    $fileContainer.removeClass("focus");
                    $toolbar.removeClass("visible");
                })
                .jstree(true);

            $fileContainer
                .on("selectionChange.depage", function() {
                    localJS.checkSelectedFiles();

                    if ($fileContainer.find(".selected").length > 0) {
                        $deleteButton.removeClass("disabled");
                    } else {
                        $deleteButton.addClass("disabled");
                    }
                })
                .on("click", function(e) {
                    $fileContainer.addClass("focus");
                    $toolbar.addClass("visible");

                    jstreeLibrary.looseFocus();
                })
                .on("click", "figure", function(e) {
                    var $thumbs = $fileContainer.find("figure");
                    var current = $thumbs.index(this);

                    // allow multiple select with ctrl and shift
                    if (!e.metaKey && !e.ctrlKey && !e.shiftKey) {
                        $fileContainer.find(".selected").removeClass("selected");
                        last = false;
                    }
                    // allow multiple select in row with shift
                    if (e.shiftKey) {
                        if (last !== false) {
                            var start = last;
                            var end = current;
                            if (last > current) {
                                start = current;
                                end = last;
                            }
                            for (var i = start; i <= end; i++) {
                                $thumbs.eq(i).addClass("selected");
                            }
                        }
                    } else {
                        $(this).toggleClass("selected");
                    }
                    last = current;
                    $thumbs.blur();

                    $fileContainer.trigger("selectionChange.depage");
                })
                .on('touchstart.figure', 'figure', function (e) {
                    if(!e.originalEvent || !e.originalEvent.changedTouches || !e.originalEvent.changedTouches[0]) {
                        return;
                    }
                    ex = e.originalEvent.changedTouches[0].clientX;
                    ey = e.originalEvent.changedTouches[0].clientY;
                    cto = setTimeout(function () {
                        $(e.currentTarget).trigger('contextmenu', true);
                    }, 750);
                })
				.on('touchend.figure', function (e) {
                    if (cto) {
                        clearTimeout(cto);
                    }
                })
                .on('touchmove.figure', function (e) {
                    if (cto && e.originalEvent && e.originalEvent.changedTouches && e.originalEvent.changedTouches[0] && (Math.abs(ex - e.originalEvent.changedTouches[0].clientX) > 10 || Math.abs(ey - e.originalEvent.changedTouches[0].clientY) > 10)) {
                        clearTimeout(cto);
                    }
                })
                .on("contextmenu", "figure", function(e) {
                    var $thumb = $(this);
                    if (!$thumb.hasClass("selected")) {
                        $thumb.addClass("selected");
                        $fileContainer.trigger("selectionChange.depage");
                    }

                    $.vakata.context.show($(this), {x: e.pageX, y:e.pageY}, {
                        _chooseCenter: {
                            label: locale.chooseCenter,
                            action: function() {
                                localJS.chooseImageCenter($thumb);
                            }
                        },
                        _copyUrl: {
                            separator_before: true,
                            label: locale.copyUrl,
                            action: function() {
                                copyToClipboard($thumb.attr("data-url"));
                            }
                        },
                        _shareFile: {
                            label: locale.shareUrl,
                            _disabled: $thumb.hasClass("not-published"),
                            action: function() {
                                $('<iframe src="mailto:?subject=' + locale.shareUrlSubject + '&body=' + $thumb.attr("data-url") + '">').appendTo('body').css("display", "none");
                            }
                        },
                        _delete: {
                            separator_before: true,
                            label: locale.delete,
                            action: function() {
                                localJS.deleteSelectedFiles();
                            }
                        }
                    });

                    return false;
                })
                .on("dblclick", "figure", function(e) {
                    var $ok = $(".dialog-full .dialog-bar .button.default");
                    if ($ok.length == 1) {
                        $ok.click();
                    }
                });

            $(".open-search").on("click", function() {
                localJS.loadLibraryFiles("");
                currentLibPath = "";
                jstreeLibrary.deselect_all();

                if (mobileMediaQuery.matches) {
                    $(this).trigger("switchLayout", "properties");
                }
            });

            localJS.setupFileList();
        },
        // }}}
        // {{{ setupFileList
        setupFileList: function() {
            var $uploadForm = $(".upload-to-lib");
            var $searchForm = $(".search-lib");
            var $dropArea = $uploadForm.parents('.file-list');
            var $progressArea = $("<div class=\"progressArea\"></div>").appendTo($uploadForm);
            var $fileContainer = $(".files .file-list");

            if ($uploadForm.length > 0) {
                $(document)
                    .off('dragover')
                    .off('dragend')
                    .off('drop');

                $uploadForm.find('p.submit').remove();
                $uploadForm.find('input[type="file"]').depageUploader({
                    $drop_area: $dropArea,
                    $progress_container: $progressArea
                }).on('complete', function() {
                    localJS.loadLibraryFiles($uploadForm.find("p.input-file").attr("data-path"));
                });
                $uploadForm.on("submit", function() {
                    return false;
                });
            }

            if ($searchForm.length > 0) {
                setupForm($searchForm[0]);
                localJS.setupFileSearch($searchForm);
            }
            $(".search").toggleClass("active", $searchForm.length > 0);

            $fileContainer.trigger("selectionChange.depage");
        },
        // }}}
        // {{{ setupFileSearch
        setupFileSearch: function($form) {
            var query,
                lastQuery,
                loading = false,
                $queryInput = $form.find('.input-search input');

            var getQuery = function() {
                var q = "";
                $("input, select, textarea", $form).each(function() {
                    var type = $(this).attr("type");
                    if ((type == "search")) {
                        q += this.value;
                    } else if ((type == "radio")) {
                        if (this.checked) {
                            q += this.value;
                        }
                    }
                });

                return q;
            };
            var testForLoading = function() {
                query = getQuery();

                if (loading) {
                    setTimeout(testForLoading, 100);
                    return;
                }
                if (query == lastQuery) {
                    return;
                }

                loadResults();
            };
            var loadResults = function() {
                var url = baseUrl + "project/" + projectName + "/library/search/";
                var $fileContainer = $(".files .file-list ul.results");

                loading = true;
                loadInto($fileContainer, url + "?ajax=true", "ul.results > *", function() {
                    lastQuery = query;
                    loading = false;
                });
            };
            var clearQuery = function() {
                $queryInput[0].value = '';
                $queryInput.change();
            }

            query = lastQuery = getQuery();

            $form.find('p.submit')
                .remove();
            $queryInput
                .select()
                .on("keydown", function(e) {
                    if (e.keyCode == 27) {
                        clearQuery();
                    }
                });
            $("<a class=\"clear\"></a>")
                .insertAfter($queryInput)
                .on('click', clearQuery);

            $form[0].addEventListener("depageForm.autosaved", function() {
                testForLoading();
            });
            $form.on("submit", function() {
                return false;
            });
        },
        // }}}
        // {{{ setupColorSchemes
        setupColorSchemes: function() {
            var $colorTreeContainer = $(".tree.colors .jstree-container");
            var $colorContainer = $(".colorscheme .color-list");

            var $toolbar = $("<span class=\"toolbar-colors\"></span>").appendTo("#toolbarmain .tree-actions");
            localJS.addToolbarButton($toolbar, locale.create, "icon-create", localJS.addColor);
            var $deleteButton = localJS.addToolbarButton($toolbar, locale.delete, "icon-delete", localJS.deleteSelectedColor);

            jstreeColors = $colorTreeContainer.depageTree()
                .on("activate_node.jstree", function(e, data) {
                    var nodeId = null;
                    if (typeof data.node.data !== 'undefined') {
                        nodeId = data.node.data.nodeId;
                    }
                    if (data.node.li_attr.rel != "proj:colorscheme") {
                        $colorContainer.empty();
                        return;
                    }

                    var url = baseUrl + "project/" + projectName + "/colors/edit/" + nodeId + "/";

                    $colorContainer.removeClass("loaded");
                    loadInto($colorContainer, url + "?ajax=true", null, function() {
                        $colorContainer.find("figure[data-name='unnamed_color']").addClass("selected");
                        localJS.setupColorList();
                        $colorContainer.trigger("selectionChange.depage");
                    });

                    localJS.updateColorPreview(data.node.text);
                })
                .on("rename_node.jstree", function(e, data) {
                    localJS.updateColorPreview(data.node.text);
                })
                .on("ready.jstree", function() {
                    jstreeColors.activate_node($colorTreeContainer.find("ul:first li:first")[0]);
                    $colorContainer.click();

                    if ($body.data("currentLayout") == "pages") {
                        jstreeColors.gainFocus();
                    }
                })
                .on("focus.jstree", function() {
                    $colorContainer.removeClass("focus");
                    $toolbar.removeClass("visible");
                })
                .jstree(true);

            $colorContainer
                .on("selectionChange.depage", function() {
                    var $color = $colorContainer.find(".selected");
                    if ($color.length > 0) {
                        $colorContainer.parent().addClass("color-selected");
                        $deleteButton.removeClass("disabled");
                    } else {
                        $colorContainer.parent().removeClass("color-selected");
                        $deleteButton.addClass("disabled");
                    }
                })
                .on("click", function() {
                    $colorContainer.addClass("focus");
                    $toolbar.addClass("visible");

                    jstreeColors.looseFocus();
                })
                .on("click", "figure", function() {
                    var $thumbs = $colorContainer.find("figure");

                    $colorContainer.find(".selected").removeClass("selected");

                    $(this).addClass("selected");

                    $thumbs.blur();

                    $colorContainer.trigger("selectionChange.depage");
                })
                .on("dblclick", "figcaption", function(e) {
                    e.preventDefault();
                    e.stopPropagation();

                    localJS.editColorName($(this).closest("figure"));
                })
                .on("changeColorValue", "figure", function() {
                    var $color = $(this);
                    var nodeId = $color.attr("data-nodeid");
                    var value = $color.attr("data-value");

                    // coloris paints the swatch from the current `color`
                    $color.find(".color-picker")
                        .css("color", value);
                    $color.find(".color-value")
                        .attr("value", value);

                    localJS.saveColor(nodeId, value);
                })
                .on("changeColorName", "figure", function() {
                    var $color = $(this);
                    var nodeId = $color.attr("data-nodeid");
                    var value = $color.attr("data-name");

                    $color.children("figcaption")
                        .text(value);

                    $color.find(".color-value")
                        .attr("aria-label", value);

                    localJS.renameColor(nodeId, value);
                })
                .on("contextmenu", "figure", function(e) {
                    var $thumb = $(this);
                    if (!$thumb.hasClass("selected")) {
                        $thumb.addClass("selected");
                        $colorContainer.trigger("selectionChange.depage");
                    }

                    $.vakata.context.show($(this), {x: e.pageX, y:e.pageY}, {
                        _delete: {
                            label: locale.delete,
                            action: function() {
                                localJS.deleteSelectedColor();
                            }
                        }
                    });

                    return false;
                });
        },
        // }}}
        // {{{ setupColorList
        setupColorList: function() {
            var $colorContainer = $(".colorscheme .color-list");
            var palette = JSON.parse($colorContainer.find("ul").attr("data-palette"));
            if (!Array.isArray(palette)) {
                palette = [];
            }

            $colorContainer.find("figure .color-picker input.color-value").each(function() {
                var $input = $(this);

                bindColorPicker(this, {
                    alpha: true,
                    swatches: palette,
                });

                $input.on("change", function() {
                    var value = this.value;

                    $input.closest("figure").attr("data-value", value);
                    $input.closest("figure").trigger("changeColorValue");
                });
            });
        },
        // }}}
        // {{{ editColorName
        editColorName: function($color) {
            var $figcaption = $color.children("figcaption");
            if ($figcaption.find("input").length > 0) return;

            var value = $color.attr("data-name");
            var $input = $("<input />")
                .attr("type", "text")
                .attr("class", "color-name")
                .val(value)
                .on("keydown", function(e) {
                    if (e.keyCode == 13) {
                        $(this).blur();
                    } else if (e.keyCode == 27) {
                        // cancel: restore original value
                        $input.data("canceled", true);
                        $(this).blur();
                    }
                })
                .on("blur", function() {
                    var newValue = $input.data("canceled") ? value : this.value;

                    $input.remove();
                    $figcaption.removeClass("editing").text(value);
                    if (newValue != value) {
                        $color.attr("data-name", newValue);
                        $color.trigger("changeColorName");
                    }
                });

            $figcaption.addClass("editing").empty().append($input);
            $input[0].focus();
            $input[0].select();
        },
        // }}}


        // {{{ loadProjectDetails
        loadProjectDetails: function(url, $detail) {
            if (url) {
                fetchText(url).then(function(data) {
                    $detail.empty().html(data);

                    localJS.setupAjaxContent();
                }).catch(function() {
                    // ignore project details load errors
                });
            }
        },
        // }}}
        // {{{ loadPageTree
        loadPageTree: function() {
            if ($pageTreeContainer.length === 0) return false;

            var $tree;
            var url = baseUrl + $pageTreeContainer.data("url");

            if (typeof jstreePages != 'undefined') {
                jstreePages.destroy();
            }
            $pageTreeContainer.removeClass("loaded");
            loadInto($pageTreeContainer, url + "?ajax=true", null, function() {
                $pageTreeContainer.addClass("loaded");
                $tree = $pageTreeContainer.children(".jstree-container");

                if (!currentPreviewLang) {
                    currentPreviewLang = $tree.data("previewlang");
                }


                jstreePages = $tree.depageTree()
                    .on("activate_node.jstree", function(e, data) {
                        if (typeof window.history != 'undefined') {
                            window.history.replaceState(null, null, baseUrl + "project/" + projectName + "/edit/" + data.node.id + "/");
                        }
                        localJS.loadPagedataTree(data.node.data.docRef);

                        // preview page
                        var url = baseUrl + "project/" + projectName + "/preview/html/pre/" + currentPreviewLang + data.node.data.url;

                        localJS.preview(url);
                    })
                    .on("refresh.jstree refresh_node.jstree", function () {
                        var node = jstreePages.get_selected(true)[0];
                        if (typeof node == 'undefined') return;

                        var url = baseUrl + "project/" + projectName + "/preview/html/pre/" + currentPreviewLang + node.data.url;

                        localJS.preview(url);
                    })
                    .on("ready.jstree", function () {
                        var currentPageId = $pageTreeContainer.attr("data-selected-nodes");
                        if (currentPreviewUrl) {
                            apiPost(baseUrl + "api/" + projectName + "/project/pageId/", { url: currentPreviewUrl }).then(function(data) {
                                var node = jstreePages.get_node(data.pageId);
                                if (node) {
                                    jstreePages.activate_node(node);
                                    jstreePages.get_node(node, true)[0].scrollIntoView();
                                } else {
                                    jstreePages.activate_node($tree.find("ul:first li:first")[0]);
                                }
                            }).catch(function() {
                                // fallback to first node
                                jstreePages.activate_node($tree.find("ul:first li:first")[0]);
                            });

                            return;
                        } else if (currentPageId) {
                            var node = jstreePages.get_node(currentPageId);
                            if (node) {
                                jstreePages.activate_node(node);
                                jstreePages.get_node(node, true)[0].scrollIntoView();

                                return;
                            }
                        }

                        jstreePages.activate_node($tree.find("ul:first li:first")[0]);

                        if ($body.data("currentLayout") == "pages") {
                            jstreePages.gainFocus();
                        }
                    })
                    .jstree(true);
            });
        },
        // }}}
        // {{{ loadPagedataTree
        loadPagedataTree: function(docref, forceReload) {
            if ($pagedataTreeContainer.length === 0) return false;
            if (!forceReload && currentDocId == docref) return false;

            $pagedataTreeContainer.empty();

            if (!forceReload) {
                $docPropertiesContainer.empty();
            }

            currentDocId = docref;

            if (docref == "") return false;

            var $tree;
            var url = baseUrl + "project/" + projectName + "/tree/" + docref + "/";

            if (typeof jstreePagedata != 'undefined') {
                jstreePagedata.destroy();
            }
            $pagedataTreeContainer.removeClass("loaded");
            loadInto($pagedataTreeContainer, url + "?ajax=true", null, function() {
                $pagedataTreeContainer.addClass("loaded");
                $tree = $pagedataTreeContainer.children(".jstree-container");

                jstreePagedata = $tree.depageTree()
                    .on("activate_node.jstree", function(e, data) {
                        var nodeId = null;
                        if (typeof data.node.data !== 'undefined') {
                            nodeId = data.node.data.nodeId;
                        }
                        localJS.loadDocProperties(docref, nodeId);
                    })
                    .on("ready.jstree", function () {
                        $tree.find("ul:first li").each(function() {
                            //jstreePagedata.open_node(this, false, false);
                            jstreePagedata.open_all();
                        });
                        jstreePagedata.activate_node($tree.find("ul:first li:first")[0]);

                        if ($body.data("currentLayout") == "document") {
                            jstreePagedata.gainFocus();
                        }
                    })
                    .on("refresh.jstree refresh_node.jstree", function (e, updatedIds) {
                        localJS.updatePreview(updatedIds);
                    })
                    .on("destroy.jstree", function () {
                        console.log("destroyed");
                    })
                    .jstree(true);

            });
        },
        // }}}
        // {{{ loadNewsletterTree
        loadNewsletterTree: function() {
            var $newsletterTree = $(".tree.pagedata.newsletter");
            if ($newsletterTree.length === 0) return false;

            if (!currentPreviewLang) {
                currentPreviewLang = $newsletterTree.data("previewlang");
            }
            var newsletterId = $newsletterTree.data("docref");
            var url = baseUrl + "project/" + projectName + "/preview/newsletter/pre/" + currentPreviewLang + "/" + newsletterId + ".html";

            localJS.loadPagedataTree(newsletterId, true);

            localJS.preview(url);
        },
        // }}}
        // {{{ loadDocProperties
        loadDocProperties: function(docref, nodeId) {
            if (currentDocPropertyId == nodeId) return false;

            var $form = $docPropertiesContainer.find('.depage-form');
            if ($form.length > 0) {
                var formInstance = setupForm($form[0]);

                if (formInstance.state.hasChanged) {
                    formInstance.autosave();
                }

                if (formInstance.state.saving === true) {
                    $form.hide();
                    setTimeout(function() {
                        localJS.loadDocProperties(docref, nodeId);
                    }, 200);
                } else {
                    localJS.loadDocPropertiesNow(docref, nodeId);
                }

                return false;
            }

            localJS.loadDocPropertiesNow(docref, nodeId);
        },
        // }}}
        // {{{ loadDocPropertiesNow
        loadDocPropertiesNow: function(docref, nodeId) {
            currentDocPropertyId = nodeId;

            var url = baseUrl + "project/" + projectName + "/doc-properties/" + docref + "/" + nodeId + "/";
            var xmldbPages = new DepageXmldb(baseUrl, projectName, "pages");

            // Coloris binds to the input elements directly and needs no
            // teardown; the container is emptied below and reloaded fresh
            $docPropertiesContainer.removeClass("loaded").empty();
            loadInto($docPropertiesContainer, url + "?ajax=true", null, function() {
                $docPropertiesContainer.addClass("loaded");
                var $form = $docPropertiesContainer.find('.depage-form');
                var docRef = $form.data("docref");
                var pageId = $form.data("pageid");
                var xmldbPage = new DepageXmldb(baseUrl, projectName, docRef);

                localJS.setupTooltips();

                $form.find("p.submit").remove();

                // prevent form submits when pressing enter on normal
                // form fields — but not inside the richtext editors,
                // where enter must split blocks; preventing the keydown
                // default there would also suppress the beforeinput
                // event the squire backend relies on
                $form.on("keydown", function(event) {
                    if ($(event.target).closest(".textarea-content, [contenteditable=true]").length) return;

                    return event.key != "Enter";
                });
                var formInstance = setupForm($form[0]);
                // focusin bubbles (focus does not) and also covers the
                // richtext .textarea-content divs that @depage/htmlform
                // creates asynchronously after setupForm() returns
                $form.on("focusin", function(e) {
                    var lang = $(e.target).closest("p[lang]").attr("lang");
                    if (typeof lang == "undefined" || lang == "") return;

                    currentPreviewLang = lang;
                    // @todo replace language more intelligently
                    currentPreviewUrl = currentPreviewUrl.replace(/\/(pre|dev)\/..\//, "/$1/" + lang + "/");
                });
                $form.find(".page-navigations input").on("change", function() {
                    var attrName = "nav_" + this.value;
                    var attrValue = this.checked ? 'true' : 'false';

                    xmldbPages.setAttribute(pageId, attrName, attrValue);
                });
                $form.find(".page-tags input").on("change", function() {
                    var attrName = "tag_" + this.value;
                    var attrValue = this.checked ? 'true' : 'false';

                    xmldbPages.setAttribute(pageId, attrName, attrValue);
                });
                $form.find(".page-protection input").on("change", function() {
                    var attrName = "db:protected";
                    var attrValue = this.checked ? 'true' : 'false';

                    localJS.setFormState($form, this.checked);

                    xmldbPages.setAttribute(pageId, attrName, attrValue, function() {
                        localJS.loadPagedataTree(currentDocId, true);
                    });
                });
                $form.find(".page-type select").on("change", function() {
                    var attrName = "file_type";
                    var attrValue = this.value;

                    xmldbPages.setAttribute(pageId, attrName, attrValue);
                });

                var $releaseButton = $form.find(".doc-property-meta p.release button");
                var $unreleaseButton = $form.find(".doc-property-meta p.unrelease button");

                $releaseButton.on("click", function(e) {
                    $releaseButton.prop("disabled", true);
                    $unreleaseButton.prop("disabled", false);

                    xmldbPage.releaseDocument();

                    return false;
                });
                $unreleaseButton.depageShyDialogue({
                    ok: {
                        title: locale.unrelease,
                        classes: 'default',
                        click: function(e) {
                            $releaseButton.prop("disabled", false);
                            $unreleaseButton.prop("disabled", true);

                            xmldbPage.unreleaseDocument();
                            xmldbPages.setAttribute(pageId, "db:released", "false");
                            xmldbPages.setAttribute(pageId, "db:published", "false");

                            return true;
                        }
                    },
                    cancel: {
                        title: locale.cancel
                    }
                },{
                    title: locale.unrelease,
                    message : locale.unreleaseQuestion,
                    actionActiveTimeout: 1000,
                    directionMarker: true
                });

                $form.find(".doc-property-meta .page-versions").each(function() {
                    var $pageVersionSelect = $(this).find("select[name='pageVersions']");
                    var $rollbackButton = $("<button class=\"button\" disabled>" + "Rollback" + "</button>").appendTo(this);
                    $rollbackButton.on("click", function() {
                        var timestamp = $pageVersionSelect[0].value.substring(8);

                        xmldbPage.rollbackDocument(timestamp, function() {
                            if ($pageVersionSelect[0].tomselect) {
                                $pageVersionSelect[0].tomselect.setValue("", false);
                            }
                        });

                        return false;
                    });
                    $pageVersionSelect.on("change", function() {
                        var previewType = this.value || "pre";
                        $rollbackButton.prop("disabled", previewType == "pre");

                        var regex = new RegExp('project/' + projectName + '/preview/html/([^/]*)');
                        var url = currentPreviewUrl.replace(regex, 'project/' + projectName + '/preview/html/' + previewType);

                        localJS.preview(url);
                    });
                });
                $form.find(".doc-property-meta .details").each(function() {
                    var $details = $(this);
                    var $button = $("<span class=\"opener\"></span>").insertBefore($details);

                    $button.on("click", function() {
                        $details.parent().toggleClass("open");
                    });
                });
                $form.find(".edit-src").each(function() {
                    var $input = $(this).find("input");
                    var $thumb = $input.parent().parent().prev("figure.thumb");
                    var $button = $("<a class=\"button choose-file\">…</a>").insertAfter($input.parent());

                    $input.on("change", function() {
                        if ($input[0].value == "" || $thumb.length == 0) {
                            return;
                        }
                        // image changed -> update thumbnail
                        var thumbUrl = url + "thumbnail/" + encodeURIComponent($input[0].value) + "/?ajax=true";

                        fetchText(thumbUrl).then(function(data) {
                            var $thumbNew = $(data).insertAfter($thumb.eq(0));
                            $thumb.remove();

                            $thumb = $thumbNew;
                        }).catch(function() {
                            // ignore thumbnail load errors
                        });
                    });
                    $button.on("click", function() {
                        if ($(this).hasClass("disabled")) return;

                        localJS.loadFileChooser($input);
                    });
                });
                $form.find(".edit-href").each(function() {
                    var $input = $(this).find("input");
                    var $button = $("<a class=\"button choose-file\">…</a>").insertAfter($input.parent());

                    $button.on("click", function() {
                        if ($(this).hasClass("disabled")) return;

                        localJS.loadFileChooser($input);
                    });
                });
                $form.on("dblclick", "figure.thumb", function() {
                    var $thumb = $(this);
                    var $input = $thumb.next("p").find("input");

                    localJS.chooseImageCenter($thumb, $input);
                });
                $form.on("contextmenu", "figure.thumb", function(e) {
                    var $thumb = $(this);
                    var $input = $thumb.next("p").find("input");

                    $.vakata.context.show($(this), {x: e.pageX, y:e.pageY}, {
                        _chooseCenter: {
                            label: locale.chooseCenter,
                            action: function() {
                                localJS.chooseImageCenter($thumb, $input);
                            }
                        },
                    });

                    return false;
                });
                $form.on("click", "figure.thumb .choose-image-center-button", function() {
                    var $thumb = $(this).parent();
                    var $input = $thumb.next("p").find("input");

                    localJS.chooseImageCenter($thumb, $input);
                });
                // match both the native color input (opaque colors) and the
                // text input used for colors with transparency
                $form.find(".input-color input").each(function() {
                    let $input = $(this);
                    let palette = $input.parents(".input-color").data("palette");
                    // data-palette is a json encoded array of color values
                    if (!Array.isArray(palette)) {
                        palette = [];
                    }
                    let alpha = $input.data("alpha") === true || $input.attr("data-alpha") === "true";

                    bindColorPicker($input[0], {
                        alpha: alpha,
                        swatches: palette,
                    });
                });
                $form[0].addEventListener("depageForm.autosaved", function() {
                    $form.find(".doc-property-meta p.release button").prop("disabled", false);
                });

                $form.find("fieldset.detail").depageDetails({
                    head: "legend"
                });


                if ($form.find(".doc-property-meta").data("protected") == 1) {
                    localJS.setFormState($form, true);

                    // run again once the asynchronous richtext/select
                    // setup is done, so the .textarea-content divs get
                    // disabled as well
                    formInstance.ready.then(function() {
                        localJS.setFormState($form, true);
                    });
                }

                // @todo add ui for editing table columns and rows
                // @todo keep squire from merging cells when deleting at the beginning or end of cell
                // @todo add support for better handling of tab key to jump between cells

                localJS.hightlighCurrentDocProperty();
            });
        },
        // }}}
        // {{{ loadLibraryFiles
        loadLibraryFiles: function(path) {
            path = encodeURIComponent(path);
            var url = baseUrl + "project/" + projectName + "/library/files/" + path + "/";
            var $fileContainer = $(".files .file-list");

            $fileContainer.removeClass("loaded").empty();
            loadInto($fileContainer, url + "?ajax=true", null, function() {
                localJS.setupFileList();
            });
        },
        // }}}
        // {{{ loadFileChooser
        loadFileChooser: function($input) {
            var path = $input[0].value.replace(/^libref:\/\//, '').replace(/[^\/]*$/, '') || currentLibPath;
            var $inputParent = $input.parent().parent();
            var url = baseUrl + "project/" + projectName + "/library/manager/" + encodeURIComponent(path) + "/";

            currentLibAccept = $inputParent.attr("data-accept") || "";
            currentLibForceSize = $inputParent.attr("data-forceSize") || "";
            currentLibPath = path;

            jstreePages && jstreePages.looseFocus();
            jstreePagedata && jstreePagedata.looseFocus();

            var $dialogContainer = $("<div class=\"dialog-full\"><div class=\"content\"></div></div>")
                .appendTo($body);
            var $dialogContent = $dialogContainer.children(".content");

            if (mobileMediaQuery.matches) {
                $dialogContent.addClass("layout-properties");
            }

            setTimeout(function() {
                $dialogContainer.addClass("visible");
                $(".layout").addClass("no-live-help");
            }, 10);

            loadInto($dialogContent, url + "?ajax=true", null, function() {
                $dialogContainer.on("click", function() {
                    localJS.removeFileChooser();
                });
                $dialogContainer.on("click", ".content", function(e) {
                    e.stopPropagation();
                });
                var $dialogBar = $("<div class=\"dialog-bar\"></div>");
                var $ok = $("<a class=\"button default disabled\">" + locale.choose + "</a>").appendTo($dialogBar);
                var $cancel = $("<a class=\"button\">"+ locale.cancel + "</a>").appendTo($dialogBar);

                $ok.on("click.depageFileChooser", function() {
                    if ($(this).hasClass("disabled")) return false;

                    localJS.removeFileChooser($input);
                });
                $cancel.on("click.depageFileChooser", function() {
                    localJS.removeFileChooser();
                });

                $(document).on("keyup.depageFileChooser", function(e) {
                    if ($(".dialog-full.choose-image-center").length > 0) {
                        return;
                    }

                    var key = e.which;
                    if (key === 27) { // ESC
                        localJS.removeFileChooser();
                    } else if (key === 13) { // Enter
                        $ok.click();
                    }
                });

                $dialogBar.prependTo($dialogContent);

                // @todo select input current file if available and scroll into view
                $("figure.thumb[data-libref='" + $input[0].value + "']").addClass("selected");

                localJS.setupLibrary();

                var $fileContainer = $(".files .file-list");
                $fileContainer.on("selectionChange.depage", function() {
                    $ok.toggleClass("disabled", $fileContainer.find(".selected:not(.invalid-selection)").length == 0);
                });

                $dialogContent.on("switchLayout", localJS.switchLayout);
                localJS.updateLayoutButtons($dialogContent);
            });
        },
        // }}}
        // {{{ triggerNativeChange()
        /**
         * dispatches a native, bubbling change event on an input
         *
         * jquery's .trigger("change") only notifies jquery-bound handlers,
         * but does not dispatch a real dom event — so native listeners like
         * the autosave of the jquery-free depage-forms would miss
         * programmatic value changes; native events reach both
         **/
        triggerNativeChange: function(input) {
            input.dispatchEvent(new Event("change", { bubbles: true }));
        },
        // }}}
        // {{{ removeFileChooser()
        removeFileChooser: function($input) {
            var jstree;
            var $dialogContainer = $(".dialog-full");
            var $selected = $dialogContainer.find("figure.selected:not(.invalid-selection)");

            if (typeof $input !== 'undefined' && $selected.length > 0) {
                $input[0].value = $selected.attr("data-libref");
                localJS.triggerNativeChange($input[0]);
            }

            $(document).off("keyup.depageFileChooser");
            $(".toolbar-filelist").remove();
            if ((jstree = $(".tree.library .jstree-container").jstree(true))) {
                jstree.destroy();
                jstreeLibrary = false;
            }

            // focus document tree
            jstreePagedata.gainFocus();

            $dialogContainer.removeClass("visible");
            $(".layout").removeClass("no-live-help");

            localJS.updateLayoutButtons($body);

            setTimeout(function() {
                $dialogContainer.remove();
            }, 500);
        },
        // }}}
        // {{{ checkSelectedFiles()
        checkSelectedFiles: function($input) {
            var $fileContainer = $(".files .file-list");
            var $files = $fileContainer.find(".selected");
            var exts = [];
            var matches = /(\d+|X)x(\d+|X)/.exec(currentLibForceSize);
            var width = "X", height = "X";

            if (currentLibAccept != "") {
                exts = currentLibAccept.split(",");
            }
            if (matches && matches.length == 3) {
                width = matches[1];
                height = matches[2];
            }

            $(".file-list > .message").remove();
            var $message = $("<p class=\"message\"></p>").insertBefore(".dialog-full .file-list > ul");

            $message.append("<b>" + locale.chooseFileMessage + "</b>");
            $message.append("<br>");

            if (width == "X" && height == "X" && exts.length == 0) return;

            if (exts.length > 0) {
                $message.append(document.createTextNode(currentLibAccept));
                $message.append("<br>");
            }
            if (width != "X") {
                $message.append(document.createTextNode(locale.forceWidthMessage + width + "px"));
                $message.append("<br>");
            }
            if (height != "X") {
                $message.append(document.createTextNode(locale.forceHeightMessage + height + "px"));
                $message.append("<br>");
            }

            // @todo add message about selectable files

            $files.each(function() {
                var $file = $(this);

                if (exts.length > 0) {
                    var ext = "." + $file.attr("data-ext");
                    if (exts.indexOf(ext) == -1) {
                        $file.addClass("invalid-selection");
                    }
                }
                if (width != "X") {
                    if ($file.attr("data-width") != width) {
                        $file.addClass("invalid-selection");
                    }
                }
                if (height != "X") {
                    if ($file.attr("data-height") != height) {
                        $file.addClass("invalid-selection");
                    }
                }
            });
        },
        // }}}
        // {{{ deleteSelectedFiles()
        deleteSelectedFiles: function() {
            var $fileContainer = $(".files .file-list");
            var $files = $fileContainer.find(".selected");
            var files = [];

            if ($files.length == 0) return;

            $files.each(function() {
                files.push($(this).attr("data-libref"));
            });

            var pos = $files.eq(0).offset();
            var url = baseUrl + "project/" + projectName + "/library/delete/";

            pos.top += 135;
            pos.left += 100;

            $body.depageShyDialogue({
                ok: {
                    title: locale.delete,
                    classes: 'default',
                    click: function(e) {
                        postForm(url, {
                            files: files
                        }).then(function() {
                            $files.parent().remove();
                            $fileContainer.trigger("selectionChange.depage");
                        }).catch(function() {
                            // ignore delete errors
                        });

                        return true;
                    }
                },
                cancel: {
                    title: locale.cancel
                }
            },{
                bind_el: false,
                directionMarker: true,
                actionActiveTimeout: 1000,
                title: locale.delete,
                message: locale.deleteQuestion
            });

            $body.data("depage.shyDialogue").showDialogue(pos.left, pos.top);
        },
        // }}}
        // {{{ chooseImageCenter()
        chooseImageCenter: function($thumb, $input) {
            var libid = $thumb.data("libid") || false
            if (!libid) {
                return;
            }
            var fileId = libid.match(/libid:\/\/(\d+)\/(.*)/)[1];
            var $dialog = $("<div class=\"dialog-full choose-image-center\"><div class=\"content\"><div class=\"dialog-bar\"></div><div class=\"center-selector scrollable-content\"><figure class=\"thumb\"></figure><div class=\"examples\"></div></div></div></div>");
            var $examples = $dialog.find(".examples");
            var $dialogBar = $dialog.find(".dialog-bar");
            var $zoomed = $dialog.find("figure.thumb");
            var $img = $thumb.find("img").clone(false);
            var $ok = $("<a class=\"button default\"></a>");
            var $reset = $("<a class=\"button\"></a>");
            var $cancel = $("<a class=\"button\"></a>");
            var $cursor = $("<a class=\"cursor\"></a>");
            var centerX = $thumb.data("center-x");
            var centerY = $thumb.data("center-y");
            var src = $img[0].src;
            var dragging = false;

            var createExample = function(className) {
                var $copy = $img
                    .clone(false);

                $copy[0].src = src.replace(/\.t\d+x\d+\.png$/, ".t320xX.jpg");

                $copy
                    .addClass(className)
                    .appendTo($examples);


                return $copy;
            }
            var moveCursor = function(x, y) {
                centerX = Math.min(100, Math.max(0, x));
                centerY = Math.min(100, Math.max(0, y));

                $cursor.css({
                    left: centerX + "%",
                    top:  centerY + "%"
                });
                $examples.children("img").css({
                    'object-position': centerX + "% " + centerY + "%"
                });
            };
            var save = function() {
                $thumb.attr("data-center-x", centerX);
                $thumb.attr("data-center-y", centerY);

                apiPost(baseUrl + "api/" + projectName + "/library/set-image-center/", {
                    fileId: fileId,
                    centerX: centerX,
                    centerY: centerY
                }).catch(function() {
                    // ignore save errors
                });
            };

            createExample("example1");
            createExample("example2");
            createExample("example3");
            createExample("example4");

            $img.attr("width", $thumb.attr("data-width"));
            $img.attr("height", $thumb.attr("data-height"));
            $img[0].src = src.replace(/\.t\d+x\d+\.png$/, ".t1024xX.jpg");

            $ok
                .text(locale.ok)
                .appendTo($dialogBar)
                .on("click", function() {
                    save();

                    localJS.removeImageCenterChooser($input);
                });
            $reset
                .text(locale.reset)
                .appendTo($dialogBar)
                .on("click", function() {
                    moveCursor(50, 50);
                });
            $cancel
                .text(locale.cancel)
                .appendTo($dialogBar)
                .on("click", function() {
                    localJS.removeImageCenterChooser();
                });

            $img.prependTo($zoomed);
            $("<h1>" + locale.chooseCenterHint + "</h1>").insertBefore($zoomed);
            $("<p>" + locale.chooseCenterExamples + "</p>").insertAfter($zoomed);
            $dialog.appendTo($body);
            $cursor
                .insertBefore($img);

            moveCursor(centerX, centerY);

            $zoomed
                .on("mousedown", function() {
                    dragging = true;
                })
                .on("mouseup", function(e) {
                    dragging = false;

                    var rect = this.getBoundingClientRect();

                    moveCursor(
                        Math.round((e.clientX - rect.left) / $img.width() * 100),
                        Math.round((e.clientY - rect.top) / $img.height() * 100)
                    );
                })
                .on("mousemove", function(e) {
                    if (!dragging) {
                        return;
                    }
                    var rect = this.getBoundingClientRect();

                    moveCursor(
                        Math.round((e.clientX - rect.left) / $img.width() * 100),
                        Math.round((e.clientY - rect.top) / $img.height() * 100)
                    );

                    e.stopPropagation();
                    e.preventDefault();

                    return false;
                });

            $(document).on("keyup.depageChooseImageCenter", function(e) {
                var key = e.which;
                if (key === 27) { // ESC
                    localJS.removeImageCenterChooser();
                } else if (key === 13) { // Enter
                    $ok.click();
                }
            });

            setTimeout(function() {
                $dialog.addClass("visible");
                $(".layout").addClass("no-live-help");
            }, 50);
        },
        // }}}
        // {{{ removeImageCenterChooser()
        removeImageCenterChooser: function($input) {
            var $dialog = $(".dialog-full.choose-image-center");

            if (typeof $input !== 'undefined') {
                var old = $input[0].value;
                $input[0].value = "";
                localJS.triggerNativeChange($input[0]);

                $input[0].value = old;
                localJS.triggerNativeChange($input[0]);
            }

            $dialog.removeClass("visible");
            $(".layout").removeClass("no-live-help");

            $(document).off("keyup.depageChooseImageCenter");

            setTimeout(function() {
                $dialog.remove();
            }, 500);
        },
        // }}}
        // {{{ addColor()
        addColor: function() {
            var $colorContainer = $(".colorscheme .color-list");
            var colorType = $colorContainer.children("ul").attr("data-type");
            var colorschemeId = $colorContainer.children("ul").attr("data-colorschemeid");
            var url = baseUrl + "project/" + projectName + "/colors/addColor/";

            postForm(url, {
                colorType: colorType
            }).then(function() {
                var url = baseUrl + "project/" + projectName + "/colors/edit/" + colorschemeId + "/";

                $colorContainer.removeClass("loaded");
                loadInto($colorContainer, url + "?ajax=true", null, function() {
                    localJS.setupColorList();
                    $colorContainer.trigger("selectionChange.depage");
                });
            }).catch(function() {
                // ignore add color errors
            });
        },
        // }}}
        // {{{ saveColor()
        saveColor: _.throttle(function(nodeId, value) {
            var xmldb = new DepageXmldb(baseUrl, projectName, "colors");
                xmldb.setAttribute(nodeId, "value", value, function() {
                    localJS.updateColorPreview();
                });
        }, 750, {
            leading: true,
            trailing: true
        }),
        // }}}
        // {{{ renameColor()
        renameColor: function(nodeId, value) {
            var url = baseUrl + "project/" + projectName + "/colors/renameColor/";

            postForm(url, {
                id: nodeId,
                name: value
            }).catch(function() {
                // ignore rename errors
            });
        },
        // }}}
        // {{{ deleteSelectedColor()
        deleteSelectedColor: function(nodeId) {
            var url = baseUrl + "project/" + projectName + "/colors/deleteColor/";
            var $colorContainer = $(".colorscheme .color-list");
            var $colors = $colorContainer.find(".selected");
            var colorId = $colors.attr("data-nodeid");

            if ($colors.length == 0) return;

            var pos = $colors.eq(0).offset();

            pos.top += 75;
            pos.left += 100;

            $body.depageShyDialogue({
                ok: {
                    title: locale.delete,
                    classes: 'default',
                    click: function(e) {
                        postForm(url, {
                            id: colorId
                        }).then(function() {
                            $colors.parent().remove();
                            $colorContainer.trigger("selectionChange.depage");
                        }).catch(function() {
                            // ignore delete errors
                        });
                    }
                },
                cancel: {
                    title: locale.cancel
                }
            },{
                bind_el: false,
                directionMarker: true,
                actionActiveTimeout: 1000,
                title: locale.delete,
                message: locale.deleteQuestion
            });

            $body.data("depage.shyDialogue").showDialogue(pos.left, pos.top);
        },
        // }}}
        // {{{ addNewPost()
        addNewPost: function(projectName) {
            var url = baseUrl + "project/" + projectName + "/add-new-post/";

            postForm(url, {
                projectName: projectName
            }).then(function(data) {
                if (!data.pageId) return;

                var url = baseUrl + "project/" + projectName + "/edit/" + data.pageId + "/";

                window.location = url;
            }).catch(function() {
                // ignore add post errors
            });
        },
        // }}}

        // {{{ setFormState()
        setFormState: function($form, disabled) {
            var $protectionInput = $form.find(".page-protection input");

            $form.find("input, select, textarea, button").not($protectionInput)
                .attr('disabled', disabled);

            $form.find(".textarea-content").each(function() {
                // the tiptap backend manages contenteditable through the
                // editor itself, so prefer the editor API when available
                var editor = this.parentElement && this.parentElement.editor;

                if (editor && editor.setEditable) {
                    editor.setEditable(!disabled);
                } else {
                    this.setAttribute("contenteditable", String(!disabled));
                }
            }).parent().toggleClass('disabled', disabled);

            $form.find("a.choose-file").toggleClass('disabled', disabled);

            $form.find("select").each(function() {
                // tom-select is loaded asynchronously by @depage/htmlform
                if (!this.tomselect) return;

                if (disabled) {
                    this.tomselect.disable();
                } else {
                    this.tomselect.enable();
                }
            });
        },
        // }}}

        // {{{ wakeFromSleep
        wakeFromSleep: function() {
            // @todo check if user is still logged in and show message when he isnt
            // @todo redirecto to login page when logged out?
            console.log("woken up from sleep? -> check login");
        },
        // }}}

        // {{{ updateAjaxContent
        updateAjaxContent: function() {
            if (window != window.top) {
                // don't call this in iframed content
                return;
            }
            var url = "overview/";
            var timeout = 5000;

            fetchText(baseUrl + url.trim() + "?ajax=true").then(function(responseText) {
                if (!responseText) {
                    return;
                }
                var $html = $(responseText);
                var found = false;

                // get children with ids and replace content
                $html.filter("[id]").each( function() {
                    var $el = $(this);
                    var id = this.id;
                    var newTimeout = $el.find("*[data-ajax-update-timeout]").data("ajax-update-timeout");

                    if (newTimeout && newTimeout < timeout) {
                        timeout = newTimeout;
                    }
                    var $target = $("#" + id);
                    if ($target.length > 0) {
                        $target.empty().append($el.children());
                        found = true;
                    }
                });

                // get script elements, skip the interface bundle itself:
                // re-appending it would evaluate the module a second time
                // and bind every handler twice
                $html.filter("script").each(function() {
                    var src = this.getAttribute("src") || "";

                    if (/\/interface\.js(\?|$)/.test(src)) {
                        return;
                    }
                    $body.append(this);
                });
                if (found) {
                    setTimeout(localJS.updateAjaxContent, timeout);
                }
            }).catch(function() {
                // ignore errors for background content refresh
            });
        },
        // }}}

        // {{{ onMobileSwitch
        onMobileSwitch: function(e) {
            localJS.updateLayoutButtons($body);

            if (e.matches) {
                // mobile
                $body.triggerHandler("switchLayout", "pages");
            } else {
                // default
                $body.triggerHandler("switchLayout", "split");
            }
        },
        // }}}
        // {{{ switchLayout
        switchLayout: function(event, layout) {
            var $layoutRoot = $(this);
            var $toolbarLayout = $layoutRoot.children(".layout-buttons");
            var $layoutButtons = $toolbarLayout.find("a");

            var currentLayout = layout;

            if (typeof event.data != "undefined" && typeof event.data.layout != "undefined") {
                currentLayout = event.data.layout;
            }

            if (availableLayouts.filter(l => l == currentLayout).length == 0) {
                currentLayout = availableLayouts[0];
            }

            if ($("div.preview").length === 0) {
                $(".preview-buttons").hide();
            } else {
                $(".preview-buttons").css({display: "inline-block"});
            }
            $layoutRoot
                .removeClass(function(i, className) {
                    var classes = className.split(" ");
                    classes = classes.filter(function(c) {
                        return c.match(/layout-/);
                    });
                    return classes.join('');
                })
                .addClass("layout-" + currentLayout);

            $layoutButtons
                .removeClass("active")
                .filter(".to-layout-" + currentLayout).addClass("active");

            if (currentLayout != "left-full") {
                localJS.updatePreview();
            }

            var currentTree = false;
            if (currentLayout == "pages") {
                currentTree = jstreeLibrary || jstreeColors || jstreePages || false;
            } else if (currentLayout == "document") {
                currentTree = jstreePagedata || false;
            }

            var $nonTreeLayouts = $(".layout-properties .file-list, .layout-properties .color-list, .layout-properties .doc-properties");
            if (currentTree && currentTree.element != null) {
                currentTree.gainFocus();
                $nonTreeLayouts.removeClass("focus");
            } else {
                $nonTreeLayouts.addClass("focus");
            }

            $layoutRoot.data("currentLayout", currentLayout);
        },
        // }}}
        // {{{ preview
        preview: function(url, updatedIds) {
            if (typeof url == 'undefined' || url[0] == "/") return;
            updatedIds = updatedIds || [];

            if (parent != window) {
                parent.depageCMS.preview(url);
            } else if ($previewFrame.length == 1) {
                var newUrl = unescape(url);
                var oldUrl = "";
                try {
                    oldUrl = $previewFrame[0].contentWindow.location.href;
                } catch(error) {
                }

                if (newUrl.substring(0, baseUrl.length) != baseUrl) {
                    newUrl = baseUrl + newUrl;
                }
                currentPreviewUrl = newUrl;

                if ($body.data("currentLayout") == "left-full") {
                    // @todo load preview when changing layout?
                    return;
                }

                clearTimeout(previewUpdateTimer);

                previewStarted = Date.now();
                previewLoading = true;

                if (oldUrl == newUrl) {
                    try {
                        var $iframe = $previewFrame.contents();

                        // only use live updated when changes are inside elements themselves
                        if (updatedIds.length == 0) {
                            $previewFrame[0].contentWindow.location.reload();

                            return;
                        }
                        fetchText(newUrl).then(function(data) {
                            var loaded = $.parseHTML(data);
                            let forceReload = false;
                            let forceReloadReason = "";

                            if (updatedIds.length == 2) {
                                // workaround for setting parent element in doc-properties to tree update
                                updatedIds.shift();
                            }

                            for (var i in updatedIds) {
                                var id = updatedIds[i];
                                var $current = $iframe.find("*[data-db-id='" + id + "']");
                                var $new = $(loaded).find("*[data-db-id='" + id + "']");
                                var $parent = $current.parent();

                                if ($new.attr("data-db-full-reload") == "true") {
                                    forceReload = true;
                                    forceReloadReason = "data-db-full-reload='true' on updated element";
                                    break;
                                }
                                if ($new.find("*[data-db-full-reload]").length > 0) {
                                    forceReload = true;
                                    forceReloadReason = "data-db-full-reload='true' on child of updated element";
                                    break;
                                }
                                if ($current.parents("*[data-db-full-reload='true']").length > 0) {
                                    forceReload = true;
                                    forceReloadReason = "data-db-full-reload='true' on parent of updated element";
                                    break;
                                }

                                $new.find("*").addBack().addClass("depage-live-edit-updated");

                                if ($current.length == 1 && $new.length == 1) {
                                    $current[0].outerHTML = $new[0].outerHTML;
                                } else {
                                    forceReload = true;
                                    forceReloadReason = "updated element not found in preview or new content";
                                    break;
                                }
                                $parent.find("*[data-db-id='" + id + "']")[0].dispatchEvent(new CustomEvent("depage-preview:updated", {
                                    bubbles: true,
                                    cancelable: true
                                }));
                            }

                            if (forceReload) {
                                $previewFrame[0].contentWindow.location.reload();
                                $previewFrame.one("load", () => { localJS.scrollCurrentDocPropertyIntoView() });
                            } else {
                                localJS.onPreviewUpdated();
                                localJS.scrollCurrentDocPropertyIntoView();
                            }
                        }).catch(function() {
                            $previewFrame[0].contentWindow.location.reload();
                        });
                    } catch(error) {
                        $previewFrame[0].contentWindow.location.reload();
                    }
                } else {
                    var $newFrame = $("<iframe />").insertAfter($previewFrame);
                    $previewFrame.remove();
                    $previewFrame = $newFrame.attr("id", "previewFrame");
                    $previewFrame.one("load", () => { localJS.hightlighCurrentDocProperty() });
                    $previewFrame.on("load", () => { localJS.onPreviewUpdated() });
                    $previewFrame[0].contentWindow.addEventListener('DOMContentLoaded', function() {
                        localJS.onPreviewUpdated();
                    });
                    $previewFrame[0].src = newUrl;
                }
            } else {
                // add preview frame
                var projectName = url.match(/project\/(.*)\/preview/)[1];

                fetchText(baseUrl + "project/" + projectName + "/edit/?ajax=true").then(function(data) {
                    var $result = $("<div></div>")
                        .html( data )
                        .find("div.preview")
                        .appendTo($body);

                    $previewFrame = $("#previewFrame");
                    $previewFrame.one("load", () => { localJS.hightlighCurrentDocProperty() });
                    $previewFrame.on("load", () => { localJS.onPreviewUpdated() });
                    $previewFrame[0].contentWindow.addEventListener('DOMContentLoaded', function() {
                        localJS.onPreviewUpdated();
                    });
                    currentPreviewUrl = unescape(url);
                    $previewFrame[0].src = currentPreviewUrl;

                    localJS.updateLayoutButtons($body);

                    if (mobileMediaQuery.matches) {
                        $body.triggerHandler("switchLayout", "preview");
                    } else {
                        $body.triggerHandler("switchLayout", "split");
                    }
                }).catch(function() {
                    // ignore edit view load errors
                });
            }
        },
        // }}}
        // {{{ updateLayoutButtons
        updateLayoutButtons: function($layoutRoot) {
            var layouts = [];

            var $toolbarLayout = $layoutRoot.children(".layout-buttons");
            if ($toolbarLayout.length == 0) {
                $toolbarLayout = $("<menu class=\"toolbar layout-buttons\" data-live-help=\"" + locale.layoutSwitchHelp + "\"></menu>").prependTo($layoutRoot);
            }

            $toolbarLayout.empty();

            if (mobileMediaQuery.matches) {
                if ($layoutRoot.children(".layout-tree").length == 1) {
                    layouts.push("pages");
                }
                if ($layoutRoot.children(".layout-tree-top").length == 1) {
                    layouts.push("pages");
                }
                if ($layoutRoot.children(".layout-tree-bottom").length == 1) {
                    layouts.push("document");
                }
                layouts.push("properties");
            } else {
                layouts.push("left-full");
                if ($layoutRoot.children(".preview").length == 1) {
                    layouts.push("split");
                }
            }
            if ($layoutRoot.children(".preview").length == 1) {
                layouts.push("preview");
            }

            // add layout button
            for (var i in layouts) {
                (function() {
                    var newLayout = layouts[i];
                    var tooltip = locale["layout-" + newLayout];
                    var activeClass = newLayout == $body.data("currentLayout") ? " active" : "";
                    $("<a class=\"toggle-button to-layout-" + newLayout + activeClass + "\" aria-label=\"" + tooltip + "\" data-tooltip=\"" + tooltip + "\"></a>")
                        .appendTo($toolbarLayout)
                        .on("click", function() {
                            $layoutRoot.triggerHandler("switchLayout", newLayout)
                        });
                })();
            }

            $toolbarLayout.toggleClass("visible", layouts.length > 1);
            availableLayouts = layouts;
        },
        // }}}
        // {{{ updatePreview
        updatePreview: _.throttle(function(updatedIds) {
            if (previewLoading) {
                setTimeout(function() {
                    localJS.updatePreview(updatedIds);
                }, previewLoadTime);

                return;
            }
            this.preview(currentPreviewUrl, updatedIds);
        }, 500, {
            leading: false,
            trailing: true
        }),
        // }}}
        // {{{ updateColorPreview
        updateColorPreview: function(colorscheme) {
            if (typeof colorscheme != 'undefined') {
                currentColorScheme = colorscheme
            }
            var url = currentLoadedUrl;

            if (!url) {
                url = baseUrl + "project/" + projectName + "/preview/html/dev/";
            }
            url = url.replace(/\?.*/, "");
            if (currentColorScheme != "Global Colors") {
                url += "?__dpPreviewColor=" + encodeURIComponent(currentColorScheme);
            }

            localJS.preview(url);
        },
        // }}}
        // {{{ hightlighCurrentDocProperty
        hightlighCurrentDocProperty: function() {
            try {
                var className = "depage-live-edit-highlight";
                var $iframe = $previewFrame.contents();
                var $current = $iframe.find("*[data-db-id='" + currentDocPropertyId + "']");

                $iframe.find("." + className).removeClass(className);
                if ($current.length == 1) {
                    $current.addClass(className);

                    localJS.scrollCurrentDocPropertyIntoView(true);
                }
            } catch(error) {
            }
        },
        // }}}
        // {{{ scrollCurrentDocPropertyIntoView
        scrollCurrentDocPropertyIntoView: function(force) {
            try {
                var $iframe = $previewFrame.contents();
                var $current = $iframe.find("*[data-db-id='" + currentDocPropertyId + "']");

                if ($current.length == 1) {
                    let block = "center";
                    let clientRect = $current[0].getBoundingClientRect();
                    let viewportHeight = $previewFrame.height();
                    let viewportWidth = $previewFrame.width();

                    if ($current.height() > viewportHeight - 100) {
                        block = "start";
                    }
                    if (force || !(
                        clientRect.top < viewportHeight &&
                        clientRect.bottom > 0 &&
                        clientRect.left < viewportWidth &&
                        clientRect.right > 0
                    )) {
                        $current[0].style.setProperty("scroll-margin-top", "10vh");
                        $current[0].scrollIntoView({ behavior: "smooth", block: block, inline: "nearest" });
                    }
                }
            } catch(error) {
            }
        },
        // }}}
        // {{{ onPreviewUpdated
        onPreviewUpdated: function() {
            var title = "",
                oldTitle,
                lastLoadTime;

            if (!previewLoading) {
                return;
            }

            previewLoading = false;
            lastLoadTime = Date.now() - previewStarted;
            previewLoadTime = lastLoadTime - 1000;
            previewLoadTime = Math.min(4000, Math.max(200, previewLoadTime));

            clearTimeout(previewUpdateTimer);
            previewUpdateTimer = setInterval(function () {
                try {
                    title = $previewFrame[0].contentDocument.title;
                    currentLoadedUrl = $previewFrame[0].contentWindow.location.href;
                } catch(error) {
                }

                if (title != oldTitle) {
                    $("div.preview header.info span.title")
                        .text(title)
                        .attr("data-tooltip", title);
                    oldTitle = title;
                }
            }, 500);
        },
        // }}}
        // {{{ edit
        edit: function(pName, page) {
            if (jstreePages) {
                apiPost(baseUrl + "api/" + pName + "/project/pageId/", { url: page }).then(function(data) {
                    var node = jstreePages.get_node(data.pageId);
                    if (node) {
                        jstreePages.activate_node(node);
                        jstreePages.get_node(node, true)[0].scrollIntoView();
                    }

                    $body.triggerHandler("switchLayout", "split");
                }).catch(function() {
                    $body.triggerHandler("switchLayout", "split");
                });
            } else {
                fetchText(baseUrl + "project/" + pName + "/edit/?ajax=true").then(function(data) {
                    var $result = $("<div></div>")
                        .html( data )
                        .find("div.edit")
                        .appendTo($body);
                    var $header = $result.find("header.info");
                    projectName = pName;
                    currentPreviewUrl = page;

                    localJS.setupTrees();

                    $body.triggerHandler("switchLayout", "split");
                }).catch(function() {
                    // ignore edit view load errors
                });
            }
            if (typeof window.history != 'undefined') {
                window.history.pushState(null, null, baseUrl + "project/" + pName + "/edit/");
            }
        },
        // }}}

        // {{{ handleNotifications
        handleNotifications: function(n) {
            var action = null;
            var duration = 3000;
            var options = {
                message: n.message,
                backend: 'html'
            };

            if (typeof n.options.link == 'string') {
                options.onClick = function() {
                    window.location = n.options.link;
                };
                options.duration = 10000;
            }

            $.depage.growl(n.title, options);
        },
        // }}}
        // {{{ handleTaskMessage
        handleTaskMessage: function(tasks) {
            var $wrappers = $(".task-progress");
            var percent = 0;
            var i, prop;

            for (prop in currentTasks) {
                currentTasks[prop] = false;
            }

            if (tasks.length > 0) {
                if (Object.keys(currentTasks).length == 0) {
                    $(".task-progress .task-list").text("");
                }
                $("#toolbarmain .task-progress").show();
            } else {
                localJS.cleanTaskProgress();
                $("#toolbarmain .task-progress").hide();
                $(".task-progress .task-list").text(locale.noCurrentTasks);

                return;
            }

            // render global progress
            // @todo keep number of tasks until back to zero
            percent = Math.round(tasks.reduce(function(a, task) { return a + task.percent; }, 0) / tasks.length);
            localJS.renderProgressFor($wrappers.children(".task-overview"), "global", "global", "", percent, "", "");

            // render local progress
            for (i = 0; i < tasks.length; i++) {
                var t = tasks[i];

                localJS.renderProgressFor($wrappers.children(".task-list"), t.id, t.name, t.project, t.percent, t.description, t.status);
            }

            localJS.cleanTaskProgress();

            clearTimeout(currentTasksTimeout);
            currentTasksTimeout = setTimeout(function() {
                localJS.cleanTaskProgress(true);
            }, 2500);
        },
        // }}}
        // {{{ renderProgressFor
        renderProgressFor: function($wrappers, taskId, name, project, percent, description, status) {
            var lastFrame = +(new Date()) - 100;

            $wrappers.each(function(i, wrapper) {
                var id = "task-progress-" + i + "-" + taskId;
                var $t = $("#" + id);
                var $b;

                currentTasks[id] = true;

                if ($t.length == 0) {
                    $t = $("<div id=\"" + id + "\"><strong></strong><progress max=\"100\"></progress><em></em><br /><em></em></div>").appendTo(wrapper);

                    if (taskId != "global") {
                        $b = $("<a class=\"button\"></a>")
                            .text(locale.delete)
                            .appendTo($t)
                            .depageShyDialogue({
                                ok: {
                                    title: locale.delete,
                                    classes: 'default',
                                    click: function(e) {
                                        apiPost(baseUrl + "api/-/task/delete/", { taskId: taskId }).catch(function() {
                                            // ignore task delete errors
                                        });

                                        return true;
                                    }
                                },
                                cancel: {
                                    title: locale.cancel
                                }
                            },{
                                title: locale.delete,
                                message : locale.deleteQuestion,
                                actionActiveTimeout: 1000,
                                directionMarker: true
                            });
                    }
                }

                var $p = $t.children("progress");
                var $pText = $t.children("strong");
                var targetP = percent;
                var lastP = parseFloat($p.attr("value")) || 0;

                $pText.text(lastP + "%");
                if (lastP != 0) {
                    $p.attr("value", lastP);
                }
                $t.children("em").eq(0).text(name);
                $t.children("em").eq(1).text(description);

                if (status == 'failed') {
                    $t.addClass("error");
                }

                animLoop(function(deltaT, now) {
                    var timeDiff = now - lastFrame;
                    if (timeDiff > 1000) {
                        // run for maximal 1 second until next update from websocket server
                        return false;
                    }

                    var newP = lerp(lastP, targetP, timeDiff / 1000);
                    var newPfloored = Math.floor(newP);

                    if (newP - newPfloored < 1) {
                        newP = newPfloored;
                    }
                    if (lastP == newP) {
                        return;
                    }

                    lastP = newP;

                    $pText.text(newP + "%");
                    if (newP != 0) {
                        $p.attr("value", newP);
                    }
                });
            });
        },
        // }}}
        // {{{ cleanTaskProgress
        cleanTaskProgress: function(force) {
            for (var prop in currentTasks) {
                if (force || !currentTasks[prop]) {
                    $("#" + prop).remove();

                    delete currentTasks[prop];
                }
            }
        },
        // }}}

        // {{{ addToolbarButton
        addToolbarButton: function($container, name, className, callback) {
            var $button = $("<a></a>");
            $button
                .text(name)
                .addClass("button")
                .addClass(className)
                .attr("title", name)
                .on("click", function() {
                    if (!$(this).hasClass("disabled")) callback.apply(this);
                });

            $button.appendTo($container);

            return $button;
        },
        // }}}

        // {{{ logout
        logout: function() {
            var logoutUrl = baseUrl + "logout/";

            fetch(logoutUrl, {
                cache: "no-store"
            }).finally(function() {
                window.location = baseUrl;
            }).catch(function() {
                window.location = logoutUrl;
            });
        }
        // }}}
    };

    return localJS;
})();

// expose globally, e.g. for preview frames calling parent.depageCMS
// (guarded, because if this module gets evaluated more than once — e.g.
// when a page erroneously contains the script tag twice — the instance
// that actually initialized must stay the one the frames talk to)
if (!window.depageCMS) {
    window.depageCMS = depageCMS;
}

// {{{ register events
$(document).ready(function() {
    // initialize only once, even if this module was evaluated more than
    // once: a second run would duplicate all toolbar elements and bind
    // every handler twice
    if (window.__depageCMSInitialized) {
        var scripts = Array.prototype.map.call(
            document.querySelectorAll('script[src*="interface.js"]'),
            function(s) { return s.src; }
        );
        console.warn(
            "depage-cms: interface.js was evaluated more than once — skipping duplicate initialization",
            { module: import.meta.url, scriptTags: scripts }
        );

        return;
    }
    window.__depageCMSInitialized = true;

    // initialize all depage-forms in the initial document (replaces the
    // auto-init of the old effect.js); forms loaded later through ajax
    // are set up explicitly via setupForm()
    setup();

    depageCMS.ready();
});
// }}}

// vim:set ft=javascript sw=4 sts=4 fdm=marker :
