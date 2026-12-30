## Przeznaczenie

API Pensec przyjmuje raporty z badań bezpieczeństwa wykonywanych przez sondy w sieciach klientów. Sonda prowadzi całe badanie lokalnie, a po jego zakończeniu wysyła jeden kompletny dokument JSON. API rozpoznaje sondę, zapisuje dokument bez zmian i uruchamia jego analizę w tle.

Dokument jest przeznaczony dla osób integrujących sondę z API oraz dla administratorów panelu. Dokładne typy pól zawiera kontrakt OpenAPI, dostępny pod adresem `https://pensec.top/api/openapi.yaml`. W razie rozbieżności rozstrzyga kontrakt.

| Operacja | Adres | Zastosowanie |
|---|---|---|
| Wysłanie raportu | `POST /api/v1/reports` | Raz po zakończeniu badania |
| Odczyt stanu raportu | `GET /api/v1/reports/{report_id}` | Opcjonalnie, po wysłaniu |

Adres bazowy to `https://pensec.top`. Komunikacja odbywa się wyłącznie z inicjatywy sondy: API nigdy samo nie nawiązuje z nią połączenia.

## Szybki start

1. W panelu, w zakładce **Sondy**, należy dodać sondę i skopiować jej poświadczenie. Jest ono wyświetlane tylko raz.
2. Poświadczenie należy zapisać na urządzeniu, w pliku dostępnym wyłącznie dla programu sondy.
3. Przed rozpoczęciem badania sonda generuje identyfikator UUID, czyli `report_id`.
4. Po zakończeniu badania sonda zapisuje cały dokument do pliku i wysyła go metodą `POST`.
5. Odpowiedź `201` albo `200` oznacza, że raport jest dostarczony. Suma `payload_sha256` z odpowiedzi powinna być zgodna z sumą pliku na sondzie.

```bash
gzip -c submission.json | curl -X POST https://pensec.top/api/v1/reports \
  -H "Authorization: Bearer $PENSEC_TOKEN" \
  -H "Content-Type: application/json" \
  -H "Content-Encoding: gzip" \
  --data-binary @-
```

Przełącznik `--data-binary` jest konieczny. Zwykłe `-d` usuwa z pliku znaki końca linii, przez co suma kontrolna przestaje się zgadzać.

## Uwierzytelnianie

Każda sonda ma własne poświadczenie: ciąg 64 znaków przesyłany w nagłówku każdego żądania.

```text
Authorization: Bearer <poświadczenie sondy>
```

- W systemie zapisany jest wyłącznie skrót poświadczenia, dlatego nie można go później odczytać.
- Zgubione poświadczenie zastępuje się nowym w panelu. Poprzednie przestaje działać natychmiast.
- Sondę można w panelu wyłączyć. Jej żądania są wtedy odrzucane z kodem `device_disabled`, a poświadczenie pozostaje ważne do ponownego włączenia.
- Połączenia należy nawiązywać wyłącznie przez `https`. Poświadczenie wysłane przez `http` podróżuje siecią otwartym tekstem.

## Wysłanie raportu

### Żądanie

| Nagłówek | Wartość | Wymagany |
|---|---|---|
| `Authorization` | `Bearer <poświadczenie>` | tak |
| `Content-Type` | `application/json` | tak |
| `Content-Encoding` | `gzip` albo `identity` | przy kompresji |

Treścią żądania jest obiekt JSON z dwoma polami:

| Pole | Typ | Znaczenie |
|---|---|---|
| `report_id` | UUID | Identyfikator badania, nowy dla każdego przebiegu i niepowtarzalny wśród wszystkich sond |
| `report` | obiekt | Kompletny raport z badania. Lista zamiast obiektu jest odrzucana |

```json
{
  "report_id": "0f1d4e9c-6a2b-4f7e-9d31-5c8ba0f2e7a4",
  "report": {
    "schema_version": "3.0",
    "scan_time": "2026-08-16 13:38:12",
    "discovered_hosts_count": 1,
    "hosts": ["192.168.0.1"]
  }
}
```

API nie sprawdza zawartości pola `report` i nie wymaga w nim żadnego klucza. Przy przyjęciu odczytuje tylko `scan_time`, aby zapisać czas badania. Obsługiwane zapisy to `2026-08-16 13:38:12`, `2026-08-16 13:38`, `2026-08-16T13:38:12` oraz ten ostatni z przesunięciem strefy, na przykład `+02:00`. Czas bez strefy jest traktowany jako czas polski. Brak daty lub data nieczytelna nie blokuje przyjęcia raportu.

### Kompresja i rozmiar

Zalecana jest kompresja gzip, ponieważ wyniki skanerów zmniejszają się zwykle około ośmiokrotnie. Kompresja dotyczy tylko przesyłania. Rozmiar i suma kontrolna zawsze opisują dokument po rozpakowaniu.

Największy przyjmowany dokument ma 256 MB po rozpakowaniu. Dokument większy niż 20 MB jest zapisywany, ale nie jest analizowany i nie powstają z niego raporty PDF.

### Odpowiedź

Pierwsze zapisanie raportu zwraca `201`:

```json
{
  "success": true,
  "message": "Report stored.",
  "data": {
    "report_id": "0f1d4e9c-6a2b-4f7e-9d31-5c8ba0f2e7a4",
    "status": "received",
    "received_at": "2026-08-16T13:41:02Z",
    "payload_bytes": 21936,
    "payload_sha256": "9f2c4b7e1a05d38c6e4f0b9a7d2c5e8f1b3a6c9d0e2f4a7b8c1d3e5f7a9b0c2d"
  }
}
```

| Pole | Znaczenie |
|---|---|
| `status` | Stan przetwarzania: `received`, `parsing`, `parsed` albo `failed` |
| `received_at` | Czas przyjęcia raportu, zawsze w UTC |
| `payload_bytes` | Rozmiar zapisanego dokumentu w bajtach, po rozpakowaniu |
| `payload_sha256` | Suma SHA-256 zapisanego dokumentu, taka sama jak wynik `sha256sum` dla pliku na sondzie |

Stan `failed` dotyczy wyłącznie analizy. Raport jest wtedy zapisany i nie należy wysyłać go ponownie.

### Ponawianie wysyłki

Gdy połączenie zostanie przerwane i nie wiadomo, czy raport dotarł, należy wysłać ten sam plik jeszcze raz. API rozpoznaje raport po `report_id`:

| Sytuacja | Odpowiedź | Skutek |
|---|---|---|
| Raport jeszcze nie był zapisany | `201` | Zapisany teraz |
| Ten sam dokument był już zapisany | `200` | Nic się nie zmienia, raport jest dostarczony |
| Inna treść pod tym samym `report_id` | `409`, `report_content_conflict` | Zostaje pierwszy dokument, nowy nie jest zapisany |
| `report_id` użyty przez inną sondę | `409`, `report_id_conflict` | Nic nie jest zapisane |

Porównywana jest suma SHA-256 całej treści po rozpakowaniu, dlatego dokument musi być identyczny co do bajta. Najprościej zapisać go raz do pliku i przy każdej próbie wysyłać ten plik.

## Odczyt stanu raportu

Sonda może sprawdzić, na jakim etapie jest jej własny raport. Odczyt niczego nie uruchamia.

```bash
curl https://pensec.top/api/v1/reports/0f1d4e9c-6a2b-4f7e-9d31-5c8ba0f2e7a4 \
  -H "Authorization: Bearer $PENSEC_TOKEN"
```

```json
{
  "report_id": "0f1d4e9c-6a2b-4f7e-9d31-5c8ba0f2e7a4",
  "payload_sha256": "9f2c4b7e1a05d38c6e4f0b9a7d2c5e8f1b3a6c9d0e2f4a7b8c1d3e5f7a9b0c2d",
  "schema_version": "3.0",
  "report_partial": false,
  "delivery": {
    "state": "received", "changed_at": "2026-12-22T11:00:00Z", "reason": null
  },
  "processing": {
    "state": "parsed", "changed_at": "2026-12-22T11:00:05Z", "reason": null
  },
  "analysis": {
    "state": "pending", "changed_at": "2026-12-22T11:00:00Z",
    "reason": "not_requested", "chunks_done": 0, "chunks_total": null
  },
  "documents": {
    "state": "pending", "changed_at": "2026-12-22T11:00:00Z",
    "reason": "not_requested", "document_ids": []
  }
}
```

Ta odpowiedź nie ma pól `success` i `message`. Błędy mają zwykłą postać, opisaną w rozdziale o błędach.

| Pole | Znaczenie |
|---|---|
| `schema_version` | Wersja formatu podana w raporcie albo `null`, gdy nie jest znana |
| `report_partial` | Czy raport sam określa badanie jako niepełne. `null`, gdy nie wiadomo |
| `delivery` | Przyjęcie raportu, zawsze `received` |
| `processing` | Odczyt dokumentu: `parsing`, `parsed`, `failed`. `null`, dopóki się nie zacznie |
| `analysis` | Teksty tworzone przez AI: `pending`, `running`, `done`, `partial`, `failed` |
| `documents` | Dokumenty PDF: `pending`, `generated`, `failed` |

Cztery stany są od siebie niezależne. Pole `reason` wyjaśnia stan stałym kodem albo ma wartość `null`:

| Kod | Znaczenie |
|---|---|
| `parse_failed` | Nie udało się odczytać dokumentu |
| `parse_interrupted` | Odczyt został przerwany i nie zakończył się w przewidzianym czasie |
| `report_too_large` | Dokument przekracza 20 MB i nie jest analizowany |
| `not_started` | Dalszych etapów nie będzie, ponieważ odczyt się nie udał |
| `not_requested` | Nikt nie zamówił jeszcze dokumentów w panelu albo zamówiono tylko część |
| `analysis_failed` | AI nie zwróciła żadnego tekstu |
| `analysis_incomplete` | Brakuje części tekstów |
| `document_failed` | Nie udało się przygotować dokumentu |

Dokumenty zamawia człowiek w panelu, więc stan `not_requested` może trwać bezterminowo. Sonda nie powinna czekać na jego zmianę w pętli.

## Błędy

Każdy błąd opisany w tabeli ma tę samą postać. Program powinien opierać decyzje na polu `code`. Treść `message` może się zmienić w dowolnym momencie.

```json
{
  "success": false,
  "code": "validation_failed",
  "message": "The submitted data is invalid.",
  "errors": {
    "report_id": ["The report id must be a valid UUID."]
  }
}
```

Pole `errors` występuje tylko przy `validation_failed`. Błąd całej treści, na przykład niepoprawny JSON lub uszkodzony gzip, jest podany pod kluczem `body`.

| HTTP | Kod | Przyczyna | Co powinna zrobić sonda |
|---|---|---|---|
| 401 | `device_token_missing` | Brak nagłówka z poświadczeniem | Nie ponawiać, poprawić konfigurację |
| 401 | `device_token_invalid` | Nieznane poświadczenie | Nie ponawiać, wgrać nowe poświadczenie |
| 403 | `device_disabled` | Sonda wyłączona w panelu | Nie ponawiać do czasu włączenia |
| 404 | `report_not_found` | Sonda nie ma takiego raportu (tylko odczyt stanu) | Sprawdzić `report_id` |
| 409 | `report_content_conflict` | Inna treść pod użytym `report_id` | Nie ponawiać, zachować plik i zgłosić |
| 409 | `report_id_conflict` | `report_id` należy do innej sondy | Nie ponawiać, zachować plik i zgłosić |
| 413 | `payload_too_large` | Dokument przekracza 256 MB | Nie ponawiać, zmniejszyć dokument |
| 415 | `unsupported_encoding` | Kompresja inna niż gzip | Wysłać z gzip albo bez kompresji |
| 422 | `validation_failed` | Niepoprawna treść żądania | Nie ponawiać bez poprawienia |
| 429 | `rate_limit_exceeded` | Zbyt wiele żądań | Odczekać czas z nagłówka `Retry-After` |
| 500 | `server_error` | Błąd po stronie serwera | Ponowić później, raport nie został zapisany |

Dwie sytuacje nie mają pola `code`: nieistniejący adres (`404`) i niewłaściwa metoda (`405`) zwracają samo pole `message`. Przy pracach serwisowych odpowiedź może w ogóle nie być w formacie JSON. Program powinien wtedy kierować się kodem HTTP: ponawiać po `5xx`, a po pozostałych `4xx` przerwać.

## Limity

| Limit | Wartość |
|---|---|
| Wysyłanie raportów | 30 na minutę dla jednej sondy |
| Odczyt stanu | 30 na minutę dla jednej sondy, liczony osobno |
| Największy przyjmowany dokument | 256 MB po rozpakowaniu |
| Największy analizowany dokument | 20 MB po rozpakowaniu |

## Co dzieje się z raportem

1. **Przyjęcie.** Dokument jest zapisywany dokładnie w takiej postaci, w jakiej przyszedł, po usunięciu samej kompresji. Nigdy nie jest później zmieniany.
2. **Odczyt.** W ciągu kilku minut, zwykle szybciej, raport jest odczytywany w tle. Ustalenia pojawiają się w panelu, w zakładce **Badania**.
3. **Dokumenty.** Administrator zamawia w panelu raport ekspercki, raport dla klienta i przewodnik naprawy.
4. **Udostępnienie.** Klient widzi w portalu raporty sond przypisanych do jego konta.

Oryginalny dokument pozostaje źródłem danych. Dzięki temu ulepszenie analizy nie wymaga powtarzania badania.

## Przykład w Pythonie

Program zapisuje dokument do pliku raz, wysyła ten sam plik przy każdej próbie i sprawdza sumę kontrolną.

```python
import gzip, hashlib, json, time
from pathlib import Path

import requests

URL = "https://pensec.top/api/v1/reports"


def save(report_id: str, report: dict, path: Path) -> None:
    document = {"report_id": report_id, "report": report}
    path.write_text(json.dumps(document, ensure_ascii=False), encoding="utf-8")


def submit(path: Path, token: str) -> None:
    document = path.read_bytes()
    headers = {
        "Authorization": f"Bearer {token}",
        "Content-Type": "application/json",
        "Content-Encoding": "gzip",
    }

    for attempt in range(5):
        try:
            response = requests.post(
                URL, data=gzip.compress(document), headers=headers, timeout=600
            )
        except requests.RequestException:
            time.sleep(30 * (attempt + 1))
            continue

        if response.status_code in (200, 201):
            stored = response.json()["data"]["payload_sha256"]
            if stored != hashlib.sha256(document).hexdigest():
                raise RuntimeError("stored document differs from the file")
            return

        if response.status_code == 429:
            time.sleep(int(response.headers.get("Retry-After", 60)))
        elif response.status_code >= 500:
            time.sleep(30 * (attempt + 1))
        else:
            raise RuntimeError(f"refused: {response.status_code} {response.text}")

    raise RuntimeError("not delivered, keep the file and try later")
```

## Rozwiązywanie problemów

| Objaw | Sprawdzenie |
|---|---|
| Sonda dostaje `401` | Porównać początek poświadczenia na sondzie z kolumną **Poświadczenie** w zakładce **Sondy**. Gdy się różnią, wystawić nowe |
| Sonda dostaje `403` | W ustawieniach sondy sprawdzić pole **Stan** |
| W panelu brak raportu | Kolumna **Ostatni kontakt** pokazuje, czy sonda w ogóle łączy się z API. Raport może czekać na urządzeniu |
| Ostrzeżenie o innej treści pod tym samym numerem | Sonda wysłała zmieniony dokument z użytym `report_id`. Zachowany jest pierwszy |
| Raport jest zapisany, ale nieprzeanalizowany | Sprawdzić rozmiar: powyżej 20 MB analiza nie jest wykonywana. W innym przypadku odczyt można uruchomić ponownie w widoku badania |
| Suma kontrolna się nie zgadza | Sprawdzić, czy plik jest wysyłany bez zmian, z `--data-binary` zamiast `-d` |

## Zgodność w przyszłości

- Raz opublikowany kod błędu nie zmienia znaczenia.
- W wersji `v1` mogą pojawiać się nowe pola, kody `code` i `reason`. Program powinien pomijać pola, których nie zna, a nieznany kod traktować zgodnie z kodem HTTP.
- Wszystkie czasy są podawane w UTC, w formacie RFC 3339. Brak wartości to zawsze `null`, nigdy pusty tekst.

## Lista kontrolna integracji

- Poświadczenie jest zapisane poza kodem programu i poza kopiami przekazywanymi innym osobom.
- Każde badanie dostaje nowy `report_id`, utworzony przed rozpoczęciem.
- Dokument jest zapisywany do pliku raz i wysyłany bez zmian przy każdej próbie.
- Odpowiedzi `200` i `201` są traktowane tak samo, jako dostarczenie.
- Suma `payload_sha256` jest porównywana z sumą pliku.
- Po `429` i `5xx` wysyłka jest ponawiana z przerwą. Po pozostałych błędach jest przerywana.
- Plik niedostarczonego raportu pozostaje na sondzie.
