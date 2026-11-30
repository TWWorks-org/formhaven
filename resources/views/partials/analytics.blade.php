{{--
    Self-hosted Umami, configured in config/services.php (App\Support\Umami).
    With no website id or script URL, nothing below renders.
    Page views, load times (data-performance) and JavaScript errors (data-errors):
    no session recorder and no account ID. On public pages it also counts which
    marked sections were scrolled to (the first script below sends
    view:<section> once per page load for each [data-section] block) and which
    marked buttons were clicked (data-click="click:<section>:<label>", from
    App\Support\Umami::click, sent by the same script). Both send the name from
    the markup only: no page text, no cookie, no storage, no ID. The click
    listener only reads the attribute: it never stops or delays the click, so a
    link opens whether or not the analytics server answers. Signups are sent by the server
    (App\Support\Umami), because they finish after the visitor is signed in.
    Included in the public and sign-in layouts only. data-domains keeps local
    and staging hosts silent; data-do-not-track honours the browser's Do Not Track.

    Three guards, so nothing about a customer reaches the analytics database:
    - nothing loads while someone is signed in (the privacy policy says so);
    - pages whose URL carries a one-time value (a {token} or {hash} route
      parameter such as reset-password/{token}, or a signed URL) load no tracker;
    - everywhere else the query string is dropped before sending, except utm_*
      campaign tags (OAuth state, codes and emails never leave the browser).
      Error reports skip this hook: the tracker already cuts their URL to the
      path and scrubs emails and tokens from the message.
--}}
@php
    $umamiRoute = request()->route();
    $umamiScript = \App\Support\Umami::scriptUrl();
    $umamiSkip = $umamiScript === null
        || auth()->check()
        || request()->has('signature')
        || ($umamiRoute && array_intersect($umamiRoute->parameterNames(), ['token', 'hash']) !== []);
@endphp
@unless ($umamiSkip)
    <script>
        (function () {
            try {
                var queue = [], tries = 0, timer = null;
                var ready = function () { return window.umami && typeof window.umami.track === 'function'; };
                var track = function (name) {
                    try {
                        var sent = window.umami.track(name);
                        if (sent && typeof sent.catch === 'function') sent.catch(function () {});
                    } catch (e) {}
                };
                // The tracker loads with defer: names seen before it is there wait up to 10 seconds (40 x 250 ms).
                var flush = function () {
                    try {
                        tries++;
                        if (ready()) { while (queue.length) track(queue.shift()); }
                        else if (tries >= 40) { queue = []; }
                        if (!queue.length && timer) { clearInterval(timer); timer = null; }
                    } catch (e) {}
                };
                var send = function (name) {
                    try {
                        if (!name) return;
                        if (ready()) { track(name); return; }
                        if (tries >= 40) return;
                        queue.push(name);
                        if (!timer) timer = setInterval(flush, 250);
                    } catch (e) {}
                };
                // Clicks on marked buttons and links. Capture phase, read only: the click itself is never touched.
                document.addEventListener('click', function (e) {
                    try {
                        var el = e.target && e.target.closest && e.target.closest('[data-click]');
                        if (el) send(el.getAttribute('data-click'));
                    } catch (err) {}
                }, true);
                if (!('IntersectionObserver' in window)) return;
                var start = function () {
                    try {
                        var observer = new IntersectionObserver(function (entries) {
                            try {
                                entries.forEach(function (entry) {
                                    if (!entry.isIntersecting) return;
                                    observer.unobserve(entry.target);
                                    var slug = entry.target.getAttribute('data-section');
                                    if (slug) send('view:' + slug);
                                });
                            } catch (e) {}
                        }, { rootMargin: '0px 0px -50% 0px', threshold: 0 });
                        document.querySelectorAll('[data-section]').forEach(function (el) { observer.observe(el); });
                    } catch (e) {}
                };
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
                else start();
            } catch (e) {}
        })();
    </script>
    <script>
        window.umamiBeforeSend = function (type, payload) {
            try {
                if (type !== 'error' && payload && payload.url) {
                    var u = new URL(payload.url, location.href);
                    var keep = new URLSearchParams();
                    u.searchParams.forEach(function (v, k) { if (k.indexOf('utm_') === 0) keep.append(k, v); });
                    u.search = keep.toString();
                    payload.url = u.toString();
                }
            } catch (e) {}
            return payload;
        };
    </script>
    <script defer src="{{ $umamiScript }}" data-website-id="{{ \App\Support\Umami::websiteId() }}" data-domains="{{ \App\Support\Umami::domain() }}" data-do-not-track="true" data-performance="true" data-errors="true" data-before-send="umamiBeforeSend"></script>
@endunless
