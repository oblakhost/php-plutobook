<div align="center">

# PlutoBook for PHP

**Make PDFs from HTML and CSS, right inside PHP.**

**[Documentation](https://php.plutobook.dev)** · [Installation](https://php.plutobook.dev/install) · [API reference](https://php.plutobook.dev/reference/api)

[![Packagist](https://img.shields.io/packagist/v/oblakhost/ext-plutobook?logo=packagist&logoColor=white)](https://packagist.org/packages/oblakhost/ext-plutobook)
[![PHP 8.2–8.6](https://img.shields.io/badge/PHP-8.2%E2%80%938.6-777BB4?logo=php&logoColor=white)](#installation)
[![License: Apache-2.0](https://img.shields.io/badge/license-Apache--2.0-blue)](LICENSE)

[![Linux x86_64 and arm64](https://img.shields.io/badge/Linux-x86__64%20%7C%20arm64-FCC624?logo=linux&logoColor=black)](#installation)
[![Windows x64](https://img.shields.io/badge/Windows-x64-0078D4?logo=data:image/svg%2Bxml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCI+PHBhdGggZmlsbD0iI2ZmZiIgZD0iTTAgMGgxMXYxMUgwem0xMyAwaDExdjExSDEzek0wIDEzaDExdjExSDB6bTEzIDBoMTF2MTFIMTN6Ii8+PC9zdmc+)](#installation)

[![CI](https://github.com/oblakhost/php-plutobook/actions/workflows/toolchains.yml/badge.svg?branch=master)](https://github.com/oblakhost/php-plutobook/actions/workflows/toolchains.yml)
[![Coverage](https://codecov.io/gh/oblakhost/php-plutobook/graph/badge.svg)](https://codecov.io/gh/oblakhost/php-plutobook)
[![semantic-release: conventional](https://img.shields.io/badge/semantic--release-conventional-e10079?logo=semantic-release)](release.config.mjs)

</div>

Write your invoice, report or ticket as an HTML page, and this extension turns it
into a PDF. It runs inside PHP, so it works in your web app, CLI scripts and queue
workers without a headless browser, a separate PDF service or shell commands.

It is built on [PlutoBook](https://github.com/plutoprint/plutobook), a lightweight
engine made for laying out pages for print. It is not a browser engine like
Chromium or WebKit.

```php
$document = new PlutoBook\Document(pageSize: 'A4', margins: '15mm');
$document->loadHtml(
    '<h1>Invoice 42</h1><p>Total: 120.00 EUR</p>',
    css: 'h1 { color: #194572 }',
);
$document->writeToFile('invoice-42.pdf');
```

## Try it

Want to see it work before you install anything? With Docker, this command
installs the extension in a throwaway PHP container and writes `hello.pdf` to your
current folder. It takes about 20 seconds and leaves nothing installed.

> [!NOTE]
> This is a quick demo, not the way to install. On your own server it takes one
> package or one `pie install`; see [Installation](#installation).

```sh
docker run --rm -i php:8.5-cli bash -es > hello.pdf <<'EOF'
{
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq
  apt-get install -y -qq unzip fontconfig-config fonts-dejavu-core
  curl -fsSL -o /usr/local/bin/pie https://github.com/php/pie/releases/latest/download/pie.phar
  chmod +x /usr/local/bin/pie
  pie install oblakhost/ext-plutobook
} >&2
php -d display_errors=stderr -r '
  $document = new PlutoBook\Document();
  $document->loadHtml("<h1>Hello from PlutoBook</h1><p>This PDF was made inside PHP.</p>");
  echo $document->toPdf();
'
EOF
```

## Features

- **Runs inside PHP.** Install the extension and render. Nothing else to run or call.
- **CSS for paper.** Page sizes and margins, running headers and footers, page
  numbers, page breaks, flexbox, tables, multiple columns and SVG.
- **Any language.** Right-to-left and complex scripts such as Arabic, Hebrew and
  Hindi, plus emoji.
- **Your images and fonts.** PNG, JPEG, WebP and SVG images, stylesheets and web
  fonts, from folders you choose or websites you allow.
- **Safe by default.** No network access, and no files outside the folders you
  pass in, unless you allow it.
- **Tells you what's missing.** `getResourceErrors()` lists every image, font or
  stylesheet it couldn't read or download, and why.
- **Ready-made builds.** For PHP 8.2 to 8.6 on Linux (x86_64 and arm64) and Windows
  (x64), plus deb and rpm packages.

## Installation

PlutoBook for PHP is a PHP extension. You install it once on each server or
container, and then every PHP app there can use it. The easiest way is
[PIE](https://github.com/php/pie), the PHP Foundation's installer for extensions:

```sh
pie install oblakhost/ext-plutobook
```

Don't have PIE yet? [How to install](#how-to-install) shows how to get it, and the
other ways to install: deb and rpm packages, cPanel, Docker and Windows.

> [!NOTE]
> **Why not `composer require`?** Composer installs PHP code into your project's
> `vendor` folder. An extension is compiled code that PHP loads when it starts, so
> it has to be installed into PHP itself, and Composer can't do that. PIE is
> Composer for extensions: it is built on Composer, uses the same
> [Packagist package](https://packagist.org/packages/oblakhost/ext-plutobook), and
> can install the extensions your project's `composer.json` asks for. See
> **Composer projects** below.

### Which method to use

| Platform | Versions | Install with |
| --- | --- | --- |
| ![Debian](https://img.shields.io/badge/Debian-A81D33?logo=debian&logoColor=white) | 12, 13 | [deb package](https://php.plutobook.dev/install/debian-ubuntu) or PIE |
| ![Ubuntu](https://img.shields.io/badge/Ubuntu-E95420?logo=ubuntu&logoColor=white) | 22.04, 24.04 | [deb package](https://php.plutobook.dev/install/debian-ubuntu) or PIE |
| ![RHEL, AlmaLinux, Rocky Linux](https://img.shields.io/badge/RHEL%20%C2%B7%20AlmaLinux%20%C2%B7%20Rocky-EE0000?logo=redhat&logoColor=white) | 8, 9, 10 | [rpm package](https://php.plutobook.dev/install/rhel), or PIE on 9 and 10 |
| ![cPanel](https://img.shields.io/badge/cPanel-FF6C2C?logo=cpanel&logoColor=white) | EL 8, 9, 10; Ubuntu 22.04, 24.04 | [oblak-ea package](https://php.plutobook.dev/install/cpanel) |
| ![Docker](https://img.shields.io/badge/Docker-2496ED?logo=docker&logoColor=white) | official `php` images: 8.2 to 8.5, and `8.6-nts` | [PIE in your Dockerfile](https://php.plutobook.dev/install/debian-ubuntu#docker) |
| ![Linux](https://img.shields.io/badge/Other%20Linux-FCC624?logo=linux&logoColor=black) | glibc 2.28 or newer | [PIE](https://php.plutobook.dev/install/other-linux) |
| ![Windows](https://img.shields.io/badge/Windows-0078D4?logo=data:image/svg%2Bxml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyNCAyNCI+PHBhdGggZmlsbD0iI2ZmZiIgZD0iTTAgMGgxMXYxMUgwem0xMyAwaDExdjExSDEzek0wIDEzaDExdjExSDB6bTEzIDBoMTF2MTFIMTN6Ii8+PC9zdmc+) | x64, thread-safe or not | [PIE](https://php.plutobook.dev/install/windows) |

Every method supports PHP 8.2 to 8.6. The Linux builds cover x86_64 and arm64
(aarch64), and the Windows builds cover x64. macOS isn't supported, and on Linux
neither is thread-safe PHP yet, such as FrankenPHP or most PHP 8.6 Docker images.

> [!TIP]
> On Debian, Ubuntu, the RHEL family and cPanel, the packages are the least work:
> your package manager installs the fonts too, turns the extension on for the CLI
> and PHP-FPM, and removes it cleanly. PIE works everywhere else.

### How to install

Click a method to see its steps.

<details open>
<summary><b>PIE on Linux</b>: any distribution with glibc 2.28 or newer</summary>
<br>

PIE downloads the ready-made build for your PHP, copies it into PHP's extension
folder and turns it on. Your PHP must be non-thread-safe:
`php -i | grep 'Thread Safety'` shows `disabled`.

1. **Install `unzip` and some fonts.** PIE unpacks its downloads with `unzip`.
   PlutoBook draws text with the fonts installed on the system; without any,
   the PDF has no text, and `loadHtml()` warns you (added in 1.3.1).

   ```sh
   sudo apt install unzip fontconfig-config fonts-dejavu-core   # Debian, Ubuntu
   sudo dnf install unzip fontconfig dejavu-sans-fonts          # Fedora, RHEL family
   ```

2. **Get PIE.** It is a single file. These commands put it in `/usr/local/bin`:

   ```sh
   curl -fL -o /tmp/pie.phar https://github.com/php/pie/releases/latest/download/pie.phar
   sudo mv /tmp/pie.phar /usr/local/bin/pie
   sudo chmod +x /usr/local/bin/pie
   ```

3. **Install the extension.**

   ```sh
   pie install oblakhost/ext-plutobook
   ```

   PIE installs for the `php` command on your `PATH`; for another PHP, add
   `--with-php-config=/usr/bin/php-config8.4`. It may ask for your password,
   because PHP's folders usually belong to root. If it says build tools are
   missing and offers to install them, you can answer `N`: they are only needed
   to compile, and the ready-made build is already compiled.

4. **Restart PHP-FPM or your web server**, then
   [check that it works](#check-that-it-works).

On a shared IP address or in CI, PIE can run into GitHub's limit of 60 anonymous
requests an hour.
[Give it a GitHub token](https://php.plutobook.dev/install#any-platform-pie) to
avoid that.

</details>

<details>
<summary><b>Debian and Ubuntu</b>: deb package</summary>
<br>

For Debian 12 and 13 and Ubuntu 22.04 and 24.04, with PHP from your distribution
or from Ondřej Surý's repository. Each package is for one PHP version, such as
`php8.4-plutobook` for PHP 8.4. It installs the fonts if they are missing and turns
the extension on for the CLI, PHP-FPM and Apache.

```sh
php=$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')   # such as 8.4
arch=$(dpkg --print-architecture)                                 # amd64 or arm64
version=$(basename "$(curl -fsSLo /dev/null -w '%{url_effective}' https://github.com/oblakhost/php-plutobook/releases/latest)")
curl -fLO "https://github.com/oblakhost/php-plutobook/releases/download/$version/php$php-plutobook_$version-1_$arch.deb"
sudo apt install "./php$php-plutobook_$version-1_$arch.deb"
sudo systemctl restart "php$php-fpm"   # if you use PHP-FPM
```

More in the [Debian and Ubuntu guide](https://php.plutobook.dev/install/debian-ubuntu).

</details>

<details>
<summary><b>RHEL, AlmaLinux, Rocky Linux and CloudLinux</b>: rpm package</summary>
<br>

For versions 8, 9 and 10, with PHP from AppStream or Remi's repository. On version
8, use the rpm rather than PIE: the system's libcurl is too old for downloading
remote images and fonts, and the rpm brings its own.

```sh
el=$(rpm -E %rhel)                                             # 8, 9 or 10
php=$(php -r 'echo PHP_MAJOR_VERSION, PHP_MINOR_VERSION;')     # such as 84
arch=$(uname -m)                                               # x86_64 or aarch64
version=$(basename "$(curl -fsSLo /dev/null -w '%{url_effective}' https://github.com/oblakhost/php-plutobook/releases/latest)")
rpm=php-plutobook-$version-1.php$php.el$el.$arch.rpm
curl -fLO "https://github.com/oblakhost/php-plutobook/releases/download/$version/$rpm"
sudo rpm --import "https://github.com/oblakhost/php-plutobook/releases/download/$version/php-plutobook-signing-key.asc"
rpm -K "$rpm"   # reports "digests signatures OK"
sudo dnf install "./$rpm"
sudo systemctl restart php-fpm
```

More in the [RHEL family guide](https://php.plutobook.dev/install/rhel).

</details>

<details>
<summary><b>cPanel</b>: EasyApache 4 package</summary>
<br>

cPanel's PHP versions (`ea-php82` to `ea-php86`) live in `/opt/cpanel`, out of
reach of the deb and rpm packages above, so they get their own:
`oblak-ea-phpNN-plutobook`. Install one for each `ea-php` version your server runs.
On AlmaLinux, Rocky Linux and CloudLinux:

```sh
php=84   # ea-php version: 82, 83, 84, 85 or 86
el=$(rpm -E %rhel)
version=$(basename "$(curl -fsSLo /dev/null -w '%{url_effective}' https://github.com/oblakhost/php-plutobook/releases/latest)")
rpm=oblak-ea-php$php-plutobook-$version-1.el$el.x86_64.rpm
curl -fLO "https://github.com/oblakhost/php-plutobook/releases/download/$version/$rpm"
sudo rpm --import "https://github.com/oblakhost/php-plutobook/releases/download/$version/php-plutobook-signing-key.asc"
rpm -K "$rpm"   # reports "digests signatures OK"
sudo dnf install "./$rpm"
```

The [cPanel guide](https://php.plutobook.dev/install/cpanel) has the Ubuntu
commands and explains what the package does for you, such as restarting PHP.

</details>

<details>
<summary><b>Docker</b>: official <code>php</code> images</summary>
<br>

Add the extension to your image with PIE. The images come without fonts, which
PlutoBook needs to draw text, and without `unzip`, which PIE needs to unpack the
ready-made build:

```dockerfile
FROM php:8.5-fpm

# PIE and unzip are only needed while building. PlutoBook draws text with the
# system's fonts, so the fonts stay in the image.
RUN --mount=type=bind,from=ghcr.io/php/pie:bin,source=/pie,target=/usr/local/bin/pie \
    export DEBIAN_FRONTEND=noninteractive; \
    set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends unzip fontconfig-config fonts-dejavu-core; \
    pie install --no-cache oblakhost/ext-plutobook; \
    apt-get purge -y --auto-remove unzip; \
    rm -rf /var/lib/apt/lists/*
```

PIE runs from its own image only during the build, so neither PIE nor `unzip` ends
up in your image. It may print `You may need to run: apt-get install ... libtool`,
which you can ignore: the ready-made build doesn't need compiling.

Pick a non-thread-safe image. For PHP 8.2 to 8.5 that's every Debian-based image
except the `-zts` ones, such as `php:8.5-cli`, `php:8.5-fpm` or `php:8.5-apache`.
For PHP 8.6 it's only `php:8.6-nts`, which has the CLI but not PHP-FPM or Apache.
The Alpine images use musl, so PIE compiles the extension there; see
**Alpine** below.

</details>

<details>
<summary><b>Windows</b>: PIE</summary>
<br>

For 64-bit PHP 8.2 to 8.6, thread-safe or not.

1. Download [`pie.phar`](https://github.com/php/pie/releases/latest/download/pie.phar).
2. In a terminal, run it with the PHP you want to install for:

   ```powershell
   php pie.phar install oblakhost/ext-plutobook
   ```

   To install for a different PHP, add `--with-php-path=C:\php-8.4\php.exe`.
3. Restart your web server, then [check that it works](#check-that-it-works).

The extension brings its own fonts (DejaVu), so text works without any setup. The
[Windows guide](https://php.plutobook.dev/install/windows) explains how to use other
fonts and which files go where.

</details>

<details>
<summary><b>Composer projects</b>: let Composer check, let PIE install</summary>
<br>

Once the extension is installed, add it to your project's requirements:

```sh
composer require 'ext-plutobook:*'
```

Composer then refuses to install your project on a server that doesn't have the
extension, so you find out during deployment instead of when the first PDF fails.

On a new server or in CI, run `pie install` in your project folder (where
`composer.json` and `composer.lock` are). PIE reads what your project requires and
installs the extensions that are missing. It asks which package to use for each
one; to answer in advance, for example in a script, use:

```sh
pie install --select plutobook=oblakhost/ext-plutobook
```

</details>

<details>
<summary><b>Alpine</b>: compile from source</summary>
<br>

The ready-made Linux builds need glibc. On Alpine, which uses musl,
`pie install oblakhost/ext-plutobook` compiles the extension instead. That needs
the PlutoBook 0.21.0 library, libcurl and the usual build tools installed first.
[Building from source](https://php.plutobook.dev/install/from-source) lists what
to install.

</details>

### Check that it works

```sh
php --ri plutobook
php -r '$d = new PlutoBook\Document(); $d->loadHtml("<h1>It works</h1>"); $d->writeToFile("hello.pdf");'
```

The first command prints the extension's version and settings. The second writes
`hello.pdf` to the current folder. If either fails, see
[Troubleshooting](https://php.plutobook.dev/install/troubleshooting). The
[installation guide](https://php.plutobook.dev/install) also covers how to verify
downloads and what the ready-made builds contain.

## Usage

The whole API is one class and one exception:

```php
namespace PlutoBook;

final class Document
{
    public function __construct(string $pageSize = 'A4', string $orientation = 'portrait', string $margins = '15mm');
    public function loadHtml(string $html, ?string $baseUrl = null, string $css = '', ?string $documentRoot = null, array $allowedHosts = []): void;
    public function toPdf(): string;
    public function writeToFile(string $path): void;
    public function writeToStream($stream): void;  // an open, writable PHP stream
    /** @return list<array{url: string, reason: string, detail: string}> */
    public function getResourceErrors(): array;
}

class Exception extends \RuntimeException {}
```

### Page size and margins

```php
$document = new PlutoBook\Document(
    pageSize: 'Letter',        // A3, A4 (default), A5, B4, B5, Letter, Legal or Ledger
    orientation: 'landscape',  // portrait (default) or landscape
    margins: '20mm 15mm',      // like CSS margin: 1 to 4 lengths, default 15mm
);
```

Margins take lengths in `pt`, `mm`, `cm`, `in`, `px` or `pc`, and `0` works
without a unit. An `@page` rule in your CSS can change all of these. PlutoBook uses
the size and margins of the first page for the whole document.

### HTML and CSS

`loadHtml()` takes UTF-8 HTML and, optionally, extra CSS. Calling it again
replaces the content. PlutoBook's HTML parser copes with ordinary imperfect markup.

```php
$document->loadHtml($html, css: <<<'CSS'
    @page {
        @bottom-center { content: "Page " counter(page); }
    }
    h1 { break-before: page; }
    CSS);
```

The CSS you pass this way beats the document's own `<style>` tags, linked
stylesheets and `style` attributes, however specific their selectors are. The one
exception is the document's `!important` rules, which still beat yours unless you
mark yours `!important` too. This is PlutoBook's behavior, and browsers treat user
stylesheets differently.

### Saving the PDF

```php
$pdf = $document->toPdf();               // as a string
$document->writeToFile('/tmp/out.pdf');  // to a file, replacing it
$document->writeToStream($stream);       // to an open PHP stream
```

`writeToStream()` starts at the stream's current position and leaves the stream
open. Flush or close it yourself, and don't use it elsewhere until the call
returns.

Open files in binary mode. A file opened with `t` in its mode, such as `wt`, is
refused, because Windows would change the line endings inside the PDF.

Write filters, added with `stream_filter_append()` or a `php://filter` URL, hide
failed writes. PHP only reports what the first filter took in, and when the stream
behind the filter refuses data, PHP drops it without an error. A filter can also
hold back its last bytes until you close the stream. When you need to know the
whole PDF arrived, write to a stream without filters, which throws when data is
refused, or change the PDF yourself and check what `fwrite()` returns:

```php
$data = base64_encode($document->toPdf());
if (fwrite($stream, $data) !== strlen($data)) {
    throw new RuntimeException('The PDF was not written completely');
}
```

If rendering fails halfway, the file or stream can hold a partial PDF. To never
serve a broken file, write to a temporary file in the same folder and `rename()`
it when the write succeeds.

### Images, stylesheets and fonts

By default a document can only use resources embedded as `data:` URLs. To use
files from disk, tell `loadHtml()` which folder they are in, as an absolute
`file:///` URL that ends with `/`.

For relative paths such as `logo.svg` or `css/print.css`, pass the folder as
`baseUrl`. Percent-encode each part of the path:

```php
$assets = realpath(__DIR__ . '/assets');
if ($assets === false) {
    throw new RuntimeException('Missing invoice assets directory');
}
$baseUrl = 'file://' . implode('/', array_map('rawurlencode', explode('/', $assets))) . '/';
$document->loadHtml('<img src="logo.svg"><p>Statement</p>', baseUrl: $baseUrl);
```

Templates written for a website often use paths that start with `/`, such as
`/assets/logo.svg`. For those, pass the site's public folder as `documentRoot`. It
then acts as `/`, the way it does on a web server. `baseUrl` becomes optional: it
must be a folder inside the document root and sets where relative paths start.

```php
$document->loadHtml(
    '<img src="/assets/logo.svg"><img src="stamp.png">',
    baseUrl: 'file:///srv/shop/public/invoices/',  // stamp.png -> public/invoices/stamp.png
    documentRoot: 'file:///srv/shop/public/',      // /assets/… -> public/assets/…
);
```

With a document root, every `file:` URL stays inside it, even
`file:///srv/shop/…`, and `..` can't climb out. The same template renders the same
way from your local files as from the live site.

On Windows, use a drive URL such as `file:///C:/invoices/assets/`.

PlutoBook also uses the fonts installed on the system, through Fontconfig.

### Images and fonts from the web

Nothing is downloaded unless you list the hosts a document may contact:

```php
$document->loadHtml(
    $html,
    baseUrl: 'https://shop.example/invoices/42/',
    allowedHosts: ['shop.example', 'fonts.gstatic.com', '*.cdn.example'],
);
```

An entry is a host name, a `*.example.com` pattern for its subdomains (not
`example.com` itself), a bracketed IPv6 address such as `[2001:db8::1]`, or `*`
for any host. Write international domain names in their ASCII (punycode) form.

A web `baseUrl` resolves relative paths the way a browser does and gives no access
to local files, so it can't be combined with `documentRoot`. You can still use
`allowedHosts` with a local `baseUrl` or `documentRoot` for absolute `https://`
links. The extension downloads with libcurl directly and doesn't need PHP's `curl`
extension. [Security](#security) lists what it refuses to fetch.

A stylesheet or SVG that redirects keeps the address you linked. PlutoBook looks
up its relative links, such as `url(fonts/face.ttf)` or `@import`, next to that
address, not next to the one it redirected to. Link to the final address, or use
absolute URLs inside files that get redirected.

### Missing images and fonts

If an image, stylesheet or font can't be loaded, it is left out and the rest of
the page still renders. `getResourceErrors()` tells you which ones couldn't be
read or downloaded:

```php
$document->writeToFile('invoice.pdf');

foreach ($document->getResourceErrors() as $error) {
    // ['url' => 'https://cdn.example/logo.png', 'reason' => 'http-error', 'detail' => 'HTTP 404']
    error_log("{$error['url']}: {$error['reason']} ({$error['detail']})");
}
```

Check the list after rendering, because fonts and background images load while
the PDF is written. It covers the latest `loadHtml()` and any rendering since,
with each resource listed once. To treat missing files as an error, throw when
the list isn't empty. With a document root, URLs are reported as the document sees
them, for example `file:///assets/missing.png` rather than the path on the server.

The list can't see inside the files it reads. A damaged image, a file that isn't
really an image, broken SVG or a font PlutoBook can't read is left out of the PDF
too, with only a `WARNING: Unable to load image …` line on stderr. So an empty
list means every file was found and read, not that every one made it into the
PDF. If images come from uploads or other places you don't control, check them
when you accept them, for example with `getimagesize()`.

<details>
<summary>All reasons</summary>

| Reason | Meaning |
| --- | --- |
| `network-disabled` | An `http:` or `https:` URL in a document without `allowedHosts`. |
| `unsupported-scheme` | Any other non-`file:` URL. |
| `no-base-url` | A local file without a `baseUrl` or `documentRoot`. |
| `invalid-url` | A malformed URL, such as a `file:` URL with an encoded NUL byte. |
| `missing` | The file does not exist. |
| `open-basedir` | PHP's `open_basedir` blocks the file. |
| `outside-base` | The file is outside the `documentRoot`, or outside the `baseUrl` folder when there is no document root. |
| `verification-failed` | A folder or the file changed between the checks and the read. |
| `not-regular-file` | A folder, FIFO, socket or device. |
| `empty` | A zero-byte file or response. |
| `too-large` | The file or response is larger than `plutobook.max_asset_size`, or would take the document past `plutobook.max_total_asset_size`. |
| `permission-denied` | PHP can't read the file. |
| `read-error` | Reading the file, or handing it to PlutoBook, failed, for example because another program on Windows holds the file without sharing it. Changed in 1.3.1: such a file was `verification-failed` before. |
| `host-not-allowed` | The host, or a redirect's host, isn't in `allowedHosts`. |
| `blocked-address` | The host resolved to an internal address, and no other address of the host connected. Changed in 1.3.1. |
| `http-error` | The final response status isn't 2xx. |
| `redirect-error` | Too many redirects, a redirect from https to http, or a redirect to a malformed URL or to any scheme other than http and https, such as `file:` or `javascript:`. Changed in 1.3.1: those schemes were `invalid-url` before. |
| `tls-error` | The TLS handshake or certificate check failed. |
| `timeout` | The download took longer than `plutobook.http_timeout`, the document used up `plutobook.http_document_timeout`, or PHP's time limit passed. |
| `network-error` | DNS, connection and other transfer failures, or a libcurl older than 7.68.0. |
| `no-fonts` | No fonts are installed, so text is missing unless a web font covers it. The `url` is empty. Added in 1.3.1. |

</details>

PlutoBook also prints a `WARNING:` line to stderr for each skipped resource, such as
`WARNING: Asset skipped, outside the asset directory: file:///…`. The extension
can't turn this off.

### Errors

- Invalid arguments, such as an unknown page size, throw `ValueError` or `TypeError`.
- Rendering and writing failures throw `PlutoBook\Exception`, a
  `RuntimeException`. Its message says what went wrong when that is known, for
  example `Unable to write the PDF output: the destination stream did not accept the data`.
- Exceptions thrown by a PHP stream wrapper reach your code unchanged.
- Documents can't be cloned or serialized.

### Time limits

Rendering counts toward `max_execution_time`. PHP can't stop native code midway,
so the extension checks the limit each time PlutoBook loads a resource or writes
part of the PDF. Once the limit has passed, rendering stops with PHP's usual
`Maximum execution time` error, and shutdown functions still run.

The layout step before the first page is written can't be stopped this way. If it
runs past the limit plus `hard_timeout`, PHP ends the process. For very large
documents, raise the limit with `set_time_limit()` or render them in a queue worker.

## Configuration

All settings can go in `php.ini`. The last one can't be changed with `ini_set()`;
it belongs in `php.ini`, `.user.ini` or an FPM pool.

| Setting | Default | What it does |
| --- | --- | --- |
| `plutobook.max_asset_size` | `32M` | Largest single file or download, after decompression. |
| `plutobook.max_total_asset_size` | `128M` | Most bytes one document may load in total. |
| `plutobook.http_timeout` | `10` | Seconds per download, redirects included (1–3600). |
| `plutobook.http_document_timeout` | `30` | Seconds of network time per document (up to 86400). |
| `plutobook.http_max_redirects` | `5` | Redirects followed per download (0–20). |
| `plutobook.http_ca_file` | empty | CA bundle to trust instead of libcurl's default. |
| `plutobook.allow_private_addresses` | `Off` | Allow downloads from internal addresses. |

- **Sizes** accept `K`, `M` and `G`, and `0` removes the limit.
  `plutobook.max_asset_size` can be at most 2147483647 bytes, PlutoBook's own
  limit, so `2G` is one byte too many.
- **Invalid values** raise a warning and keep the previous setting.
- **Downloaded and loaded files** use memory outside `memory_limit`, which is why
  the size limits exist. Each `loadHtml()` starts a new total. Files that would go
  over it are skipped as `too-large` with the detail
  `plutobook.max_total_asset_size reached`.
- **Network time** is real time, which `max_execution_time` doesn't count on Linux.
  The document's budget starts at `loadHtml()` and includes fonts and images
  fetched while rendering. `0` turns it off. When it runs out, the remaining
  downloads are skipped as `timeout` with the detail
  `plutobook.http_document_timeout reached`.
- **DNS lookups** count toward both timeouts only when libcurl can look up names
  in the background, as most libcurl builds can. `php --ri plutobook` shows
  `DNS lookups => bounded by the download timeouts` when it can. Otherwise a slow
  DNS server can hold a download past its timeout, and the `timeout` error's
  detail says how long the lookup took.
- **Changes** made with `ini_set()` apply to every later load, including the ones
  that happen while rendering.

## Security

Templates often contain user data, so the extension is strict by default.

**Local files**

- Files are only read from the `baseUrl` or `documentRoot` folder and its
  subfolders, and PHP's `open_basedir` is respected.
- On Linux, symlinks within the folder work, and symlinks leading out of it are
  refused. A path swapped for a symlink after the checks is refused too. None of
  this needs `/proc`, so it works in an FPM `chroot`.
- On Windows, the folder is pinned while in use, and junctions, symlinks, UNC
  paths, device names and alternate data streams are refused.
- Devices, FIFOs and sockets are never read. On Linux with `/proc` mounted, a file
  swapped for one after the checks isn't even opened. Without `/proc`, such as in an
  FPM `chroot`, it can be opened for a moment, without waiting on it, and is then
  closed unread.

**Downloads**

- Only `http` and `https` are used, and only for hosts in `allowedHosts`.
- Every redirect is checked against `allowedHosts`. Redirects from https to http,
  or to other schemes, are refused.
- TLS 1.2 or newer is required, and certificates and host names are always verified.
- Proxy variables such as `http_proxy` are ignored, and no cookies are kept. Each
  document reuses its own connections.
- Internal addresses are refused: loopback, private networks (10/8, 172.16/12,
  192.168/16, 100.64/10, fc00::/7), link-local addresses (169.254/16, including
  cloud metadata, and fe80::/10), multicast, reserved and unspecified addresses.
  The check uses the address actually connected to, so DNS tricks don't get
  around it. An administrator can allow them with `plutobook.allow_private_addresses`.

## Limitations

- **No JavaScript and no CSS Grid.** Both are on
  [PlutoBook's roadmap](https://github.com/plutoprint/plutobook/blob/v0.21.0/README.md#roadmap).
- **One page size per document.** Only the first page's size and margins are used,
  and `@page :first` is the only page selector that works reliably.
- **Copying and searching text.** Ligatures, tabular figures and localized letters
  stay copyable and searchable in the ready-made builds. A build against
  unpatched PlutoBook 0.21.0 loses their text; see
  [Limitations](https://php.plutobook.dev/limitations#copying-and-searching-text)
  for that and a few reader quirks.
- **Memory with older system libraries.** Cairo 1.18.6 and older leak memory on
  every render ([Cairo #1000](https://gitlab.freedesktop.org/cairo/cairo/-/issues/1000)),
  about 19 KiB per invoice. PlutoBook 0.21.0's own copy of Cairo and the ready-made
  Linux and Windows builds have the fix. If you built PlutoBook against your
  system's Cairo, restart FPM workers regularly with `pm.max_requests`.

## Contributing

[CONTRIBUTING.md](CONTRIBUTING.md) covers building from a checkout, the tests, the
binary and package builds, and the release process.

## License

The extension is licensed under Apache-2.0. PlutoBook, which it links to, is
licensed under MPL-2.0. See [LICENSE](LICENSE) and
[THIRD_PARTY.md](THIRD_PARTY.md).
