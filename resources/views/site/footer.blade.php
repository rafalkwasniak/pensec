<footer class="footer">
    <div class="wrap">
        <a class="logo" href="/">@include('site.logo')<span>&copy; {{ date('Y') }}</span></a>
        <a href="/tests">Zakres badania</a>
        <a href="/jak-przebiega-audyt">Jak przebiega audyt</a>
        <a href="/wiedza">Baza wiedzy</a>
        <a href="/polityka-prywatnosci">Polityka prywatności</a>
        @if (config('pensec.analytics.ga_id'))
            <button type="button" data-cookie-settings>Ustawienia cookie</button>
        @endif
        <a href="/panel/reports">Panel</a>
    </div>
</footer>
