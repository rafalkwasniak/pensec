{{--
    Certyfikat: jedyny opis wyglądu dla przeglądarki, style w resources/css/certificate.css.
    Używa go strona certyfikatu i przykład na stronie kursu, dlatego nie mogą się rozejść.
    $nameTag: na stronie certyfikatu nagłówek, na stronie kursu zwykły akapit.
--}}
<div class="cert-fit">
    <div class="cert-frame">
        <div class="cert-grid">
            <img class="cert-logo" src="/images/pensec-logo-light.webp" alt="Pensec">

            <div class="cert-body">
                <p class="cert-title">Certyfikat ukończenia kursu</p>
                <div class="cert-rule"></div>
                <{{ $nameTag }} class="cert-name">{{ $certificate->holder_name }}</{{ $nameTag }}>
                <div class="cert-rule"></div>
                <p class="cert-desc">
                    Ukończył z wynikiem pozytywnym szkolenie z oceny ekspozycji infrastruktury
                    wewnętrznej, obejmujące rozpoznanie, enumerację usług oraz analizę baz danych
                    i raportowanie.
                </p>
            </div>

            <div class="cert-foot">
                <span>{{ $certificate->formattedId() }}</span>
                <span class="mid">pensec.top</span>
                <span>{{ $certificate->created_at->format('d.m.Y') }}</span>
            </div>
        </div>
    </div>
</div>
