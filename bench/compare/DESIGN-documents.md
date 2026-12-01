# Seven documents and a public benchmark page

Design agreed on 2026-11-27. It extends the comparison bench in
[DESIGN.md](DESIGN.md), which covers one WHMCS invoice; read that first.

## Why

php.plutobook.dev should show visitors how PlutoBook compares with the other
ways PHP apps make PDFs, on documents like the ones they make, with numbers
anyone can reproduce. One invoice is too narrow a test, so the bench grows to
seven documents. Each one gets a Chrome reference made by Gotenberg, and a
docs page is generated from a real run.

## Goals

- Six new document templates, plus the existing WHMCS invoice:

  | Id | Document | Paper | What it exercises |
  | --- | --- | --- | --- |
  | `invoice` | WHMCS invoice (existing fixture) | A4 | flexbox columns, tables, Serbian Latin, kept-together blocks |
  | `report` | monthly operations report, 4–6 pages | A4 | running header and footer with "Page X of Y", a long table whose header repeats on each page, inline SVG charts, a two-column section, KPI tiles |
  | `ticket` | event ticket | custom, about 210 × 80 mm | a display web font, gradients, rounded corners, a dashed tear line with notches, rotated text, an SVG QR code and barcode |
  | `letter` | multilingual business letter | A4 | Latin, Serbian Cyrillic, Arabic (right to left, mixed with numbers) and Devanagari in one document, with embedded Noto fonts |
  | `label` | shipping label | 4 × 6 in | large condensed type, a monospace font, thick rules, a Code 128 barcode and a 2D code, a small packing list |
  | `payment-slip` | SEPA credit transfer slip | A4 | a remittance notice above a tear-off slip, IBAN in character boxes, an EPC ("GiroCode") QR code |
  | `contract` | short service agreement, 2–3 pages | US Letter | numbered clauses with CSS counters, justified text with hyphenation, a running footer with page numbers and an initials line, a signature block kept on one page |

- Every HTML engine renders every document: PlutoBook, Gotenberg, Chrome via
  chrome-php, the Chrome command line, wkhtmltopdf, and Dompdf, mPDF and TCPDF
  given the same HTML. The existing TCPDF and Dompdf ports stay, for the
  invoice only.
- One command regenerates everything, including the docs page:
  `bench/compare/run VERSION --docs`.
- A new top-level docs page, **Benchmarks** (`docs/benchmarks.md`), listed
  after *Limitations* in `website/sidebars.js`, with its images in
  `docs/assets/benchmarks/`.

## Non-goals

- New hand-written ports. The invoice ports are the one worked example of
  what porting costs.
- Concurrency, throughput, Windows or CI runs.
- Testing JavaScript or CSS Grid.

## Anti-goals

The page fails, even if it runs, when:

- **It reads as rigged.** The templates are designed for Chrome the way a web
  developer would write them for print. Nobody adjusts a template to make
  PlutoBook, or any other engine, look better. Template authors check only
  the Chrome render. PlutoBook's flaws show in the scores and the pictures.
- **It hides what was left out.** The page says plainly that the templates
  avoid CSS Grid and JavaScript because PlutoBook doesn't support them yet,
  and links to [Limitations](../../docs/limitations.md). It repeats the
  invoice's Grid-to-flexbox swap.
- **It claims more than one machine shows.** The page names the hardware and
  versions, says results vary by machine, and doesn't call PlutoBook "the
  fastest PDF library": the TCPDF port is faster.
- **It reads like internals.** The page follows the docs style: plain
  language for the reader, short sentences, internals left to the bench's
  README.

## Constraints

- Everything in [DESIGN.md](DESIGN.md) still holds: the private PHP, private
  prefixes, pinned downloads in `bench/compare/sources.sha256`, child
  processes with only the modules each engine needs, the cgroup memory
  method, and cold time measured until the PDF is on disk.
- Fonts are OFL or Apache-licensed. Each is pinned by version and checksum,
  and fetched by `setup` into `.local/bench/fonts`, not committed. The docs
  page or bench README credits them.
- Every engine gets the identical HTML string. Templates use no network and
  no files at render time.
- Chrome is the reference: avoid CSS Chrome can't do either (footnote floats,
  `string-set`), so a difference always points at the engine under test.
- The docs site build (`npm run build` in `website/`) must pass, with
  `onBrokenLinks: 'throw'`. `website/node_modules` is a project-local install.
- Committed images stay small: about 2 MB for the whole page.

## Approaches considered

1. **Self-contained HTML built from sources (chosen).** Each template is
   edited as ordinary files. A build step inlines CSS, fonts and images as
   data URIs, so every engine gets the same single string and speed measures
   rendering only.
2. **HTML with linked files.** More like real apps, but each engine loads
   files differently: Gotenberg needs every asset uploaded, and chrome-php's
   `setHtml()` can't read `file://`. The bench would partly measure asset
   plumbing.
3. **PHP templates rendered from JSON data.** The most like WHMCS, but the
   engines see the same HTML as with approach 1, and it adds a layer to
   maintain.

## How it is built (decided)

- **Sources.** `bench/compare/documents/<id>/index.html` with its own
  stylesheet and image files, and an `about.md` holding one plain sentence on
  what the document tests (used by the docs page). The invoice keeps
  `tests/fixtures/invoices/rsd-server-maintenance.html` as its source.
- **Page settings for engines that ignore `@page`.** Each document folder has
  a `document.json` with its title, and its paper size and margins in
  millimetres, the same values as its `@page` rule (the invoice's also names
  its fixture as `source`). Renderers receive them as a `PageSetup` value
  next to the HTML: `render(string $html, PageSetup $page)`. Engines that read
  `@page` (PlutoBook, Chrome, Gotenberg, Dompdf, mPDF) ignore it, and
  wkhtmltopdf and TCPDF's `writeHTML()` pass it on, as a developer using them
  would. The HTML stays identical for every engine, and the lines that map
  the settings count as that adapter's code.
- **How far adapters may be configured.** Adapters may use options from each
  library's own documentation that any app would set once, the same for
  every document, such as a Unicode default font for UTF-8 text (Dompdf and
  TCPDF ship DejaVu Sans) or mPDF's `autoScriptToLang` and `autoLangToFont`.
  Code that depends on one document's layout is a port, which is out of
  scope. Fonts stay embedded as woff2 only, with no TTF fallback added for
  engines that can't read woff2, because that would mean changing a template
  for an engine.
- **Codes.** QR codes and barcodes are SVG files committed next to each
  template. A committed generator script makes them, with real payloads: the
  ticket's QR holds a ticket URL on `example.com`, and the payment slip's QR
  is a valid EPC payload for a fictitious IBAN. Generating at run time isn't
  needed.
- **Build.** A step in `bench.php` turns each source folder into one
  self-contained HTML file in the run folder. It inlines linked stylesheets,
  replaces every `url()` and `src` that points at a local file or a pinned
  font with a data URI, and fails when any external or relative reference is
  left.
- **References.** `run` sends each built document to the pinned Gotenberg
  8.40.0 with the WHMCS options (`preferCssPageSize`, `printBackground`, zero
  margins) and keeps the PDF as that document's reference. Gotenberg also
  runs as an engine, so its own score is 100% by definition; the page says
  so.
- **The invoice's numbers change too.** The new text measure and the
  library options above replace the invoice-only string check and the
  current drop-in adapters, so the invoice is re-measured like the others.
- **Scores per document.** Layout uses the existing ink F1 score on all pages
  up to a cap of 8. Text uses a generic measure in place of the invoice's
  hand-picked strings: the share of the reference's characters (from
  `pdftotext`, whitespace removed, compared as a multiset) that also appear
  in the engine's PDF. It catches dropped text and wrong glyphs such as
  "Ra?un", and ignores wrapping and letter spacing. Words were tried first,
  but `pdftotext` splits letter-spaced capitals and joined Arabic letters in
  Chrome's own PDFs into fragments, which penalised spacing rather than
  missing text. Characters in any order miss an amount with two digits
  swapped (27,00 for 72,00), so RESULTS.md also lists a word score: whole
  words as a multiset, joined across line-end hyphens and compared without
  hyphens. Line wrapping and column order don't count against it; the docs
  page keeps the character score for the reason above. For the three
  billing fixtures, `scripts/test-invoice` compares PlutoBook's words with
  the references by text and position on every CI run.
- **Found while building:** PlutoBook 0.20 draws no CSS gradients and only
  one background layer, and glyphs from OpenType substitutions (ligatures,
  contextual and localised forms, tabular figures) extract as "�". The
  templates use both because they were written for Chrome; PlutoBook's notes
  and `docs/limitations.md` say so. Release 1.2.1 fixed the text of
  substituted glyphs with a PlutoBook patch, and the saved run uses it.
- **After the final review:** mPDF also ignores `@page` size and margins, so
  it gets the `PageSetup` too. Dompdf maps the generic families (sans-serif,
  serif, monospace) to its bundled DejaVu fonts, an app-wide setting, because
  its `defaultFont` option never applies when a template names a generic
  family. chrome-php reuses one tab, because closing a tab per PDF hung after
  about 20 PDFs. The docs page names Gotenberg's Chromium as the reference,
  shows a "Text you can copy" column, uses short plain summaries per engine
  (`EngineSpec::$summary`) and keeps the detailed notes in RESULTS.md.
- **Run.** `bench/compare/run VERSION [--documents id,...] [--only id,...]
  [--runs N] [--cold N] [--save] [--docs]` measures every document × engine
  pair. It writes `results.json` (nested by document), one contact sheet per
  document showing page 1 of each engine (plus page 2 for multi-page
  documents), and `RESULTS.md`. `--save` copies the report and images to
  `bench/compare/results/`. `--docs` writes `docs/benchmarks.md` and
  `docs/assets/benchmarks/`.
- **The docs page**, in this order:
  1. A short intro: what was compared, and the Grid and JavaScript note.
  2. A summary table, one row per engine: how many documents look like the
     reference (layout at least 95%), the median warm and cold time per PDF
     across documents, the memory used, the code you write and what it also
     needs.
  3. Two document × engine grids: warm time, and layout score.
  4. One short section per document, with its `about.md` sentence and a
     contact sheet.
  5. What each engine took to get working (the registry notes, shortened),
     with a link to the full `RESULTS.md` on GitHub.
  6. How it was measured, the machine and versions, and the commands to
     reproduce it.

## Left to the builder

- Visual design of each template: content, colours and typography, within
  the table above. Make them look like real, well-made documents, and keep
  each built HTML under about 1 MB.
- Which fonts to use, and where to download them (for example, versioned
  Fontsource files on jsDelivr or Google's notofonts releases). Check whether
  PlutoBook honours `unicode-range` before relying on subset files that need
  it.
- The QR and barcode generator: a small library as a Composer dev dependency
  of the bench, or plain PHP.
- Default `--runs` for a full seven-document run. Keep a full run around 10
  minutes.
- How `results.json` is nested, and how `RESULTS.md` is laid out for seven
  documents.
- Image format and size for the contact sheets, within the size budget.
