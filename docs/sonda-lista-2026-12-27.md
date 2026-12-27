# Sonda: lista spraw po wdrożeniu nowego API (2026-12-27)

Dokument dla autora oprogramowania sondy. Opisuje zmiany po stronie serwera, błędy widoczne
w odebranych raportach i pytania do rozstrzygnięcia. Kontrakt obowiązujący: `docs/OpenAPI/openapi.yaml`,
opis słowny: `docs/api-guide.html`.

## 1. Co zmieniło się w API

| Zmiana | Skutek dla sondy |
|---|---|
| Inna treść pod użytym już `report_id` dostaje `409` z kodem `report_content_conflict` (wcześniej `200`) | Ponowienie musi wysłać ten sam plik, bajt w bajt. Nowa treść wymaga nowego `report_id`. |
| `report_id` użyty przez inną sondę dostaje `409` z kodem `report_id_conflict` | Bez zmian. |
| `GET /api/v1/reports/{report_id}` jest włączony i należy do `openapi.yaml` | Sonda może sprawdzić odbiór, analizę i dokumenty własnego raportu. Limit: 30 odczytów na minutę. |
| Raport powyżej 20 MB (po rozpakowaniu) jest zapisywany, ale nie jest analizowany | Odczyt stanu zwraca `processing.state = failed` i `reason = report_too_large`. |

`sender.sh` w aktualnym firmware traktuje każde `409` jako `idempotency_conflict`, zostawia raport w
outbox bez ponawiania i wysyła dalej pozostałe. To działa poprawnie z nowym zachowaniem API. Pole
`code` pozwala dodatkowo odróżnić oba przypadki w komunikacie. Sprawdzone w realnym kodzie sondy, nie
tylko w kopii październikowej: stara usterka z nieskończonym ponawianiem po `4xx` jest naprawiona
(400/415/422 dają lokalny blocker `backend_contract_rejected` i przerwanie, bez pętli), a dowody NSE
mają teraz poprawne polskie znaki (UTF-8).

## 2. Zmiany do przeniesienia do gałęzi autora

Po wgraniu paczki na serwerze powstały dwa commity. Bez ich przeniesienia następna paczka je cofnie:

- `7f92ae7`: ustalenia niepotwierdzone są oznaczane w materiale dla AI i w tabeli PDF,
- `e63d458`: `409` dla innej treści, odczyt stanu, limit 20 MB, niezależność testów od `.env`.

Paczka nie zawierała testów budżetu AI, przewodnika naprawy i odczytu stanu. Zostały dopisane
po stronie serwera (`tests/Feature`) i warto dołączać je do kolejnych paczek.

## 3. Błędy widoczne w raportach

### 3.1 Nadmiar danych w `nuclei_results` (ważne)

Siedem raportów z okresu od 4 października do 16 grudnia ma od 28 do 217 MB. Niemal całość to `nuclei_results`:

| Raport | Rozmiar | `scans` | `findings` |
|---|---|---|---|
| `6d89a966` | 217,0 MB | starszy układ, całość 216,3 MB | |
| `06a9a520` | 112,2 MB | 110,3 MB | poniżej 0,1 MB |
| `8a222127` | 79,6 MB | 29,6 MB | 42,4 MB (177 902 wpisy) |
| `74673a42` | 73,0 MB | 54,6 MB | 15,8 MB |
| `4f0449d3` | 53,3 MB | 39,0 MB | 11,4 MB |
| `7f189ca5` | 41,3 MB | 39,8 MB | 0 |
| `322c90d4` | 28,3 MB | 9,1 MB | 11,9 MB |

`scans` to księgowanie partii skanera (`template_shard_ledger`, listy prób), a nie wyniki.
W sprawdzonych raportach od 23 grudnia `nuclei_results` ma najwyżej 1 MB, więc przyczyna wygląda na
usuniętą. Kod nowego firmware to potwierdza: domyślny format na przewodzie to projekcja AI
(`normalized-ai-semantic-grouped-v2`), a `semantic_nuclei.py` sam opisuje się jako widok, w którym
„raw JSONL artifacts remain lossless" lokalnie, czyli surowe partie skanera zostają na urządzeniu i
nie trafiają już do dokumentu wysyłanego do API. Jedno zastrzeżenie: wszystkie raporty od 23 grudnia
to przebiegi `operator_stop` (patrz 3.2), więc pełnego, ukończonego badania w tym małym rozmiarze
jeszcze nie widzieliśmy. Do zrobienia: potwierdzić na jednym pełnym przebiegu, że rozmiar zostaje
mały. Uwaga na przyszłość: format `lossless-v1` (v4, dziś bramkowany i niewysyłany) **niesie** surowe
artefakty nuclei (`lossless_source_evidence.nuclei_artifacts[].records[].raw_json`), więc gdyby go
kiedyś włączyć, bloat wróciłby tą drogą. Po stronie API chroni przed tym próg 20 MB analizy i zapis
dosłowny bez dekodowania dużych dokumentów.

### 3.2 Żaden przebieg od 23 grudnia nie dobiegł końca (ważne)

Wszystkie 14 raportów odebranych od 23 grudnia, z obu sond, ma wynik `operator_stop`. W ostatnim
z nich po 9,4 godziny ukończone były 4 z 39 adresów. Do ustalenia: czy przebiegi były przerywane
celowo, czy pełne badanie trwa zbyt długo. Pięć dłuższych przebiegów sprzed tej daty trwało od 7 do 78 godzin.

### 3.3 Nieaktualna baza szablonów (średnie)

Ostatni raport zgłasza katalog szablonów Nuclei sprzed 22 dni (próg ostrzeżenia: 21 dni).
Do sprawdzenia: czy sonda aktualizuje katalog przed badaniem.

## 4. Pytania do autora sondy

1. Czy treść raportu może się zmienić między próbami wysłania tego samego `report_id`
   (na przykład przez dopisanie czasu wysyłki)? Jeśli tak, druga próba dostanie teraz `409`.
2. Odczyt stanu (`GET /api/v1/reports/{report_id}`): aktualny `sender.sh` **nie korzysta** z tego
   endpointu (w senderze nie ma żadnego `GET`, potwierdzenie bierze z ciała odpowiedzi `POST`).
   Endpoint jest po naszej stronie gotowy i opisany w kontrakcie, więc pytanie brzmi: czy autor chce
   go używać (np. do sprawdzania analizy i dokumentów), czy zostaje nieużywany.
3. Czy `operator_stop` w ostatnich raportach to testy?
4. Czy klucz API sondy trafia do kopii i archiwów? W przekazanej kopii był plik `api_key.txt`.
   Po wymianie klucza w panelu plik należy wykluczyć z pakowania.
