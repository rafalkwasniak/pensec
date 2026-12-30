# CLAUDE.md

Project-specific notes for Pensec. Universal collaboration rules live in
[FOUNDATION.md](FOUNDATION.md) and always apply; this file records what is true of
**this** project only. Where the two disagree on a project matter, this file wins.

---

## 1. What Pensec is

Raspberry Pi probes are placed inside a customer network and run a full security
assessment locally. When every test has finished, a probe submits one complete JSON
report to this API. The API authenticates the probe, identifies the run and stores the
raw document without interpreting it. An administration panel manages probes and shows
the runs they produced.

The specification and a real reference report are in [docs/](docs/):
`specyfikacja.md`, `raport.json`.

Analysis of report contents is explicitly **not** part of this system yet. The raw
document is kept as the source of truth so that adding a parser later cannot cost data
already collected.

---

## 2. Environment

| | |
|---|---|
| PHP | **8.5.7** at `/usr/local/bin/php8.5` |
| Database | MariaDB 10.11 (`host473413_pensec`) |
| Framework | Laravel 13 |
| Node | 20.x |
| Web root | `public/`, already configured; the app is live at https://pensec.top |

**`php` on PATH is 8.3, not 8.5.** Always call `/usr/local/bin/php8.5` explicitly.
Composer's platform is pinned to 8.5.7 in `composer.json`, so dependencies resolve for
the version the application actually runs on regardless of which CLI invokes Composer.

`.env` is not in the repository. Production values there: `APP_ENV=production`,
`APP_DEBUG=false`, `LOG_LEVEL=warning`, `LOG_STACK=daily`.

### Building assets

`public/build` is gitignored, so `npm run build` is required after any change to
`resources/css`, `resources/js` or after introducing a Tailwind class that no view used
before. Editing Blade markup alone needs nothing - Blade compiles at runtime.

**Builds are dangerous on this host.** The process limit stops Rolldown from starting its
thread pool; `RAYON_NUM_THREADS=1` is baked into the `build` script, but a runaway build
still stalls the whole server. Run it capped (`timeout 120 npm run build`) and, if it does
not finish, hand the command to Rafał to run in his own terminal.

**The host has a low CloudLinux LVE process cap, and we are its only tenant.** The
OS `ulimit -u` is huge and irrelevant; the binding limit is the per-account LVE
NPROC/EP cap, which `ulimit` does not show. When it is hit every `fork` fails -
`pcntl_fork(): Error 11`, `fork: retry: Resource temporarily unavailable`, Bash
exit 1/254 - so `artisan tinker` and anything that forks (builds, parallel tests)
stalls. Keep the live process count low even when running several agents: prefer
the fork-free file tools over Bash, run PHP and shell one lean command at a time,
and do not fan subagents out wide. A standalone `php script.php` (one process, no
`pcntl_fork`) runs the app where `tinker` cannot. Clean up stale processes now and
then (`ps -u host473413 --sort=-rss`, then `kill` - a shell builtin, so it needs
no fork even while forks are failing); never kill `lsphps` (the live site), the
VS Code server, or the current session's own process tree. The durable fix is
raising the LVE NPROC/EP in WHM, which needs root.

---

## 3. Commands

```bash
/usr/local/bin/php8.5 artisan test              # full suite, ~2 s
/usr/local/bin/php8.5 vendor/bin/pint           # code style
npm run lint:api                                # Spectral over the OpenAPI contract
/usr/local/bin/php8.5 artisan pensec:create-admin   # first panel account, asks for a password
/usr/local/bin/php8.5 artisan queue:work --stop-when-empty   # what the crontab runs each minute
/usr/local/bin/php8.5 artisan pensec:ai           # AI usage and limits; `stop` / `start` is the emergency switch
```

Tests run against in-memory SQLite (see `phpunit.xml`). **Never cache config on this
machine** - a cached config makes `artisan test` ignore the phpunit environment and reach
for the production database.

---

## 4. Decisions that are not obvious from the code

### The contract comes before the code

`docs/OpenAPI/openapi.yaml` is hand-written and is the source of truth for the API. It was
written before the implementation and must be updated **before** an endpoint changes.
Scramble and any other generate-from-code approach was rejected: the standard in
`docs/OpenAPI/KONTRAKT-API-STANDARD.md` demands `oneOf`/`discriminator`, complete error
codes and schema-conformant examples, none of which a generator produces.

Two things keep the contract honest, and both must stay:

- `npm run lint:api` - Spectral, currently clean at `--fail-severity=warn`.
- Spectator in the feature tests. **Every API test asserts `assertValidResponse`.** Lint
  checks that the document is well-formed; only these assertions prove the code matches
  it. A new endpoint without them can drift silently.

### Report storage

- `reports` holds system data; the document is a gzip file on the `local` disk,
  `storage/app/private/reports/{report_uid}.json.gz`, named in `payload_path`. Files, not a
  column, because a row is sent to MariaDB whole (capped by `max_allowed_packet`, 256 MB)
  and held in PHP memory on the way, and reports now run to hundreds of megabytes.
- `report_payloads` was the old home of the documents. It was dropped on 2026-10-04 once
  the files had proved out; the files are the only copy.
- `payload_format` says what a file holds. `submission` (everything since 2026-10-01) is
  the request body exactly as sent - envelope included, gzip removed - so `payload_bytes`
  and `payload_sha256` match the probe's own file. `report` is the older form: the `report`
  object alone, canonically re-encoded. `Report::document()` returns the report either way.
- Submission is idempotent on `report_uid`. The first document wins; the same document again
  answers `200` with what is on file. Different content under the same id is refused with
  `409 report_content_conflict` (since 2026-12-27; before that it got `200`, which told the
  probe a document was delivered that is stored nowhere). The probe keeps a report refused with
  409 in its outbox and does not retry it. The race where two submissions pass
  the lookup together is settled by the unique index and handled in `ReportIntake`.

- An id already used by another device is refused with a different code, `409
  report_id_conflict`, which discloses nothing about the other report. Every content conflict is
  also counted in `reports.conflict_*` and the panel warns. Rows with `payload_format = report`
  cannot be compared (their checksum is of the re-encoded document), so there different content
  still gets `200` and the warning may be false.

**A report body is never decoded on the way in.** `json_decode` costs about 5.6 times the
document, and the old path did it twice - once inside Laravel, which decodes every JSON body
while building the request, and once in the middleware - so anything over ~37 MB died at
`memory_limit` (512 MB). Now:

- `public/index.php` captures `App\Http\IncomingRequest`, which leaves the decoded input of
  `POST /api/v1/reports` empty. The test client does not go through it;
  `IncomingRequestTest` covers it on its own.
- `StreamReportUpload` streams the body, inflates gzip chunk by chunk and enforces
  `max_payload_bytes` on the uncompressed size while it grows (a gzip bomb is refused before
  it is held). The document is then held **once**: `json_validate()` checks it without
  building values, and `App\Support\JsonOutline` finds `report_id`, the type of `report` and
  `scan_time` by byte offset. `UploadedReport` carries that to the request and `ReportIntake`.
- `JsonOutline` is only correct on input `json_validate()` accepted - that is what lets it
  skip a value by counting brackets. Never hand it anything else.
- `IncomingRequest::getContent()` also answers `''` for that route: Laravel calls it when it
  builds the FormRequest (`Request::createFrom`), which would otherwise hold a second copy.
- Multi-member gzip (`cat a.gz b.gz`, pigz) is read whole; bytes after the end that are not
  another member are refused. A body over PHP's `post_max_size` is mapped to the 413 envelope
  in `bootstrap/app.php`.
- `ReportIntake` checks both the write and the move of the file; a failure is a 500, never a
  `201` for a row pointing at nothing.
- Peak memory is about the document plus a few megabytes: a 55 MB report stores in 0.6 s on
  59 MB. `test_a_large_report_is_stored_without_decoding_it` holds that line.

**Reading is bounded too.** `ReportFacts::forReport()` goes through `App\Support\ReportSections`,
which holds the document once as a string and decodes only the top-level keys listed in
`ReportFacts::SECTIONS`, each on its own. Nuclei's findings - the part that grows with the
network, 13 549 entries and 90% of a real report - are never decoded at once: they arrive as
a generator and are folded as they are read. A key `ReportFacts` reads but `SECTIONS` does
not list silently reads as absent; keep the two in step. `Report::document()` still decodes
everything and is for tests and small documents only.

**`scanned_at` is the one field read out of the document on the way in**, and it exists for
a single question: did the probe scan late, or did it hold a finished report? Without it
the panel shows only `received_at`, so a document that sat on a device for four days
arrives at the top of the list wearing today's date. `ReportIntake` fills it through
`App\Support\ScanTime`; the panel shows it beside the receipt with the gap between them.
This is not the parser: nothing else is interpreted, and `Report::card()` does not carry
it, so the API contract is untouched.

The probe writes `scan_time` with **no zone in it**, so one has to be assumed before it can
be compared with `received_at`, which is UTC. `pensec.reports.probe_timezone` holds the
assumption (`Europe/Warsaw`) and is the first thing to check if every delay is suddenly two
hours out. `ScanTime` accepts only the formats it knows and returns null for anything else,
including a 1970 date - a Raspberry Pi has no clock of its own, and a probe that never
reached NTP would otherwise report a delay measured in decades. Null renders as "nie
podano" rather than as a zero.

**Reports above 20 MB are stored but never analysed** (`pensec.reports.max_analysis_bytes`,
Rafał's decision of 2026-12-27). Good runs stay under 11 MB; those from 28 MB up were a probe
fault: `nuclei_results.scans`, the scanner's bookkeeping, or a flood of findings.
`Report::isTooLargeToAnalyse()` guards the parse job, the narrative job, the panel buttons and
`pensec:parse-reports`; the panel and the portal show `tooLargeNotice()`. The status is `failed`,
with no new enum value, and `statusLabel()` names it properly. Seven older reports are above the
limit; the findings and PDFs made before it stay available but cannot be made again. The limit also
keeps the cron worker away from its 512 MB `memory_limit`, which ends between 80 and 112 MB of
JSON; do not raise the memory instead.

### Devices and authentication

- No Sanctum. Device tokens are 64 hex characters, stored only as an unsalted SHA-256
  digest - unsalted deliberately, because lookup is by hash.
- `token_prefix` exists so the panel can tell two probes apart without being able to
  reconstruct a token.
- A device carrying reports cannot be deleted (`restrictOnDelete` plus a guard in the
  controller). Reissuing a token exists because otherwise a lost token would leave such a
  device permanently unusable.

### API responses

`App\Support\ApiResponse` is the only place the envelope is built, and
`App\Enums\ApiErrorCode` is the only source of error codes. **A code, once published in
the contract, must not change meaning.** Failures are mapped in `bootstrap/app.php`, so
validation, throttling and unexpected exceptions all leave in the same shape.

`Report::card()` is the single serialisation of a report. Anything returning a report
delegates to it.

### Languages

- API messages: English (`lang/en/api.php`) - the audience is firmware.
- Panel: Polish (`lang/pl/panel.php`), locale switched per request by the
  `panel.locale` middleware, so the API keeps answering in English.
- Landing page: Polish copy inline in `resources/views/home.blade.php`. It is page
  content rather than reusable UI strings, and a `pl` app locale would contradict the
  API's `en`.
- Documentation in `docs/`: English.

### PDF reports

A report yields two documents - `expert` and `client`. Same scan, same figures, different
wording. Both live in `report_narratives`, one row per report per variant, unique on the
pair.

**The model never supplies a number.** `ReportFacts` derives every figure from the stored
document - hosts, open ports, findings, ICS endpoints - and the same array feeds both the
tables in `resources/views/pdf/` and the brief the model is given. DeepSeek writes prose
around facts it was handed and sees nothing else, so it cannot name a host that was not
discovered. `NmapOutput` is what makes this possible: the probe stores nmap's console
output verbatim, and that text is parsed rather than shown. If a section's prose is missing,
the facts still render.

**"Nothing found" and "did not run" are different results and must never render alike.**
`ReportFacts::exposure()` classifies each check as absent, failed, clean, or carrying
findings. This is not theoretical: on a real report every nuclei entry was an error
(`no templates provided for scan`), and counting those entries as findings put "5 trafień
skanowania szablonami" into a document where the scanner had produced nothing. The brief
says so in as many words, because a model shown a bare count will report it as a result.

**Severity is graded in code.** `App\Support\Severity` turns evidence into weight and
`ReportFacts::ranked()` gathers every section's findings into one ordered list, so the
document opens with what to do first instead of six sections of equal-looking text. The
model is handed the ranking and told not to re-grade anything.

The grading is deliberately cautious, and one rule carries most of the value: **nmap's own
confidence wins.** `http-phpmyadmin-dir-traversal` prints `VULNERABLE:` and a CVE and then
admits `State: UNKNOWN (unable to test)` - that is graded medium, not critical, because the
script announced what it looks for and then failed to confirm it. A script that timed out or
errored is not a finding at any weight: it joins `gaps`, which is kept apart from `findings`
so a hole in the coverage can never be sorted below the problems it may be hiding.

**The closing section is chosen from the evidence.** `facts['plan']` is `repair` when
anything is actionable **or** any coverage gap exists, `maintain` only when neither is true -
a badanie with holes never earns the congratulatory ending, because nobody can vouch for what
was not examined. The template, not the model, writes the standing final bullet, so it
appears on every report word for word.

**The two variants differ in register, not in facts.** Expert is impersonal and passive with
recommendations as verbal nouns ("Wyłączenie obsługi SSLv3 na 192.168.100.1"); client is
plain second person with the reason it matters. Both must attribute every finding to a
specific IP where the brief supplies one.

**Diagnostics are described, not dumped.** The probe sends these as small objects of
technical flags, and `{"gratuitous_arp_blocked": false}` printed as key and value tells a
reader nothing - worse, a bare `false` looks like a failure when it is sometimes the good
outcome and here is the bad one. `App\Support\Diagnostics` holds the sentence each known
flag means in both directions plus which way round is a concern; `TsharkEndpoints` parses
the `top_talkers` console dump into a real table. Unknown keys and fields still render under
a humanised name, so a new test on the probe appears in the report rather than vanishing.

**Generation is queued, rendering is not.** `POST …/narrative/{variant}` only enqueues
`GenerateReportNarrative`; the row exists as `pending` first so the panel has something to
poll. The PDF route renders from what is on file and never waits on a model, which is why a
second download is free and gives the same document. Re-generating is a separate,
confirmed action.

**The facts are kept with the prose.** The job stores the facts it handed the model in
`report_narratives.facts`, and the PDF renders its tables from that snapshot, not from a
fresh reading. The document never changes, so the snapshot holds nothing that is not in it;
what it buys is that tables and prose always describe the same numbers, even after
`ReportFacts` learns to read a report better. A narrative written before snapshots existed
gets one on its first download - its prose then sits beside the newer reading. The
narratives from before 2026-10-04 are left that way on purpose: they are test runs of no
value, so do not spend DeepSeek calls regenerating them. Regenerating clears the snapshot.

**Schema 3 reports say which tests ran, and that is what coverage is built from.**
`audit_group_status` lists 19 test groups, but the probe marks a group `failed` when any one
path failed - a port scan that worked on twenty hosts and timed out on three is `failed`. So
the evidence paths are read instead: a group with no `ok` path never ran; otherwise the
hosts it failed on are named. One gap per group, listing hosts - not one per host per
module, which once turned 182 timeouts into a 30-page PDF. Reports without groups fall back
to `module_status` folded per module. `report_summary.overall_result` (`operator_stop`,
`completed_with_module_errors`) opens the gaps and appears on the cover.

Schema 3 also writes `[]` for a test that was stopped before it started, so once a report
carries groups at all, an empty exposure module is only "clean" when its group
(`EXPOSURE_MODULES`) says it ran; a group skipped everywhere makes it "nie dotyczy"; anything
else is "test nie wykonał się". Only the oldest reports, with no groups, still read `[]` as
clean. Results in a `timeout`/`failed`/`blocked` state, and any `*_FAILED` type
(`RESPONDER_START_FAILED` carries severity HIGH), are errors; `skipped`/`not_applicable` are
nothing; `ok` without a severity is a clean check; `no_observation` counts as a check only
when the module reported no error. Older `module_status` names are folded into the same
groups (`MODULE_GROUPS`), so section notes work for both generations.

An NSE script is a gap ("nie uzyskał odpowiedzi") only on nmap's own failure words - an
`ERROR:` line, "Script execution failed", or a short output that is just a timeout. The
output also carries the target's reply, and a router page saying "The session is timeout."
once demoted two real findings. The PDF partials put
`pdf.partials._pokrycie` above every section whose test did not run in full, and drop their
"nothing found" sentence when it did not run at all.

**Correlations are folded and graded down.** `cve_correlations` lists every CVE matched to a
software version on its own - 44 lines for one router. They are folded into one finding per
software per host, graded by the worst CVSS, and - being version matches nobody exploited -
one step lower than the score says (`Severity::ofCvss`), the same rule as an NSE script that
could not confirm itself. Where they exist, the `vulners` script findings for that host are
dropped, because the correlation is built from them. Nuclei matches are folded per template
and host with a count, and are never marked confirmed - a template match is an observation,
not a proven vulnerability.

**Schema 3 moved the deep-scan evidence.** Up to schema 2 the NSE output was nmap console
text in `deep_vulnerabilities`; schema 3 sends one entry per script in `nse_script_evidence`,
each with a bounded `evidence_excerpt`, a `state` and the CVEs it cited. Both are read into
the same deep-finding shape. The entry's `state` is the probe's verdict and overrides the
excerpt: `not_vulnerable` is clean even when the excerpt quotes a CVE (what the script looks
for), `vulnerable` floors the grade to high. Exact-duplicate records collapse; two ports
(443 and 4443) stay as two endpoints.

**The probe's own verdict, where it gives one, decides a finding's fate.** `finding_state`
(`false_positive`, `not_applicable` → dropped; `confirmed` → confirmed; `candidate`/
`probable`/`unverified` → shown unconfirmed) is honoured on CVE and posture findings when
present; older reports without it fall back to CVSS confirmation and evidence classification.
A nuclei template match is never confirmed. Grouped non-security extractor hits
(`grouped_observations`, `security_location_observations`: clock times, hex colours) are
tallied as `observations` and shown as a note, never as findings.

**Diagnostics went structured in schema 3.** `top_talkers_evidence` carries pre-parsed
endpoint rows (the old `top_talkers` was tshark console text, still handled); `App\Support\Diagnostics`
builds the traffic table from either. `bandwidth_evidence.metrics` renders as labelled
readings. An address that changed owner mid-scan lands in `unattributed_identity_attempts`
and is set aside as a coverage note - never pinned on a device. Full per-device history
(`device_observations`) is not rendered yet; the IP-keyed sections describe the current
owner, which is what the contract says they do, so nothing is misattributed.

**Lists are whole in the facts and cut where they are shown.** The PDF and the brief cap long
lists (findings 60/80, a module's results 15/40, CVEs 8/10) and always say how many were left
out; counts are never computed from a cut list. dompdf embeds font subsets
(`isFontSubsettingEnabled`): 165 KB instead of 1.2 MB per PDF.

**The repair guide is a third document, not a third register.** `NarrativeVariant::Technician`
shares the row, queue, polling and facts snapshot with the two reports, but has its own brief
(`RemediationPrompt`) and template (`pdf/remediation.blade.php`); `isRemediation()` is where
the job and controller branch. The model is handed only the actionable findings from
`facts['findings']`, numbered, each with the device it sits on (vendor, model, system) and the
host's services with versions, and answers in `### KROK: N` blocks. The list of what to fix
comes from the facts, not the answer: a finding the model skipped still renders with a note,
and a block for a number not on the list is dropped. Concrete steps are the point of it, at
Rafał's request - the prompt asks for commands and settings, but where a menu path depends on
firmware the model must say to confirm it, and the template carries a standing caveat
(AI-assisted, back up the config, use a service window). The guide does not replace the
reports' own recommendations; both stay. It is not published on the landing page.

A database finding names its engine (`DB_ENGINES`) in `where`: without it the first generated
guide fixed MySQL for an RCE the probe found in PostgreSQL.

**The guide is written in parts.** `RepairPlan` groups actionable findings into problems
(`FindingGroups`), numbers them once and stores that as `report_narratives.plan`; each request
answers up to 15 problems and is kept in `report_narrative_parts`, one queued job per part, so
"Uzupełnij brakujące" pays only for what is missing. The numbers must not move afterwards.
Guides with `plan = null` predate this and keep rendering the old way.

**Every paid request goes through `AiBudget`, and it fails closed.** `AI_ENABLED` plus every
limit and price in `config/ai.php` must be set, or nothing is sent. The worst case is booked in
`ai_calls` before sending and lowered to the real cost afterwards; an unanswered request stays
booked in full. Three failures in a row pause everything for an hour. Changing the model in
`config/services.php` means changing the prices too. After editing `.env`: `config:clear` and
`queue:restart`. Without AI a document is still offered from the facts alone (`isFactsOnly()`),
in the panel only - never to a client.

**The queue needs its worker.** `QUEUE_CONNECTION=database` and a crontab entry runs
`queue:work --stop-when-empty --timeout=330` every minute. Without it a click leaves the
report `pending` for ever. The chain is `queue.connections.database.retry_after` (360) >
worker `--timeout` (330) > the job's `$timeout` (300) > `services.deepseek.timeout` (240).
`retry_after` is the one that was missed: at Laravel's default of 90 the next minute's
worker picked a slow job up again and, with `--tries=1`, failed it while it still ran.

Two DeepSeek settings are scars, not preferences, and both are commented where they live:
`max_tokens` is only a ceiling against a runaway answer (32 000, far above any real one, because
v4 reasoning tokens count against it) and an answer that reaches it is a failure, never a short
report; and `reasoning_effort` is pinned low. The same lesson is recorded in
`device.ursalogic.pl`, which is worth reading before changing either.

dompdf cannot read WebP, so the cover uses `public/images/pensec-logo-print.png` - flattened
onto white, no alpha. Polish diacritics need DejaVu Sans; do not swap the font family
without checking them.

One Blade trap cost real time here: a directive glued to a word character
(`…czystym@endif`) is left uncompiled and surfaces as `syntax error, unexpected end of
file`. Keep whitespace before `@if`/`@endif` in prose.

**Build into another directory first.** `npx` can hang on this host before Vite even starts,
and a build stopped half way leaves `public/build` empty, which breaks the live site. On
2026-12-30 this took a second:
`RAYON_NUM_THREADS=1 timeout 50 node node_modules/vite/bin/vite.js build --outDir <elsewhere> --emptyOutDir`.
Then copy the new files into `public/build/assets` and move `manifest.json` in last.

### The public site and its two stylesheets

Every public page, the course included, extends `site.layout` and loads `resources/css/site.css`
and `resources/js/site.js` (the look is called "Soczewka", approved 2026-12-30). The panel and the
portal load `app.css`. The two sheets have separate token names and must not be loaded together.
`partials/cookie-consent` carries its own styles and takes each colour from whichever sheet is there.

- `resources/scope.json` is the list of tests on `/tests`: areas, their place filter and their
  tools. It claims only what the probe does. The search in `site.js` shows itself, so without
  JavaScript the page is the plain full list.
- `site/questions` is the one copy of the questions on the home page and the process page.
- `resources/js/plant.js` draws the plant on the home page. `data-building` on a tab is the
  building's index there; the texts live in `home.blade.php`, so they are readable without
  JavaScript. It stops drawing off screen and stands still under `prefers-reduced-motion`.
- `site.css` serves both themes from one token set: light on `:root`, dark on
  `:root[data-theme='dark']`. The switch and the stored choice are the shared `theme-boot`.
- Onest and JetBrains Mono are served from `resources/fonts`, never from Google.
- `resources/js/course.js` runs the course: ticks on opened lessons, the "Dane do poleceń" form that
  fills the `[TARGET]`-style placeholders of a lesson's commands, chapter questions and the exam. A
  new placeholder needs a label in `FIELDS` there; `[PASS]` is left out on purpose.
- The certificate has one description for the browser: `course/certificate-sheet` with
  `resources/css/certificate.css`, shown both on the certificate's own page and as the example on
  `/course`. `pdf/certificate` is the same design for dompdf: change both together.

### Light and dark theme (`app.css`)

One token set serves both themes. `@theme` in `resources/css/app.css` defines the dark
values; `:root[data-theme='light']` re-points **the same names**, so no utility class
carries a theme variant and no view knows which theme is on. Anything added must be
expressed in those tokens - `ink`, `ink-raised`, `ink-line`, `brand`, `brand-deep`,
`chrome`, `muted`, `warn`, `warn-line`, `warn-soft`. A literal colour or a `text-amber-300`
will only be right in one theme.

Gradients, glows and the grid cannot be written as utilities, so they read plain custom
properties (`--glow-near`, `--card-face-top`, `--chrome-text-top`, `--logo-glow`…) that
the light block re-points as well.

The choice is stored in `localStorage` under `pensec.theme`; with nothing stored the
system preference decides. `partials/theme-boot` is included **before** the stylesheet and
runs synchronously, so the stored theme is on `<html>` before the first paint - moving it
lower, or into a bundle, brings the flash back. `<html data-theme="dark">` in the markup is
what a browser without JavaScript keeps.

Both logos ship in the markup and CSS hides the one that does not apply
(`theme-when-dark` / `theme-when-light`), so the right one is correct on the first paint
without a JavaScript `src` swap. The light files are built onto the same canvas as the dark
ones - `768x256` for the logo, `512x590` for the mark, content scaled to the same fraction
of it - so switching moves nothing on the page. Sources live in `resources/images/`;
everything in `public/images/` is derived from them.

### Landing page

Deliberately contains **nothing about the API** - no endpoints, no tokens, no contract.
The quote form is on it too (`site.lead-form`). It is a client-facing page; the technical layer is internal. Keep it that way when
editing. Every claim about what the audit does must be backed by the probe; the engine
spec on `/` and `/tests` is kept true to the firmware, not aspirational. There is no longer
a "Stan prac" section - Rafał dropped it as not useful on a client page; the sections now
are the plant with example findings, the three documents, the steps, the nine areas, the
questions, the course and the quote form. Sample reports under `public/reports/` are generated from a synthetic,
anonymised scan - regenerate them if the report layout changes.

### Public pages: copy, buttons, SEO

- **Copy is impersonal and descriptive** ("jest przeprowadzany", never "przeprowadzamy" or
  "napisz do nas"), everywhere: pages, articles, privacy policy, portal, meta tags. No dashes
  in prose or titles; titles use `| Pensec`. Button labels may be imperative.
- **Button rule in the panel and portal (`app.css`):** a button inside a card is `rounded-md` with a
  `border-t border-ink-line pt-6` line above it; a button below a card, on the page background,
  is `rounded-full` with no line.
- The `app.css` build is old; prefer utility classes some view already uses, or inline styles,
  over new ones (see "Building assets").
- `public/images/pensec-share.png` (1200x630) is the link preview of every public page: a capture of
  the home page's plant, to be redone when that drawing changes. `errors/404` serves every wrong
  web address, the panel's and portal's too; under `/api` the answer stays JSON.
- `SitemapController` lists the static routes plus the course and `/wiedza` manifests - add a new
  public page there.
- Knowledge base: `resources/articles/articles.json` + `{slug}.md`, rendered like the course.
  The FAQ was folded into it; `/faq` is a permanent redirect to `/wiedza`. Articles are drafts
  awaiting Rafał's edit and, like the landing page, claim only what the probe does.

### Leads and analytics

The contact page is a single form. `LeadController` stores a `Lead` first, then mails
`pensec.leads.notify_to` best-effort, so a lead survives a mail failure. `RememberLeadSource`
(web middleware) keeps the visit's `utm_*`/`gclid`, external referrer and landing page in the
session; a tagged visit replaces it, an untagged one never overwrites it. The panel calls
leads "Wiadomości".

Google Analytics 4 is off unless `PENSEC_GA_ID` is set. When set, the cookie banner offers a
choice and the tag is injected by JavaScript **only after consent**, never on panel/portal;
the footer's "Ustawienia cookie" withdraws it, and the privacy policy switches its text on the
same config. A sent form fires `generate_lead`. Do not load the tag in markup.

### Client portal

`/portal`, guard `client` (provider `clients`), fully separate from the panel's `web`
guard - which is why the panel group says `auth:web`/`guest:web` explicitly; a plain `auth`
would admit a client session. Administrators create clients and assign devices
(`devices.client_id`); the client sets a password through a one-time link
(`ClientProvisioning`, hash only, shown once). Every portal read is scoped by
`report.device.client_id` and answers 404 otherwise. The read-only analysis is the shared
`partials/report-analysis`, also used by the panel.

### Panel

Every account has full access. There are no roles: an administrator can manage probes,
read every report and create or remove other administrators. Removing your own account is
refused.

Changing a password does **not** require the current one - deliberate, at Rafał's request,
because an administrator signed in for weeks rarely remembers it. Every other session is
dropped when the password changes - which only works because the panel's `auth` group also
carries `auth.session`; `Auth::logoutOtherDevices()` alone re-hashes and nothing more.

### Documentation URLs

- `/api/openapi.yaml` serves the contract file directly, so there is no second copy.
- `/docs/{slug}.html` serves any `.html` file in `docs/`. The slug pattern
  `[A-Za-z0-9_-]+` is the whole defence: it admits no slash and no dot, so nothing outside
  the directory and nothing but `.html` is reachable. `DocumentationTest` pins this down;
  keep those cases if the route is touched.
- The reference UI (Scalar) is vendored in `public/vendor/scalar/` rather than loaded from
  a CDN.
- The integration guide in the panel (`/panel/api`, PDF at `/panel/api/pdf`) has one source,
  `resources/docs/api.md`, in Polish. `ApiDocumentationTest` holds its codes, statuses and limits
  to the code, so a new error code needs a row there. `ApiDocumentation::UPDATED_AT` is raised by
  hand with every change of the text.

### Report progress

`GET /api/v1/reports/{report_id}` lets a probe read how far its own report has got. On since
2026-12-27 and part of `openapi.yaml`; the answer has no `success`/`message` envelope, on purpose.
`PENSEC_REPORT_PROGRESS=false` is an emergency switch that removes the route. `phpunit.xml` sets
the variable, because otherwise the value in `.env` would decide whether the tests pass.

### Tunables

`config/pensec.php` holds the business constants: 256 MB report limit (uncompressed), 30 submissions per
minute per probe, token length. They are config, not `.env`, and not class constants.

---

## 5. Deliberately not built

- **Code map** (`code-map.html`, FOUNDATION §4) - skipped by decision: the API is a single
  endpoint and the map would cost more to maintain than it returns.
- **Discord alerting** (FOUNDATION §5) - deferred, to be picked up later.
- **Report parsing in the API** - LANDED 2026-10-18 (no longer "not built"). A queued
  `App\Jobs\ParseReport`, dispatched from `ReportIntake` for every newly stored report, reads
  the document **bounded** through `ReportFacts::forReport` and persists a `report_findings`
  row per finding (idempotent by a `fingerprint`) plus a `summary` JSON on `reports`. Nothing
  is parsed on the way in and the stored document is never rewritten, so a firmware format
  change still costs a `ReportFacts` edit, not a migration. `ReportStatus` grew
  `received → parsing → parsed → failed` (PHP enum and the OpenAPI enum in lockstep; additive,
  the card gained no fields). Derived findings are shown in the panel only. Future parsing
  refinements add more derived storage; keep the PHP and contract enums in step.
- **Password reset for another administrator** - an administrator sets the initial
  password when creating an account; the account owner changes it themselves.

---

## 6. The course (`/course`)

A Polish course on **manual exposure assessment of internal infrastructure**. Its DNA: it
mirrors the **test surface of the probe** (`rpi-pentest`) and teaches each technique by hand,
in an auditor's voice (detection and evidence, not exploitation). It never names the probe.
`resources/course/AUTHORING.md` is the **redactional contract** and wins on any course style
question: language rules (no dashes, parentheses only for English terms, avoid "które",
blocks only for commands), the *observation → interpretation → validation → impact* schema,
the command convention, lesson skeletons, and the decision that **the probe's source code is
the ground truth for commands** (there is no lab, so commands are grounded in the code plus
tool docs, not live-tested).

- **Content vs structure.** Lesson prose lives in `resources/course/<chapter>/NN.md`.
  `resources/course/structure.json` is the **only** place chapters are ordered and chapters
  and lessons are named - names are **not** derived from file or directory names. A lesson is
  reachable only when the manifest lists it and its `.md` exists; `CourseController` never
  builds a path from the raw slug, so there is no traversal. Directory prefixes are **not**
  load-bearing (the manifest array is the order); they were renumbered on 2026-10-18 to run
  `00`→`08` in manifest order, so the prefix now matches the reading sequence.
- **Fundamentals vs technique lessons.** Short concept lessons (metodyka, fundamenty) flow
  without headings; technique lessons use natural, content-specific section titles, never a
  stamped "Mechanizm / Procedura" skeleton. Fundamentals show a read-only inspection command;
  offensive execution stays in its own module.
- **Exam is a decision lab.** `resources/course/exam.json` is an ordered scenario of steps
  (`context`, `type`, `prompt`, `options`, `correct`). `ExamController` grades on the server;
  the `correct` index never reaches the browser. A pass plus a name issues a `Certificate`
  (unguessable `public_id`; the URL is also its verification), downloadable as PDF via dompdf
  (`pdf/certificate.blade.php`, A4 landscape, DejaVu Sans, the flattened PNG logo).
- **Checkpoints.** `resources/course/checkpoints.json`, keyed by chapter directory, holds a
  few questions per chapter. They render at the end of the chapter's last lesson and are
  graded by `CourseController@checkpoint` on the server (no certificate). `correct` stays off
  the page.
- **Cookie consent.** `partials/cookie-consent.blade.php`, included on every public page,
  states only necessary cookies are used and stores consent in `localStorage`. There is no
  tracking to gate.
- The course is still **in writing**: text is drafted and awaits Rafał's editorial pass, and
  commands await a lab spot-check before launch.
