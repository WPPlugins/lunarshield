/**
 * LunarShield Reports: updates the "Recent events" section in place when searching, filtering,
 * sorting or paging, so the page doesn't reload and jump. It fetches the same admin page a normal
 * link would load (same login and capability checks, same escaping) and swaps in only that
 * section. Without this script, or if a request fails, the browser loads the page normally.
 */
(function () {
    'use strict';

    var SECTION_ID = 'lunarshield-recent';
    var STATUS_ID = 'lunarshield-recent-status';
    var pending = null;

    function section(doc) {
        return (doc || document).getElementById(SECTION_ID);
    }

    /** Only links back to this page's recent events, on this site. */
    function eventsUrl(href) {
        try {
            var url = new URL(href, window.location.href);
            if (url.origin !== window.location.origin || url.hash !== '#recent-events' || url.searchParams.get('page') !== 'lunarshield-reports') {
                return null;
            }
            return url.toString();
        } catch (e) {
            return null;
        }
    }

    function announce(current) {
        var status = document.getElementById(STATUS_ID);
        if (!status) {
            return;
        }
        var count = current.querySelector('.displaying-num');
        status.textContent = count ? count.textContent.trim() : (current.querySelector('.lunarshield-events tbody td') || {}).textContent || '';
    }

    /** reveal: scroll to the results (for links outside the section, like the top tables). */
    function load(url, push, reveal) {
        var current = section();
        if (!current || !window.fetch || !window.DOMParser) {
            window.location.href = url;
            return;
        }

        if (pending) {
            pending.abort();
        }
        pending = window.AbortController ? new AbortController() : null;
        var focusedId = document.activeElement && current.contains(document.activeElement) ? document.activeElement.id : '';
        current.setAttribute('aria-busy', 'true');

        window.fetch(url, {credentials: 'same-origin', headers: {Accept: 'text/html'}, signal: pending ? pending.signal : undefined})
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.text();
            })
            .then(function (html) {
                // Parsed, not executed: DOMParser never runs scripts. A login page (expired
                // session) has no section, which falls back to a normal page load below.
                var next = section(new window.DOMParser().parseFromString(html, 'text/html'));
                if (!next) {
                    throw new Error('Recent events not found');
                }
                var replacement = document.importNode(next, true);
                current.replaceWith(replacement);
                if (push) {
                    window.history.pushState({lunarshield: true}, '', url);
                }
                var heading = document.getElementById('recent-events');
                var focusTarget = (focusedId && document.getElementById(focusedId)) || heading;
                if (focusTarget) {
                    focusTarget.focus({preventScroll: true});
                }
                if (reveal && heading) {
                    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    heading.scrollIntoView({behavior: reduce ? 'auto' : 'smooth', block: 'start'});
                }
                announce(replacement);
            })
            .catch(function (error) {
                if (error && error.name === 'AbortError') {
                    return;
                }
                window.location.href = url;
            });
    }

    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return; // let new-tab and other modified clicks behave normally
        }
        var link = event.target.closest ? event.target.closest('a[href]') : null;
        var url = link && !link.target ? eventsUrl(link.href) : null;
        if (url) {
            event.preventDefault();
            load(url, true, !section().contains(link));
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form.classList || !form.classList.contains('lunarshield-filters') || (form.method || '').toLowerCase() !== 'get') {
            return;
        }
        // Focus returns to the button that was pressed once the results are in.
        if (event.submitter && event.submitter.id) {
            event.submitter.focus({preventScroll: true});
        }
        var url = new URL(form.action, window.location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        url.hash = 'recent-events';
        event.preventDefault();
        load(url.toString(), true, false);
    });

    window.addEventListener('popstate', function () {
        var url = eventsUrl(window.location.href);
        if (url || (window.history.state && window.history.state.lunarshield)) {
            load(window.location.href, false, false);
        }
    });

    // The first view needs a state too, so Back from a filtered view comes back here in place.
    if (section() && !window.history.state) {
        window.history.replaceState({lunarshield: true}, '', window.location.href);
    }
}());
