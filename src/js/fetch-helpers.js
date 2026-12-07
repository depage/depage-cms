/*
 * @file    fetch-helpers.js
 *
 * Native fetch helpers to replace jQuery AJAX calls.
 */

// POST with form-encoded body (matches $.post behavior)
// Returns the parsed JSON response if possible, otherwise the text.
export async function postForm(url, data) {
    var params = new URLSearchParams();

    for (var key in data) {
        if (!data.hasOwnProperty(key)) continue;

        var value = data[key];

        if (Array.isArray(value)) {
            // jQuery serializes arrays as key[]=a&key[]=b
            for (var i = 0; i < value.length; i++) {
                params.append(key + "[]", value[i]);
            }
        } else {
            params.append(key, value);
        }
    }

    var response = await fetch(url, {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"
        },
        body: params.toString()
    });

    if (!response.ok) {
        throw new Error("HTTP " + response.status);
    }

    // Try to parse as JSON, fall back to text
    var text = await response.text();
    try {
        return JSON.parse(text);
    } catch (e) {
        return text;
    }
}

// GET returning text (for HTML fragments)
export async function fetchText(url) {
    var response = await fetch(url);
    if (!response.ok) {
        throw new Error("HTTP " + response.status);
    }
    return response.text();
}

// GET returning parsed JSON
export async function fetchJson(url) {
    var response = await fetch(url);
    if (!response.ok) {
        throw new Error("HTTP " + response.status);
    }
    return response.json();
}

// POST with JSON body (for API calls that expect JSON)
export async function apiPost(url, data) {
    var response = await fetch(url, {
        method: "POST",
        headers: {
            "Content-Type": "application/json"
        },
        body: JSON.stringify(data)
    });

    if (!response.ok) {
        throw new Error("HTTP " + response.status);
    }

    return response.json();
}

// Replace jQuery .load() — fetch HTML and inject into container
// $container is a jQuery object
// selector is an optional jQuery selector to extract from the response (e.g. "ul.results > *")
export async function loadInto($container, url, selector, callback) {
    try {
        var html = await fetchText(url);
        var $html = $(html);

        if (selector) {
            // Extract matching elements from the response
            var $extracted = $html.filter(selector);
            if ($extracted.length === 0) {
                $extracted = $html.find(selector);
            }
            $container.empty().append($extracted);
        } else {
            $container.html(html);
        }

        if (callback) {
            callback.call($container[0]);
        }
    } catch (e) {
        console.error("load failed:", url, e);
    }
}