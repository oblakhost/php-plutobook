<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use Gotenberg\Gotenberg as GotenbergApi;
use Gotenberg\Stream;
use GuzzleHttp\Client;
use PdfBench\HtmlRenderer;
use PdfBench\PageSetup;

final class Gotenberg implements HtmlRenderer
{
    private readonly Client $client;

    public function __construct(private readonly string $url)
    {
        $this->client = new Client();
    }

    public function render(string $html, PageSetup $page): string
    {
        // The same options as the WHMCS addon, so the template's @page rule decides the paper.
        $request = GotenbergApi::chromium($this->url)
            ->pdf()
            ->preferCssPageSize()
            ->printBackground()
            ->margins(0, 0, 0, 0)
            ->html(Stream::string('index.html', $html));

        return (string) GotenbergApi::send($request, $this->client)->getBody();
    }
}
