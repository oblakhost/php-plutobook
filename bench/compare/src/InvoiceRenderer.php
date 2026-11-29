<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * Builds the invoice PDF from its data (invoice.json) instead of finished HTML.
 * The ports implement this for libraries that cannot lay out the WHMCS template.
 *
 * Amounts are preformatted strings. The last settlement row is the balance.
 *
 * @phpstan-type Pair array{0: string, 1: string}
 * @phpstan-type Item array{
 *     description: string, period: string, net: string, vat_rate: string, vat: string, gross: string
 * }
 * @phpstan-type Invoice array{
 *     title: string, number: string, status: string, total_label: string, total: string, currency: string,
 *     issuer: array{name: string, address: list<string>, registration: string, website: string, email: string},
 *     client: array{heading: string, name: string, address: list<string>, identity: string},
 *     details: array{heading: string, rows: list<Pair>},
 *     items_heading: string, items_note: string, columns: list<string>, items: list<Item>,
 *     totals: array{label: string, net: string, net_label: string, vat: string, vat_label: string,
 *         gross: string, gross_label: string},
 *     settlement: list<Pair>,
 *     payment: array{heading: string, method: string, fields: list<Pair>, note: string},
 *     footer: list<string>
 * }
 */
interface InvoiceRenderer
{
    /** @param Invoice $invoice */
    public function render(array $invoice): string;
}
