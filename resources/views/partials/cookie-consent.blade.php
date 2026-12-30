{{-- Panel akceptacji cookie. Samodzielny: własny skrypt, zgoda w localStorage.
     Spójny z nawigacją (bg-ink-raised, backdrop-blur, tokeny, oba motywy).

     Bez PENSEC_GA_ID: tylko cookie niezbędne, jeden przycisk. Z identyfikatorem:
     wybór "tylko niezbędne" / "akceptuję wszystkie", a Google Analytics ładuje się
     wyłącznie po zgodzie. Zgoda "1" ze starej wersji banera dotyczyła tylko cookie
     niezbędnych, więc przy włączonej analityce pytanie pada ponownie. --}}
@php
    $gaId = config('pensec.analytics.ga_id');
    $gaId = is_string($gaId) && preg_match('/^G-[A-Z0-9]{4,20}$/', $gaId) && ! request()->is('panel*', 'portal*') ? $gaId : null;
@endphp
{{-- Własne style, bo panel stoi zarówno na stronach z site.css, jak i na tych z app.css:
     każdy kolor bierze token z pierwszego arkusza albo, gdy go nie ma, z drugiego. --}}
<style>
    #cookie-consent { position: fixed; inset: auto 0 0; z-index: 50; padding: 0 16px 16px; }
    #cookie-consent.hidden { display: none; }
    #cookie-consent .cookie-box { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px 24px; max-width: 50rem; margin: 0 auto; padding: 16px 20px; border: 1px solid var(--line, var(--color-ink-line)); border-radius: 20px; background: var(--card, var(--color-ink-raised)); color: var(--muted, var(--color-muted)); box-shadow: 0 18px 40px -18px rgba(4, 12, 32, .55); }
    #cookie-consent p { flex: 1 1 18rem; margin: 0; font-size: 14px; line-height: 1.5; }
    #cookie-consent a { color: var(--link, var(--color-brand)); text-decoration: underline; }
    #cookie-consent .cookie-actions { display: flex; flex-wrap: wrap; gap: 10px; }
    #cookie-consent button { min-height: 44px; padding: 8px 18px; border: 1px solid var(--line-2, var(--color-ink-line)); border-radius: 22px; background: transparent; color: var(--text, var(--color-chrome)); font: inherit; font-size: 15px; font-weight: 500; cursor: pointer; }
    #cookie-consent button:hover { border-color: var(--link, var(--color-brand)); }
</style>
<div id="cookie-consent" class="hidden">
    <div class="cookie-box">
        <p>
            @if ($gaId)
                Serwis używa niezbędnych plików cookie, koniecznych do działania strony, oraz, wyłącznie za zgodą,
                plików cookie Google Analytics służących do statystyk odwiedzin.
            @else
                Serwis używa wyłącznie niezbędnych plików cookie, koniecznych do działania strony i utrzymania sesji. Bez śledzenia i profilowania.
            @endif
            <a href="/polityka-prywatnosci">Polityka prywatności</a>.
        </p>
        <div class="cookie-actions">
            @if ($gaId)
                <button data-consent="necessary" type="button">Tylko niezbędne</button>
                <button data-consent="all" type="button">Akceptuję wszystkie</button>
            @else
                <button data-consent="1" type="button">Akceptuję</button>
            @endif
        </div>
    </div>
</div>
<script>
    (function () {
        var KEY = 'pensec.cookie-consent';
        var GA_ID = @json($gaId);
        var box = document.getElementById('cookie-consent');
        if (!box) return;

        function stored() {
            try { return localStorage.getItem(KEY); } catch (e) { return null; }
        }

        function loadAnalytics() {
            if (!GA_ID || window.gtag) return;
            window.dataLayer = window.dataLayer || [];
            window.gtag = function () { window.dataLayer.push(arguments); };
            window.gtag('js', new Date());
            window.gtag('config', GA_ID);
            // A sent contact form is the conversion promotion is measured by.
            if (window.pensecLeadSent) window.gtag('event', 'generate_lead');
            var s = document.createElement('script');
            s.async = true;
            s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(GA_ID);
            document.head.appendChild(s);
        }

        // Withdrawing consent: drop the Google cookies already set and reload
        // so the tag that is running is gone too.
        function dropAnalyticsCookies() {
            document.cookie.split(';').forEach(function (c) {
                var name = c.split('=')[0].trim();
                if (name.indexOf('_ga') !== 0) return;
                var host = location.hostname;
                [host, '.' + host, '.' + host.split('.').slice(-2).join('.')].forEach(function (d) {
                    document.cookie = name + '=; Max-Age=0; path=/; domain=' + d;
                });
                document.cookie = name + '=; Max-Age=0; path=/';
            });
        }

        var answer = stored();
        var decided = GA_ID ? (answer === 'all' || answer === 'necessary') : answer !== null;

        if (GA_ID && answer === 'all') loadAnalytics();
        if (!decided) box.classList.remove('hidden');

        box.querySelectorAll('[data-consent]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var value = btn.getAttribute('data-consent');
                var previous = stored();
                try { localStorage.setItem(KEY, value); } catch (e) {}
                box.classList.add('hidden');
                if (value === 'all') loadAnalytics();
                if (value === 'necessary' && previous === 'all') { dropAnalyticsCookies(); location.reload(); }
            });
        });

        // The cookie-settings button in the footer reopens the choice.
        document.addEventListener('click', function (event) {
            if (event.target instanceof Element && event.target.closest('[data-cookie-settings]')) {
                event.preventDefault();
                box.classList.remove('hidden');
            }
        });
    })();
</script>
