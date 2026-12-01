# Debian and Ubuntu

Packages are available for Debian 12 and 13 and Ubuntu 22.04 and 24.04, with PHP
from the distribution or from Ondřej Surý's repository. The packages are named
`phpX.Y-plutobook`, and each works only with the PHP version in its name, such as
`php8.4-plutobook` for PHP 8.4. The commands below
always download the latest release. On a cPanel server running Ubuntu, use the
[cPanel packages](cpanel.md) instead.

1. Download and install the package for your PHP version:

   ```sh
   php=$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')
   arch=$(dpkg --print-architecture)
   version=$(basename "$(curl -fsSLo /dev/null -w '%{url_effective}' https://github.com/oblakhost/php-plutobook/releases/latest)")
   curl -fLO "https://github.com/oblakhost/php-plutobook/releases/download/$version/php$php-plutobook_$version-1_$arch.deb"
   sudo apt install "./php$php-plutobook_$version-1_$arch.deb"
   ```

   The first lines read your PHP version, such as `8.4`, and your architecture,
   `amd64` or `arm64`. The third finds the latest release. If PHP's command line
   isn't installed, set `php=8.4` yourself.

   The package turns the extension on for that PHP's CLI, FPM and Apache module
   with `phpenmod`, and installs the system font configuration and the DejaVu
   fonts if they are missing.

2. Restart PHP-FPM if you use it, and check:

   ```sh
   sudo systemctl restart "php$php-fpm"
   php --ri plutobook
   ```

## A newer PHP than your distribution has

If your distribution doesn't have the PHP version you want (Ubuntu 22.04 ships PHP
8.1, for example), install PHP from [Surý's repository](https://deb.sury.org/) on
Debian or from his [PPA](https://launchpad.net/~ondrej/+archive/ubuntu/php) on
Ubuntu first:

```sh
sudo add-apt-repository ppa:ondrej/php   # Ubuntu
```

## Docker

The official `php` Docker images build their own PHP, so the deb packages don't
install there. Add the extension to your image with PIE instead. The images come
without fonts, which PlutoBook needs to draw text, and without `unzip`, which PIE
needs to unpack the ready-made build:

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

PIE runs from its own image only during the build, as
[PIE's Docker instructions](https://github.com/php/pie/blob/HEAD/docs/usage.md#docker-installation)
describe, so neither PIE nor `unzip` ends up in your image. Without fonts, text
is missing from the PDF, and `loadHtml()` shows a warning (added in 1.3.1); see
[Text is missing](troubleshooting.md#text-is-missing).

Pick a non-thread-safe image. For PHP 8.2 to 8.5 that's every Debian-based
image except the `-zts` ones, such as `php:8.5-cli`, `php:8.5-fpm` or
`php:8.5-apache`. For PHP 8.6
it's only `php:8.6-nts`, which has the CLI but not PHP-FPM or Apache: the other
8.6 images are thread-safe, which the Linux builds don't support yet. There,
`pie install` stops with "Thread-safe (ZTS) PHP is not supported on Linux yet".
`php -i | grep 'Thread Safety'` shows `disabled` on a supported image.

To try the extension without writing a Dockerfile, see
[Try it](../index.md#try-it).

The Alpine variants of the images use musl, so PIE compiles the extension there;
see [Building from source](from-source.md).

## Installed files

| File | Purpose |
| --- | --- |
| `/usr/lib/php/API/plutobook.so` | The extension, where `API` is PHP's API version, such as `20240924` |
| `/etc/php/8.4/mods-available/plutobook.ini` | Loads the extension |

The package depends on that PHP API version (`phpapi-API`, such as
`phpapi-20240924` for PHP 8.4), which is why it installs only next to the PHP it
was built for. To remove it, run `sudo apt remove php8.4-plutobook`, with your PHP
version in place of `8.4`.
