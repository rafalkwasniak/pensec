# Analiza nowego firmware sondy (2026-12-27)

Dokument dla Rafała i autora sondy. Opisuje, co zmienił nowy firmware względem
formatu raportu i wysyłki, czy obecne API i parser to przyjmą, oraz co trzeba
by zrobić, gdyby włączyć nowy format v4. Zakres pracy: tylko analiza, bez zmian
w kodzie API, parserze, kontrakcie, kursie i widokach.

**Materiał:** źródło firmware z `docs/rpi-pentest.zip` (rozpakowane na czas
analizy poza repozytorium; historia gita i binaria nuclei pominięte). Punkt
odniesienia: kopia październikowa w `resources/course/rpi-pentest/` oraz obecne
raporty produkcyjne (stara sonda).

---

## 1. Wnioski w skrócie

- **Domyślny format na przewodzie się nie zmienił.** Nowy firmware w trybie
  domyślnym nadal wysyła projekcję v3 (`report_contract.nuclei_representation
  = normalized-ai-semantic-grouped-v2`), czyli ten sam kształt, który czyta
  obecny parser. Nic nie jest po cichu zepsute i nic nie trzeba pilnie zmieniać.
- **Nowy format v4 „lossless" istnieje, ale jest opcjonalny i bramkowany.**
  Sonda wyśle v4 dopiero, gdy operator ustawi na urządzeniu dwie zmienne
  (`PENSEC_API_SUPPORTED_REPORT_SCHEMAS` z `4.0` oraz
  `PENSEC_ACCEPTED_LOSSLESS_REPORT_FORMAT=lossless-json-v1`). To konfiguracja
  urządzenia, nie coś, co API ogłasza, więc v4 nie pojawi się przypadkiem.
- **Parser nie przeczyta v4 bez dekodera.** v4 koduje raport słownikiem i
  referencjami; bez rozwinięcia API zobaczyłoby placeholdery zamiast danych.
  Przyjęcie v4 to osobne zadanie po stronie API (projekt w sekcji 5).
- Są jeszcze dwie osobne, niewysyłane propozycje transportu (podział na części
  `report-parts-v1`, zwarty zapis `report-pack-v1/v2`), opisane w sekcji 5.5.
- Stara usterka z brakiem polskich znaków w dowodach jest naprawiona: dowody są
  teraz poprawnym UTF-8 (w przykładach widać `Żółć 😀`).

---

## 2. Architektura formatu raportu w nowym firmware

Raport powstaje w dwóch warstwach:

1. **Model kanoniczny v3** (pełny, forensyczny) jest źródłem prawdy na
   urządzeniu (checkpoint `final_report_source`).
2. Z niego powstaje **dokument na przewodzie**, w jednym z trybów:
   - **Domyślny: projekcja AI v3.** `src/pensec/reporting/ai_transport.py`
     buduje widok kanonicznego raportu, w którym transkrypty procesów i uchwyty
     do lokalnych artefaktów zastępuje ograniczoną diagnostyką, a fakty audytu
     zostawia. Stampuje `nuclei_representation = normalized-ai-semantic-grouped-v2`
     i rzutuje findingi nuclei do `normalized-ai-semantic-v1`. To jest format,
     który API dostaje dziś i który parser rozumie.
   - **Opcjonalny: lossless v4.** `PENSEC_REPORT_FORMAT=lossless-v1` zapisuje
     kopertę `schema_version="4.0"` z bezstratnym, kodowanym słownikiem modelem
     kanonicznym. Moduły: `reporting/lossless_dictionary.py`,
     `reporting/lossless_evidence.py`, samodzielny adapter
     `src/pensec_lossless_adapter.py`.

Reprezentacja `normalized-lossless-v1` (kolumnowa: `finding_columns`, findingi
jako `[indeks_szablonu, indeks_celu, {dane}]`) to postać **wewnętrzna** modelu
kanonicznego. Na przewód w trybie domyślnym nie trafia; pojawia się dopiero w
v4. To ważne: gdyby kiedyś włączyć v4, parser musiałby umieć czytać także ten
kolumnowy kształt nuclei (patrz sekcja 4 i 5).

---

## 3. Format v4 „lossless" w szczegółach

Koperta (schemat: `integrations/lossless-v1.schema.json`):

```
{ "report_id": "<uuid>",
  "report": {
    "schema_version": "4.0",
    "report_contract": {
      "ai_transport_projection": "lossless-json-v1",
      "codec_version": "pensec-lossless-v1",
      "source_schema_version": "3.0" },
    "lossless": {
      "version": "pensec-lossless-v1",
      "dictionary": [ ... wartości tekstowe / płytkie struktury ... ],
      "data": { ...model kanoniczny z placeholderami... },
      "source_sha256": "<64 hex>",
      "source_utf8_bytes": <int> },
    "scan_time": "..." } }
```

Kodowanie: w `data` jednokluczowy obiekt `{"\u0000pensec_ref": N}` wskazuje
`dictionary[N]`. Dane źródłowe, które naprawdę mają taki klucz, są escapowane
przez `\u0000pensec_literal`. Encoder trzyma w słowniku tylko to, co się
opłaca; reszta zostaje inline. Dekoder rozwija referencje i **weryfikuje
SHA-256 oraz liczbę bajtów** odtworzonego modelu. Odrzuca duplikaty kluczy,
obce wersje, błędne lub cykliczne referencje, złe typy i przekroczenie
głębokości, liczby węzłów lub rozmiaru.

Limity sendera: do 268435456 B modelu po rozwinięciu i do 30000000 B gzip.
`source_complete`/`completeness_gaps` opisują luki w zebranych dowodach;
bezstratność dotyczy modelu przekazanego encoderowi, nie dowodzi kompletności
badania.

Przykładowe pliki w `integrations/`: pary `*-source.json` (model kanoniczny)
i `*-wire.json` (koperta v4). `handoff-rich` ma dwie kadencje urządzeń pod tym
samym IP, `repeated` 1024 wystąpienia, `partial` lukę `evidence_budget_exceeded`,
`invalid-wire` celowo zły SHA-256 (musi zostać odrzucony).

---

## 4. Parser wobec nowego formatu

Przepuściłem przez `ReportSections::fromJson` + `ReportFacts::from` (ścieżka
ograniczonego odczytu, ta sama co w produkcji) dwa dokumenty:

- **A — nasz fixture v3 na przewodzie** (`tests/fixtures/schema-v3-backend-request.json`,
  z kopertą). Czytane obecne sekcje: `nuclei_results`, `schema_version`,
  `report_contract`. Wynik: 1 ustalenie, 5 luk, plan `repair`, severity medium=1.
  Czyli dzisiejszy format przechodzi bez zarzutu (to mały fixture, liczby są
  poglądowe).
- **B — nowy model kanoniczny = v4 po zdekodowaniu** (`integrations/lossless-v1.handoff-rich-source.json`,
  bez koperty, bo to już rozwinięty model). Czytane obecne sekcje: `scan_time`,
  `nuclei_results`, `schema_version`, `run_id`, `report_contract`. Wynik:
  **0 ustaleń**, 5 luk, plan `repair`.

**Wnioski (to jest sedno przyjęcia v4):**

1. **Parser nie wywraca się na nowym modelu** — nie ma wyjątku. Czyta to, co zna,
   a resztę po cichu pomija. To dobrze (odporność), ale i źle (cisza zamiast błędu).
2. **Cztery nowe sekcje są ignorowane** (są w dokumencie, ale spoza
   `ReportFacts::SECTIONS`): `dynamic_inventory`, `device_observations`,
   `address_owners`, `lossless_source_evidence`. Nie trafiają więc do faktów ani
   do PDF.
3. **Kolumnowy nuclei gubi findingi po cichu.** Model B ma wypełnione
   `nuclei_results`, ale parser wyciągnął **0 ustaleń**: obecny `ReportFacts`
   rozumie nuclei w postaci `normalized-ai-semantic-*` (obiekty), a nie kolumnowej
   `normalized-lossless-v1` (`finding_columns`, findingi jako
   `[indeks_szablonu, indeks_celu, {dane}]`). To nie jest hipotetyczne: to realny,
   cichy ubytek danych, gdyby v4 kiedyś włączyć bez rozszerzenia parsera.

To domyka sekcję 5.3: samo zdekodowanie v4 nie wystarczy — parser musi nauczyć
się kolumnowego nuclei i czterech nowych sekcji, inaczej dokument przejdzie
„czysto", a połowa treści zniknie bez śladu.

Dowód (reprezentatywny model + wynik odczytu) zapisany poza repozytorium w
katalogu przeglądowym (`/home/host473413/pensec-v4-review/`), bez wpinania do
pakietu testów — do wykorzystania przy właściwej budowie obsługi v4.

---

## 5. Co trzeba by zrobić, żeby API przyjęło v4 (projekt, nie wdrożenie)

To osobne, większe zadanie, nie część tej analizy. Poniżej sam szkic, żeby było
wiadomo, z czym się wiąże.

### 5.1 Dekoder w PHP

Adapter producenta jest w Pythonie (`src/pensec_lossless_adapter.py`); nasz
backend to PHP, więc trzeba napisać własny mały dekoder. Logika jest prosta:

1. Sprawdź kopertę wobec schematu (`schema_version="4.0"`,
   `report_contract.ai_transport_projection="lossless-json-v1"`,
   `codec_version="pensec-lossless-v1"`, obecność `lossless.dictionary`,
   `lossless.data`, `lossless.source_sha256`, `lossless.source_utf8_bytes`).
2. Rozwiń `data`: przejdź rekurencyjnie, a każdy jednokluczowy obiekt
   `{"\u0000pensec_ref": N}` zamień na `dictionary[N]`; klucz `\u0000pensec_literal`
   odkoduj jako dane dosłowne.
3. Odrzuć: duplikaty kluczy, obcą wersję, złą lub cykliczną referencję, zły typ,
   przekroczenie głębokości, liczby węzłów lub rozmiaru po rozwinięciu
   (`dictionary` maks. 16384 pozycji, `source_utf8_bytes` maks. 268435456).
4. Zserializuj odtworzony model kanonicznie (stabilne sortowanie kluczy), policz
   SHA-256 i liczbę bajtów UTF-8, porównaj z `source_sha256` i `source_utf8_bytes`.
   Niezgodność = odrzucenie (plik `handoff-invalid-wire.json` celowo to wywołuje).

### 5.2 Gdzie to wpiąć

Kontrakt „dokument zapisujemy dosłownie i nigdy nie przepisujemy" trzyma dziś
cały projekt. Dla v4 są dwie drogi:

- **A. Zapis dosłowny v4, dekodowanie przy odczycie.** `ReportIntake` zapisuje
  kopertę v4 tak jak teraz (bez zmian). `ReportSections`/`ReportFacts` przy
  odczycie najpierw rozpoznają v4 (po `report_contract`) i dekodują do modelu
  kanonicznego, dopiero potem czytają sekcje. Zaleta: zero przepisywania
  dokumentu, spójne z obecnym kontraktem. Wada: dekoder musi rozwinąć **cały**
  model w pamięci, co zabija obecny strumieniowy, ograniczony odczyt (JsonOutline
  czyta po offsetach bajtowych bez budowania wartości) i uderza w ten sam sufit
  pamięci co limit 20 MB analizy oraz 512 MB workera.
- **B. Dekodowanie przy przyjęciu, zapis modelu.** `ReportIntake` dekoduje v4 i
  zapisuje odtworzony model kanoniczny. Wada: to już przepisanie dokumentu, więc
  `payload_sha256` przestałby odpowiadać bajtom sondy, a sonda **weryfikuje**
  `payload_sha256` (sekcja 6), więc zerwałoby to potwierdzenia. Odpada bez zmiany
  kontraktu sumy kontrolnej.

Rekomendacja do decyzji: droga A z twardym limitem rozmiaru modelu po rozwinięciu
(np. ten sam próg co analiza), a dokumenty powyżej progu zostają przyjęte i
zapisane, ale nieanalizowane, tak jak dziś duże raporty.

### 5.3 Parser i tak wymaga rozszerzenia

Dekodowanie to nie wszystko. Model kanoniczny trzyma nuclei w postaci
**kolumnowej** `normalized-lossless-v1` (`finding_columns`, findingi jako
`[indeks_szablonu, indeks_celu, {dane}]`) oraz nowe sekcje `dynamic_inventory`,
`device_observations`, `address_owners`. Obecny `ReportFacts` czyta nuclei w
postaci `normalized-ai-semantic-*` (obiekty), a tamtych sekcji nie zna. Czyli
przyjęcie v4 to nie tylko dekoder, ale też nauczenie parsera kolumnowego kształtu
nuclei i nowych sekcji. (Weryfikacja w sekcji 4.)

### 5.4 Bramka obsługi

Sonda nie wyśle v4, dopóki operator nie ustawi na urządzeniu
`PENSEC_API_SUPPORTED_REPORT_SCHEMAS=2.0,3.0,4.0` oraz
`PENSEC_ACCEPTED_LOSSLESS_REPORT_FORMAT=lossless-json-v1`. API tego nie ogłasza,
więc to działanie po stronie kolegi, wykonywane dopiero po realnym teście
zgodności wdrożonego API (producent ma na to szablon
`acceptance/AKCEPTACJA_API.template.json`). Kolejność jest więc jednoznaczna:
najpierw budujemy i testujemy obsługę v4 u nas, dopiero potem kolega włącza flagi.
Do tego czasu v4 nie ma prawa się pojawić.

### 5.5 Pokrewne, też niewysyłane

`report-parts-v1` (podział dużego raportu na części składane po stronie API,
`docs/api/report-parts-v1.md`) i `report-pack-v1/v2` (zwarty zapis z tabelą
wartości) to osobne propozycje producenta. Żadna nie jest wysyłana i każda
wymagałaby własnej zmiany po stronie API. Poza zakresem tej analizy, odnotowane
dla porządku.

---

## 6. Sender, odczyt stanu, obsługa 409

Sender (`scripts/runtime/sender.sh`) jest teraz dojrzały i spójny z API:

- Wysyła gzip przez `--data-binary @plik`, z `Content-Encoding: gzip` i
  `Content-Type: application/json`. Psującego bajty `curl -d` nie ma.
- **Nie ponawia w nieskończoność na 4xx** (to była stara usterka A1). 400/415/422
  dają lokalny blocker `backend_contract_rejected` i przerwanie batcha; 413 daje
  `backend_size_rejected`; raport zostaje w outbox bez pętli ponawiania. 401/403
  rozgałęzia się po polu `code`, nie po komunikacie: `device_disabled` czeka co
  najmniej godzinę, brak/zły token czeka na naprawę. 408, 429, 503 i 5xx mają
  właściwe backoffy, Retry-After i wyłącznik obwodu.
- **409 jest obsłużone dokładnie jak nasza grudniowa zmiana:** kod traktuje je
  jako `idempotency_conflict`, zostawia raport w outbox, a kolejne raporty
  wysyła dalej, bez ponawiania tego. Nasza odmowa 409 dla innej treści trafia
  więc w zachowanie, które sonda już ma.
- **Sonda nie używa odczytu stanu (GET /reports/{id}).** W senderze nie ma
  żadnego GET; potwierdzenie bierze z ciała odpowiedzi POST. Włączony przez nas
  endpoint stanu jest na razie nieużywany przez to oprogramowanie, ale gotowy,
  gdyby autor chciał z niego skorzystać.
- **Nowość: nagłówek `Idempotency-Key: <report_id>`** przy każdym POST. Nasze
  API go ignoruje (idempotencja idzie po `report_id` z ciała), więc nic nie
  trzeba zmieniać; można go ewentualnie w przyszłości honorować.

Zależność warta odnotowania: sonda **weryfikuje naszą odpowiedź**. Przy 200/201
porównuje zwrócone `payload_sha256` i `payload_bytes` z sumą SHA-256 i rozmiarem
nieskompresowanego pliku, który wysłała. Gdy się nie zgodzą, zapisuje lokalny
blocker (`ack_payload_sha256_mismatch` lub `ack_payload_bytes_mismatch`), **nie
usuwa raportu** i próbuje dalej. To znaczy, że nasz kontrakt sumy kontrolnej
(`payload_sha256` = SHA-256 dokładnych nieskompresowanych bajtów żądania,
`payload_bytes` = ich liczba) jest teraz **nośny dla sondy**, nie tylko
informacyjny. Dziś się zgadza (`StreamReportUpload` liczy SHA-256 po rozpakowaniu),
ale każda zmiana tego pola zerwałaby potwierdzenia i sonda słałaby raport w kółko.
Sonda oczekuje też ciała odpowiedzi do 8192 B i nagłówków do 16384 B; nasza
odpowiedź to około 200 B, więc jest z zapasem, ale nie należy rozdymać odpowiedzi
na POST.

Rozmiary po stronie sondy: decoded do 256 MB, gzip do 30 MB, zgodnie z naszym
limitem 256 MB. Nasz nowy próg 20 MB dotyczy tylko analizy, nie przyjęcia, więc
raport od 20 do 256 MB nadal dostaje 201 i jest zapisywany, tylko bez analizy i
dokumentów. Helper `sender_payload.py` wymaga od raportu v3 metadanych `run_id`,
`scan_started_at`, `scan_finished_at` i `report_summary` (inaczej lokalny blocker
`incomplete_report_metadata`), więc do API docierają już kompletne raporty.

---

## 7. Lista spraw dla autora sondy, zweryfikowana przy kodzie

Osobny dokument `docs/sonda-lista-2026-12-27.md` został zaktualizowany wobec
realnego kodu nowego firmware. Najważniejsze ustalenia:

- **Nadmiar `nuclei_results.scans` (bloat 28–217 MB) wygląda na usunięty w
  domyślnym formacie.** `semantic_nuclei.py` opisuje się jako widok, w którym
  surowe artefakty JSONL „remain lossless" lokalnie, czyli księgowanie partii
  skanera (`template_shard_ledger`, listy prób) zostaje na urządzeniu i nie
  trafia do dokumentu wysyłanego do API. Zgadza się to z raportami od 23 grudnia
  (`nuclei_results` ≤ 1 MB). **Zastrzeżenie:** wszystkie te raporty to
  `operator_stop` (przerwane), więc pełnego ukończonego badania w małym rozmiarze
  jeszcze nie widzieliśmy — warto potwierdzić na jednym pełnym przebiegu.
  **Uwaga:** format v4 `lossless-v1` niesie surowe artefakty nuclei
  (`lossless_source_evidence.nuclei_artifacts[].records[].raw_json`), więc bloat
  wróciłby tą drogą, gdyby v4 kiedyś włączyć; chroni przed tym próg 20 MB analizy
  i zapis dosłowny bez dekodowania.
- **Nieskończone ponawianie po `4xx` (stara usterka A1) jest naprawione** w
  realnym kodzie sondy: 400/415/422 dają lokalny blocker
  `backend_contract_rejected` i przerwanie batcha, bez pętli; 413 daje
  `backend_size_rejected`.
- **Obsługa `409` zgadza się z naszą grudniową zmianą** (traktowane jako
  `idempotency_conflict`, raport zostaje w outbox, reszta idzie dalej).
- **Diakrytyki w dowodach naprawione** (poprawny UTF-8, w przykładach `Żółć 😀`).
- **Odczyt stanu (`GET /reports/{id}`) jest nieużywany przez sondę** — w senderze
  nie ma żadnego `GET`. Endpoint jest gotowy po naszej stronie; to pytanie do
  autora, czy chce z niego korzystać.
- **Świeżość szablonów nuclei** pozostaje do sprawdzenia po stronie sondy (ostatni
  raport zgłaszał katalog sprzed 22 dni przy progu 21) — bez zmian względem
  pierwotnej listy.

---

## 8. Weryfikacja AI na raporcie w nowym formacie

Żeby sprawdzić, czy cały łańcuch (parser → fakty → opis AI) trzyma się na
dzisiejszym formacie, utworzyłem jeden **syntetyczny raport kontrolny**: urządzenie
„PRZEGLĄD formatu" (bez przypisanego klienta), a dokument to kopia realnego,
reprezentatywnego raportu w obecnym formacie (1,2 MB, rozkład: 1 krytyczne,
6 wysokich, 4 średnie, 110 ustaleń pogłębionych, 31 hostów, przebieg
`operator_stop`). Raport sparsował się poprawnie (`status = parsed`), po czym
wygenerowałem dwa opisy przez DeepSeek (ekspercki + menedżerski; przewodnika
naprawy nie, bo ustaleń nie jest mało). Koszt łączny ~0,025 USD, w limitach
`AiBudget`. Opisy **zostają w panelu** (raport id 108) do wglądu.

Wnioski z treści opisów:

- **Trzymają się faktów i przypisują do konkretnych IP** (192.168.0.5,
  192.168.0.6, 192.168.100.1, 192.168.0.1, 192.168.100.2). Nie pojawił się żaden
  host ani usługa spoza dokumentu.
- **Ostrożne stopniowanie działa end-to-end.** Krytyczne ustalenie (phpMyAdmin
  CVE-2005-3299 na 192.168.0.5:80) oba opisy oznaczają jako **NIEPOTWIERDZONE**,
  mimo że dowód narzędziowy zawiera `VULNERABLE` — dokładnie tak, jak ma działać
  reguła „pewność nmapa wygrywa" i commit oznaczania niepotwierdzonych ustaleń.
- **Niepełne badanie jest jasno zaznaczone.** Oba opisy mówią, że przebieg został
  przerwany (`operator_stop`), obraz jest niepełny i „nie oznacza to, że w
  niezbadanych obszarach jest bezpiecznie".
- **Rejestry się różnią zgodnie z projektem:** ekspercki jest techniczny i
  bezosobowy, menedżerski prostszy, z wyjaśnieniem skutku.

Czyli na obecnym formacie nic nie jest zepsute i jakość opisów jest dobra. To
potwierdza wniosek z sekcji 1: pilnej zmiany po stronie API nie trzeba, a praca
nad v4 to osobne, zaplanowane zadanie.
