# WHMCS invoice fixtures

Three invoices in the layout Oblak's WHMCS sends to customers, with made-up
customers, domains and account numbers. Use them to compare PlutoBook's output
with the PDFs WHMCS produces today.

| File | What it covers |
| --- | --- |
| `usd-hosting-renewal` | Paid invoice in English, card payment record |
| `eur-hosting-registration` | Unpaid pro forma in English, international bank transfer |
| `rsd-server-maintenance` | Paid invoice in Serbian Latin, eight items with 20% VAT, two pages |

Each HTML file stands alone. Liberation Sans and the logo are embedded, so it
needs no base URL, local files or network.

## Reference PDFs

WHMCS renders invoices with [Gotenberg](https://gotenberg.dev), which uses
headless Chromium. The PDFs here come from `gotenberg/gotenberg:8` (8.40.0,
Chromium 156) with the same options as the WHMCS addon:

```sh
docker run --rm -p 127.0.0.1:3000:3000 gotenberg/gotenberg:8
curl -sS --fail-with-body -o usd-hosting-renewal.pdf \
  http://127.0.0.1:3000/forms/chromium/convert/html \
  -F 'files=@usd-hosting-renewal.html;filename=index.html' \
  -F preferCssPageSize=true -F printBackground=true \
  -F marginTop=0 -F marginBottom=0 -F marginLeft=0 -F marginRight=0
```

The addon also waits for `window.status == "ready"`. These files have no
script, so leave that option out.

## Changes from the WHMCS stylesheet

The WHMCS stylesheet uses CSS Grid for the header, the billing columns and the
payment boxes. PlutoBook doesn't support Grid yet, so these files use flexbox
for the same layouts. Chromium draws both versions the same way: a few words
move by 1/64 of a pixel.

## What still differs in PlutoBook

- Text sits about 0.35 mm lower and 0.1 mm further left than in Chromium. No
  word moves more than 0.7 mm, so compare text and positions, not pixels.
- PlutoBook treats `overflow-wrap: anywhere` like `word-break: break-all`. It
  splits words even where a space would fit, for example "cPanel Premier 1|00"
  and "Republic of Serbi|a.". Chromium wraps these at the spaces.
