/**
 * LunarShield Settings: reads out the notices that arrive with the page after an action, such as
 * "Settings saved." or a syslog test result. Screen readers only announce text that changes after
 * the page has loaded, so this hands each notice's text to wp.a11y.speak() (WordPress's own
 * announcer) without moving focus. Without this script, the notices are still shown as before.
 */
(function () {
    'use strict';

    var NOTICES = '.wrap .settings-error, .wrap [data-lunarshield-announce]';
    // Give the screen reader a moment to finish announcing the new page first.
    var DELAY_MS = 500;

    function announce() {
        if (!window.wp || !window.wp.a11y || typeof window.wp.a11y.speak !== 'function') {
            return;
        }

        var messages = [];
        var urgent = false;
        document.querySelectorAll(NOTICES).forEach(function (notice) {
            // The paragraph only: not the "Dismiss this notice." button WordPress adds.
            var text = (notice.querySelector('p') || notice).textContent.trim();
            if (text !== '') {
                messages.push(text);
                urgent = urgent || notice.classList.contains('notice-error');
            }
        });

        if (messages.length > 0) {
            window.wp.a11y.speak(messages.join(' '), urgent ? 'assertive' : 'polite');
        }
    }

    function later() {
        window.setTimeout(announce, DELAY_MS);
    }

    if (document.readyState === 'complete') {
        later();
    } else {
        window.addEventListener('load', later);
    }
})();
