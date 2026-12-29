{{-- The lobby screen. It must run for weeks in the browser of an old TV, so everything here is plain: no flexbox or grid,
     no CSS variables, and a script in the JavaScript of 2009. See app/Services/LobbyDisplay/README.md before changing it. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ config('app.supported_locales.'.app()->getLocale().'.dir', 'ltr') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $organization }}</title>
    <style>
        * { box-sizing: border-box; }
        html { font-size: 20px; font-size: 2.6vmin; }
        html, body { height: 100%; margin: 0; overflow: hidden; background: #0b1530; color: #f8fafc; cursor: none; }
        body { font-family: 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; line-height: 1.3; }
        h1, h2, p { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 0.35em 0; border-top: 1px solid #26345c; vertical-align: top; }
        tr:first-child td { border-top: 0; }
        .top { position: absolute; top: 4%; left: 4%; right: 4%; height: 15%; }
        .name { font-size: 2rem; font-weight: 700; }
        .clock { float: right; font-size: 3.6rem; font-weight: 700; line-height: 1; }
        .soft { color: #b6c2de; }
        .top p { font-size: 1.2rem; }
        .accent { color: #fcd34d; }
        .main { position: absolute; top: 22%; bottom: 7%; left: 4%; right: 4%; }
        .side { position: absolute; top: 22%; bottom: 7%; left: 4%; width: 31%; overflow: hidden; font-size: 1.1rem; }
        .side + .main { left: 39%; }
        .slide { display: none; position: absolute; top: 0; bottom: 0; left: 0; right: 0; overflow: hidden; font-size: 1.5rem; word-wrap: break-word; }
        .on { display: block; }
        h2 { font-size: 1.7em; margin-bottom: 0.35em; color: #fcd34d; }
        .time { text-align: right; white-space: nowrap; font-weight: 700; padding-left: 1em; }
        .half { float: left; width: 47%; }
        .half + .half { float: right; }
        .below { clear: both; padding-top: 0.8em; }
        .days { table-layout: fixed; }
        .days td { border: 0; padding: 0 1em 0 0; }
        .entry { margin-top: 0.6em; }
        .entry b { display: block; font-size: 1.15em; }
        .small { font-size: 0.75em; }
        .message { font-size: 1.35em; line-height: 1.45; white-space: pre-line; }
        .tube { float: left; position: relative; width: 4.5em; height: 13em; margin-right: 2.5em; border: 0.25em solid #b6c2de; border-radius: 2.25em; overflow: hidden; }
        .fill { position: absolute; left: 0; right: 0; bottom: 0; background: #f59e0b; }
        .raised { font-size: 3em; font-weight: 700; line-height: 1.2; }
        .stale { display: none; position: absolute; bottom: 1.5%; left: 4%; right: 4%; font-size: 0.9rem; color: #fca5a5; }
        [dir=rtl] .clock { float: left; }
        [dir=rtl] .side { left: auto; right: 4%; }
        [dir=rtl] .side + .main { left: 4%; right: 39%; }
        [dir=rtl] .time { text-align: left; padding-left: 0; padding-right: 1em; }
        [dir=rtl] .half { float: right; }
        [dir=rtl] .half + .half { float: left; }
        [dir=rtl] .days td { padding: 0 0 0 1em; }
        [dir=rtl] .tube { float: right; margin-right: 0; margin-left: 2.5em; }
    </style>
</head>
<body>
    <div id="screen" data-url="{{ route('lobby-display.content', $token, false) }}">@include('lobby-display.content')</div>
    <div id="stale" class="stale">{{ __('Not connected. This may be out of date.') }}</div>
    <script>
        (function () {
            var UPDATE_EVERY = 300, RETRY_AFTER = 60, STALE_AFTER = 900, RELOAD_AFTER = 43200;
            var screen = document.getElementById('screen');
            var stale = document.getElementById('stale');
            // Seconds since the page opened. Not Date: a TV's clock jumps when it finds the network.
            var clockSource = window.performance && performance.now ? performance : null;
            var opened = new Date().getTime();
            var now = function () { return clockSource ? clockSource.now() / 1000 : (new Date().getTime() - opened) / 1000; };

            var waiting = null;   // new content, put up when the current slide's time is over
            var asking = false;
            var nextAsk = UPDATE_EVERY;
            var updated = now();
            var turned = now();
            var index = 0;
            var slides, clock, wall, wallAt, seconds, build;

            // Shrinks text that doesn't fit, since nobody can scroll.
            function fit(box) {
                var full = parseFloat(window.getComputedStyle(box, null).fontSize);
                for (var size = 96; size >= 40 && (box.scrollHeight > box.clientHeight + 1 || box.scrollWidth > box.clientWidth + 1); size -= 4) {
                    box.style.fontSize = (full * size / 100) + 'px';
                }
            }

            function show(i) {
                for (var n = 0; n < slides.length; n++) {
                    slides[n].className = n === i ? 'slide on' : 'slide';
                }
                index = i;
                turned = now();
                if (slides[i] && !slides[i].getAttribute('data-fitted')) {
                    slides[i].setAttribute('data-fitted', '1');
                    fit(slides[i]);
                }
            }

            // Reads what is on the page. The old elements are gone by now, and nothing else may keep a reference to them.
            function start(i) {
                var content = document.getElementById('content');
                slides = [];
                clock = document.getElementById('clock');
                if (!content) { return; }
                var found = content.querySelectorAll('.slide');
                for (var n = 0; n < found.length; n++) { slides.push(found[n]); }
                wall = Number(content.getAttribute('data-wall'));
                wallAt = updated;
                seconds = Number(content.getAttribute('data-seconds'));
                build = content.getAttribute('data-build');
                var side = document.getElementById('side');
                if (side) { fit(side); }
                show(slides.length ? i % slides.length : 0);
            }

            function tellTime() {
                if (!clock) { return; }
                var time = new Date((wall + now() - wallAt) * 1000);   // the synagogue's clock time, held as UTC
                var hours = time.getUTCHours(), minutes = time.getUTCMinutes();
                if (clock.getAttribute('data-hours') === '12') { hours = hours % 12 || 12; }
                var text = hours + ':' + (minutes < 10 ? '0' : '') + minutes;
                if (clock.innerHTML !== text) { clock.innerHTML = text; }
            }

            function ask() {
                var request = new XMLHttpRequest();
                asking = true;
                request.open('GET', screen.getAttribute('data-url'), true);
                request.timeout = 30000;
                request.onreadystatechange = function () {
                    if (request.readyState !== 4) { return; }
                    request.onreadystatechange = null;
                    asking = false;
                    nextAsk = now() + RETRY_AFTER;
                    if (request.status === 200 && request.responseText.indexOf('id="content"') !== -1) {
                        nextAsk = now() + UPDATE_EVERY;
                        updated = now();
                        waiting = request.responseText;
                    } else if (request.status === 404) {
                        // Turned off, or given a new address. Keep asking, in case it is turned on again.
                        updated = now();
                        waiting = '';
                    }
                };
                request.send();
            }

            function change() {
                var html = waiting;
                waiting = null;
                var next = index + 1;
                screen.innerHTML = html;
                var content = document.getElementById('content');
                // A fresh page after an upgrade, and twice a day so that nothing can build up. Only now, when the server has just
                // answered: a TV that reloads without a network is left on an error page.
                if (content && ((build && content.getAttribute('data-build') !== build) || now() > RELOAD_AFTER)) {
                    window.location.reload();
                    return;
                }
                start(next);
            }

            start(0);
            tellTime();
            setInterval(function () {
                var time = now();
                if (!asking && time >= nextAsk) { ask(); }
                if (!slides.length || time - turned >= seconds) {
                    if (waiting !== null) { change(); }
                    else if (slides.length > 1) { show((index + 1) % slides.length); }
                } else if (waiting === '') { change(); }
                tellTime();
                stale.style.display = time - updated > STALE_AFTER ? 'block' : 'none';
            }, 1000);
        })();
    </script>
</body>
</html>
