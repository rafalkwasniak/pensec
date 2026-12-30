@php
    $links = [
        ['/tests', 'Zakres', 'tests'],
        ['/jak-przebiega-audyt', 'Przebieg', 'jak-przebiega-audyt'],
        ['/course', 'Kurs', 'course*'],
        ['/wiedza', 'Wiedza', 'wiedza*'],
        ['/portal', 'Panel klienta', 'portal*'],
    ];
@endphp
<div class="nav">
    <div class="nav-inner">
        <nav class="glass" aria-label="Główna">
            <div class="nav-bar">
                <a class="logo" href="/">@include('site.logo')</a>
                @foreach ($links as [$href, $label, $pattern])
                    <a class="nav-link nav-wide" href="{{ $href }}" @if (request()->is($pattern)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                <button class="nav-icon nav-wide" type="button" data-theme-toggle aria-label="Przełącz motyw jasny i ciemny" title="Przełącz motyw jasny i ciemny">@include('site.theme-icon')</button>
                <a class="button nav-cta" href="/contact">Wycena</a>
                <button class="nav-icon nav-open" type="button" data-menu aria-label="Menu" aria-controls="menu" aria-expanded="false">
                    <svg width="22" height="22" viewBox="0 0 22 22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M3 7h16M3 15h16"/></svg>
                </button>
            </div>
            <div class="nav-panel" id="menu" hidden>
                @foreach ($links as [$href, $label, $pattern])
                    <a href="{{ $href }}" @if (request()->is($pattern)) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                <button type="button" data-theme-toggle>
                    @include('site.theme-icon')
                    <span class="theme-when-light">Ciemny motyw</span>
                    <span class="theme-when-dark">Jasny motyw</span>
                </button>
            </div>
        </nav>
    </div>
</div>
