<?php

declare(strict_types=1);

namespace PdfBench\Engines;

use HeadlessChromium\Browser;
use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Page;
use PdfBench\HtmlRenderer;
use PdfBench\PageSetup;

final class ChromePhp implements HtmlRenderer
{
    private readonly Browser $browser;
    private readonly Page $tab;

    public function __construct(string $binary, string $profileDir)
    {
        $this->browser = (new BrowserFactory($binary))->createBrowser(['userDataDir' => $profileDir]);
        // One tab for every PDF: closing a tab after each one hung after about 20 PDFs.
        $this->tab = $this->browser->createPage();
    }

    public function render(string $html, PageSetup $page): string
    {
        $this->tab->setHtml($html);

        return $this->tab->pdf([
            'printBackground' => true,
            'preferCSSPageSize' => true,
            'marginTop' => 0,
            'marginBottom' => 0,
            'marginLeft' => 0,
            'marginRight' => 0,
        ])->getRawBinary();
    }

    public function __destruct()
    {
        $this->browser->close();
    }
}
