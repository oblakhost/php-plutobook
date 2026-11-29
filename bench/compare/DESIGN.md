# Comparison bench design

Agreed on 2026-11-27 (bead `pdf-ext-e8f`).

## Why

Show how PlutoBook compares with the tools PHP developers use today for
invoice PDFs: how fast each one is, how much code and setup each needs, and
how hard each is to get right. Oblak's WHMCS renders invoices with Gotenberg,
so the WHMCS invoice fixtures are the test case.

## What it measures

One invoice, `tests/fixtures/invoices/rsd-server-maintenance.html`: two pages,
Serbian Latin text, eight line items with 20% VAT, embedded Liberation Sans
and logo, flexbox layout. Its Gotenberg PDF is the reference. The WHMCS
stylesheet uses CSS Grid in 7 rules, which PlutoBook can't lay out yet, so the
fixture swaps them for flexbox; the report says so and counts it against
PlutoBook's "code you write".

| Engine | Input | How PHP calls it |
| --- | --- | --- |
| PlutoBook | fixture HTML | the extension, in-process |
| Gotenberg 8.40.0 | fixture HTML | `gotenberg/gotenberg-php` + Guzzle over HTTP |
| Chrome, kept running | fixture HTML | `chrome-php/chrome` (DevTools protocol) |
| Chrome, one process per PDF | fixture HTML | `google-chrome --headless --print-to-pdf` |
| wkhtmltopdf 0.12.6.1 | fixture HTML | `knplabs/knp-snappy`, binary in a container |
| Dompdf, mPDF, TCPDF | fixture HTML | each library's HTML entry point |
| Dompdf port | invoice data | table-based template written for Dompdf |
| TCPDF port | invoice data | TCPDF drawing API |

- **Speed.** Warm: one process, 3 untimed renders, then 50 timed (median,
  p95, min). Cold: a fresh PHP process per PDF, from start to PDF on disk,
  including Chrome launch or HTTP connection setup (5 runs); closing the
  engine afterwards isn't counted. Gotenberg's container start and the
  container engine's `exec` overhead are reported separately. Each process
  loads only the PHP modules its engine needs.
- **Memory.** Peaks over the warm renders: the PHP process's RSS; the cgroup
  of the PHP process and everything it started (Chrome included), via
  `systemd-run --user --scope`; and the container's cgroup for Gotenberg and
  wkhtmltopdf.
- **Fidelity.** Page count, embedded fonts, the invoice's key strings found by
  `pdftotext`, an ink-layout score against the reference (F1 of ink pixels at
  30 dpi with one pixel of tolerance), and contact sheets of the first two
  pages next to the reference.
- **Boilerplate.** Code lines (no blanks or comments) in each adapter and, for
  the ports, the template. Composer packages each engine pulls in and their
  size, PHP extensions they need, and services or binaries they need.
- **Difficulty.** Setup steps and problems met, written per engine from what
  happened while building the bench.

## Approaches considered

1. **Same HTML for every engine.** Strict, but Dompdf, mPDF, TCPDF and
   wkhtmltopdf can't lay out flexbox or load woff2, so their output is
   broken and their boilerplate looks smaller than it really is.
2. **Ports only.** Fair to every library, but hides what happens when you
   hand them the HTML you already have.
3. **Both (chosen).** Run the unchanged HTML through every engine, and add
   TCPDF and Dompdf ports that make the invoice look right their own way. The
   ports' line counts are the real cost of using those libraries.

## Decisions

- Lives in `bench/compare/`, separate from the extension's tests, with its own
  `composer.json` and lock (platform PHP 8.3, which gotenberg-php 3.9
  requires). Composer is the pinned `composer.phar` run by the checkout's
  private PHP.
- `bench/compare/setup VERSION` builds the rivals' PHP modules (mbstring with
  Oniguruma, gd, curl, sockets) from that PHP's source tree into
  `.local/bench/VERSION/`, installs Composer packages, builds the wkhtmltopdf
  image and pulls Gotenberg. Downloads are checksum-pinned in
  `bench/compare/sources.sha256`, read by `scripts/fetch-source` through
  `PLUTOBOOK_SOURCES`; `tools/sources.sha256` keys the Windows renderer cache,
  so the bench stays out of it.
- `bench/compare/run VERSION` starts the containers, runs every engine, writes
  PDFs, page images, `results.json` and `RESULTS.md` to
  `artifacts/bench/compare/`, and stops the containers and any Chrome it
  started. Each child starts in its own process group and is killed with it
  after 120 s plus 2 s per render. `--save` copies the report and contact
  sheets into `bench/compare/results/`.
- Ports use Liberation Sans 2.1.5 TTF (the font the fixture embeds as woff2),
  so font setup counts as part of their work, and the fixture's logo
  flattened onto white (`assets/logo-flat.png`): the page is white, and the
  original RGBA PNG costs Dompdf and TCPDF 35–55 ms per render in PHP alpha
  handling. PlutoBook gains under 1 ms from the flat logo, so the HTML engines
  keep the fixture unchanged.
- Chrome is the host's `google-chrome` (or `CHROME_BINARY`), used read-only
  with a throwaway profile. Its version goes into the report.
- The report uses plain wording and states what each number includes.

## Non-goals

Concurrency or throughput under load, other invoices, CI, and Windows.
