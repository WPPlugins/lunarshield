=== LunarShield ===
Contributors: moonbaseoneit
Tags: security, hardening, login, rate-limiter
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Security hardening utilities for WordPress, including rate limiting, uploads hardening, and admin security settings.

== Description ==

LunarShield helps site administrators reduce common attack surfaces with a focused set of hardening controls:

* Login rate limiting for the login form, XML-RPC and REST API application passwords
* A Reports page: who is attacking (top IPs and targeted usernames), what is blocked right now with one-click Unblock, and every security event with search, filters and sorting
* Correct visitor IPs behind Cloudflare, load balancers and reverse proxies
* Export security events as CSV or JSON, and send them to your own syslog server or SIEM (UDP, TCP or encrypted TLS)
* Privacy built in: retention period, optional IP shortening, personal data export and erasure, and suggested privacy policy text
* Settings in plain language, grouped into tabs, with a Help tab that explains each one
* Uploads directory PHP execution protection
* Optional WordPress version hiding

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/lunarshield`, or install through the WordPress plugins screen.
2. Activate the plugin through the `Plugins` screen in WordPress.
3. Go to `LunarShield` in wp-admin to configure security settings.

== FAQ ==

= Does this plugin require command line tools? =

No. End users can install and configure LunarShield from WordPress admin.

= My site is behind Cloudflare or a proxy. What should I set? =

Go to LunarShield → Settings → Visitor IP and answer "How do visitors reach your site?". "What we
see" shows how your own visit arrived, and LunarShield marks the matching answer as recommended.
Choose "Through Cloudflare" if your site uses Cloudflare's proxy (orange cloud). For your own load
balancer or reverse proxy, choose "Through another proxy or load balancer", then under Advanced
pick the header it sets (usually X-Forwarded-For) and list its IP addresses. Headers are only
believed for requests that arrive from those addresses, so visitors cannot fake their address.
Choose "Directly" if your site is not behind a proxy.

= Does LunarShield contact any outside service? =

Only if you turn on "Keep Cloudflare's address list up to date" or remote syslog. Both are off by default. See External services below.

= What personal data does LunarShield store? =

For each login attempt (successful, failed or blocked) LunarShield records the time, the IP address, the username or email entered, the browser's user agent and the sign-in method, to protect your site and power the Reports page. Passwords are never stored. Records are deleted after the retention period (Settings → Reports & privacy, 30 days by default). Turn on "Shorten IP addresses" to store shortened IPs (203.0.113.77 becomes 203.0.113.0); blocking still uses the full address. LunarShield adds suggested text to Settings → Privacy → Policy Guide, and works with Tools → Export Personal Data and Erase Personal Data. Erasing blanks a person's IP, username and browser on their events but keeps the events, so attack counts stay right.

= Is this multisite compatible? =

Not yet. Multisite support is planned for a future release.

== External services ==

LunarShield works without contacting any outside service. One optional setting uses Cloudflare:

* **What:** Cloudflare's list of its own IP address ranges, from `https://api.cloudflare.com/client/v4/ips`.
* **Why:** so that, when your site is set to reach visitors through Cloudflare, a range Cloudflare adds is recognised before the next LunarShield update. Without it, LunarShield uses the list bundled with the plugin.
* **When:** once a week, only while Cloudflare is trusted (the "Through Cloudflare" answer, or "Also trust Cloudflare") and "Keep Cloudflare's address list up to date" is turned on under LunarShield → Settings → Visitor IP → Advanced. It is off by default.
* **What is sent:** a plain request for the list, with the user agent `LunarShield/<version>`. No information about your site, its visitors or its users is sent. As with any web request, Cloudflare sees your server's IP address.
* Cloudflare's [terms of use](https://www.cloudflare.com/website-terms/) and [privacy policy](https://www.cloudflare.com/privacypolicy/).

LunarShield can also send security events to a syslog server you choose (your own server or SIEM, not a service run by LunarShield):

* **What:** the server you enter under LunarShield → Settings → Logging → Remote syslog.
* **Why:** so your security events reach your own log monitoring as they happen.
* **When:** only while "Send events to a syslog server" is turned on and a server is entered. It is off by default. "Send test event" sends one test message with no personal data.
* **What is sent:** each security event, in the standard RFC 5424 format: the time, the event type, the IP address (shortened if "Shorten IP addresses" is on), the username tried, the user ID, the sign-in method, the browser's user agent and your site's host name. Passwords are never sent. Choose TLS (encrypted, and the server's certificate is checked) whenever your server supports it; TCP and UDP are not encrypted, so use them only when the server is on a private network or VPN. Events are sent within moments of happening, after the page has loaded, and retried every 15 minutes while the server can't be reached. The server keeps these events under its own retention settings.

== Changelog ==

= 1.3.0 =

* New: The Visitor IP tab asks one question, "How do visitors reach your site?": Directly, Through Cloudflare, or Through another proxy or load balancer. LunarShield sets up the details for you, "What we see" shows how your own visit arrived, and the proxy details are under Advanced.
* New: If your own visit shows the Visitor IP answer is wrong (for example, your site is behind Cloudflare but set to Directly), a notice on the Dashboard and LunarShield pages explains it, with a one-click "Use Cloudflare settings". Once dismissed, it stays hidden until something changes.
* New: "At a glance" at the top of the Login protection tab shows each area's status and what we recommend, with a link to its tab.
* Accessibility: Every settings field now has a proper label for screen readers, and IP addresses on the Reports page have enough contrast (WCAG 2.2 AA).
* Tested with WordPress 7.2.

= 1.2.0 =

* New: Export security events as CSV or JSON from the Reports page, for the current search and filters.
* New: Send security events to your own syslog server or SIEM in the standard RFC 5424 format, over UDP, TCP or encrypted TLS (the server's certificate is always checked). Events are sent after the page has loaded and retried while the server is down, so logins never wait. Off by default; "Send test event" checks the connection.
* New: The settings page is grouped into tabs (Login protection, Visitor IP, Hardening, Reports & privacy, Logging). Every option is explained in plain language with a recommendation, and the Help tab (top right) has the details.
* Changed: "Which events" for the server log offers three plain choices instead of eight log levels. Your current setting keeps working.
* Fix: "Settings saved." now shows after saving the settings page.

= 1.1.0 =

* New: Reports page with a 24-hour, 7-day and 30-day summary, the top attacking IPs and most-targeted usernames, which IPs are blocked right now with one-click Unblock, and every security event with search (IP, CIDR range or username), filters, sorting and paging. Works on phones.
* New: Security events (failed, blocked and successful logins, settings changes, Unblock) are stored in their own table and deleted after the retention period (Settings → Reports, 30 days by default). Replaces the old counters.
* New: REST API application passwords are now rate limited like the login form. Wrong guesses count toward the same per-IP limit, and a blocked address gets the same answer for a right or wrong password.
* New: Successful XML-RPC and application-password logins are recorded, at most once an hour per user, address and method.
* New: Privacy: optional IP anonymization, Tools → Export and Erase Personal Data support, and suggested privacy policy text.
* New: Optional weekly update of Cloudflare's IP ranges (off by default; contacts api.cloudflare.com only when turned on).

= 1.0.2 =

* New: Client IP detection settings for sites behind Cloudflare, load balancers or reverse proxies. The login rate limiter now blocks the real visitor instead of the proxy's shared address.
* New: "Detected IP" status on the settings page, with a one-click "Use Cloudflare settings" when your request comes through Cloudflare.
* Security: forwarded headers are only trusted from proxies you trust; IPv6 addresses are normalized so one visitor cannot appear as several.

= 1.0.1 =

* Fix: enabling "Disable PHP execution in uploads" no longer causes a fatal error on sites where `FS_CHMOD_FILE` is not defined.
* Tested with WordPress 7.0 and 7.1.
* Admin stylesheet is now versioned with the plugin version for correct cache busting.

= 1.0.0 =

* Initial stable release.

== Upgrade Notice ==

= 1.3.0 =

Easier Visitor IP setup with one question and a warning when the answer looks wrong, an "At a glance" summary on the settings page, and accessibility fixes. Tested with WordPress 7.2.

= 1.2.0 =

Export events as CSV or JSON, send them to your own syslog server (UDP, TCP or TLS), and a clearer settings page with tabs and plain-language help.

= 1.1.0 =

New Reports page showing who is attacking, with one-click Unblock. Application-password guessing over the REST API is now rate limited. Login events are now stored for the retention period; see the FAQ for privacy options.

= 1.0.2 =

Sites behind Cloudflare or a reverse proxy: open LunarShield → Settings → Client IP detection so the rate limiter blocks attackers, not your proxy.

= 1.0.1 =

Fixes a fatal error when enabling uploads PHP execution protection. Recommended for all users.
