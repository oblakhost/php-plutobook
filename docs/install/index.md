# Installation

```sh
pie install oblakhost/ext-plutobook
```

PlutoBook for PHP is a PHP extension. You install it once on each server or
container, and then every PHP app there can use it. [PIE](https://github.com/php/pie)
is the PHP Foundation's installer for extensions, the successor to PECL;
[Any platform: PIE](#any-platform-pie) shows how to get it. Every
[release](https://github.com/oblakhost/php-plutobook/releases/latest) also has deb
and rpm packages if you'd rather use your system's package manager.

**Why not `composer require`?** Composer installs PHP code into your project's
`vendor` folder. An extension is compiled code that PHP loads when it starts, so it
has to be installed into PHP itself, and Composer can't do that. PIE is Composer
for extensions: it is built on Composer, uses the same Packagist package, and can
install the extensions your project's `composer.json` asks for; see
[Composer projects](#composer-projects).

## Pick your platform

Every platform supports PHP 8.2 to 8.6, in any patch release: the build for PHP 8.3
loads on 8.3.0 as well as on the newest 8.3. Linux builds cover x86_64 and arm64
(aarch64), and Windows builds cover x64.

Releases up to 1.2.0 need at least PHP 8.2.35, 8.3.36, 8.4.27 or 8.5.12; see
[Troubleshooting](troubleshooting.md#undefined-symbol-smart_str_ferealloc).

| Platform | Versions | PHP from | Use |
| --- | --- | --- | --- |
| ![](../assets/icons/debian.svg) Debian | 12, 13 | Debian or Surý's repository | [deb package](debian-ubuntu.md) or [PIE](#any-platform-pie) |
| ![](../assets/icons/ubuntu.svg) Ubuntu | 22.04, 24.04 | Ubuntu or Surý's PPA | [deb package](debian-ubuntu.md) or [PIE](#any-platform-pie) |
| ![](../assets/icons/redhat.svg) RHEL, AlmaLinux, Rocky Linux, CloudLinux | 8, 9, 10 | AppStream or Remi's repository | [rpm package](rhel.md), or [PIE](#any-platform-pie) on 9 and 10 |
| ![](../assets/icons/cpanel.svg) cPanel (EasyApache 4) | EL 8, 9, 10; Ubuntu 22.04, 24.04 | `ea-php82` to `ea-php86` | [oblak-ea package](cpanel.md) |
| ![](../assets/icons/docker.svg) Official `php` Docker images | 8.2 to 8.5, and `8.6-nts` | built into the image | [PIE, plus fonts](debian-ubuntu.md#docker) |
| ![](../assets/icons/linux.svg) Other Linux | glibc 2.28 and libcurl 7.68.0 or newer | any, non-thread-safe | [PIE](other-linux.md) |
| ![](../assets/icons/alpinelinux.svg) Alpine | | | [PIE, compiling from source](from-source.md) |
| ![](../assets/icons/windows.svg) Windows | x64 | thread-safe or not | [PIE](windows.md) |

macOS isn't supported; develop in a Linux container instead. On Linux,
thread-safe PHP, such as FrankenPHP or the PHP 8.6 Docker images other than
`8.6-nts`, isn't supported yet.

## Any platform: PIE

[PIE](https://github.com/php/pie) installs extensions for the PHP it runs with. On
Linux:

1. Install `unzip`, which PIE uses to unpack its downloads, and fonts, which
   PlutoBook needs to draw text ([other distributions](other-linux.md#fonts)):

   ```sh
   sudo apt install unzip fontconfig-config fonts-dejavu-core   # Debian, Ubuntu
   sudo dnf install unzip fontconfig dejavu-sans-fonts          # Fedora, RHEL family
   ```

2. Get PIE. It is a single file; these commands put it in `/usr/local/bin`:

   ```sh
   curl -fL -o /tmp/pie.phar https://github.com/php/pie/releases/latest/download/pie.phar
   sudo mv /tmp/pie.phar /usr/local/bin/pie
   sudo chmod +x /usr/local/bin/pie
   ```

   PIE's [usage guide](https://github.com/php/pie/blob/HEAD/docs/usage.md#installing-pie)
   also has packages for Fedora and Homebrew, standalone executables, and how to
   verify the download.

3. Install the extension, then restart PHP-FPM or your web server:

   ```sh
   pie install oblakhost/ext-plutobook
   php --ri plutobook
   ```

   PIE may ask for your password, because PHP's folders usually belong to root.
   If it says build tools are missing and offers to install them, you can answer
   `N`: they are only needed to compile, and the ready-made build is already
   compiled.

On Windows, download `pie.phar` and run `php pie.phar install
oblakhost/ext-plutobook`; see [Windows](windows.md). In Docker, see
[Docker](debian-ubuntu.md#docker).

PIE downloads a ready-made build for Linux (x86_64 or arm64, glibc 2.28 or newer,
non-thread-safe PHP) and for Windows x64. With musl, or when you pass configure
options, it compiles the extension from the release's source archive. With
thread-safe PHP on Linux, that compile stops with an error, because the Linux
builds don't support thread safety yet.
[Building from source](from-source.md) lists what that needs.

The ready-made builds carry their own copies of PlutoBook and its libraries, so
they don't clash with the ones gd, imagick or intl load. On Linux they use the
system's libcurl, which must be 7.68.0 or newer for remote files to load.

If `php --ri plutobook` says the extension isn't loaded, add `extension=plutobook`
to your `php.ini`. Restart PHP-FPM or your web server afterwards.

PIE finds and downloads the release files through GitHub's API, about two requests
per install. GitHub allows 60 anonymous requests an hour per IP address, so on a
shared address or in CI, give PIE a GitHub token through Composer's
authentication, for example
`COMPOSER_AUTH='{"github-oauth":{"github.com":"TOKEN"}}'`. PIE doesn't read
`GITHUB_TOKEN`.

## Composer projects

Once the extension is installed, add it to your project's requirements:

```sh
composer require 'ext-plutobook:*'
```

Composer then refuses to install your project on a server that doesn't have the
extension, so you find out during deployment instead of when the first PDF fails.

On a new server or in CI, run `pie install` with no package name in your project
folder, where `composer.json` and `composer.lock` are. PIE reads what the project
requires and installs the extensions that are missing. It asks which package to
use for each one; to answer in advance, for example in a script, use:

```sh
pie install --select plutobook=oblakhost/ext-plutobook
```

## Check that it works

```sh
php --ri plutobook
php -r '$d = new PlutoBook\Document(); $d->loadHtml("<h1>It works</h1>"); $d->writeToFile("hello.pdf");'
```

The first command prints the extension's version and settings. The second writes
`hello.pdf` to the current folder. If either fails, see
[Troubleshooting](troubleshooting.md).

## Running under PHP-FPM

- Restart PHP-FPM after installing. The CLI and FPM can read different `php.ini`
  files; see [Troubleshooting](troubleshooting.md#php-fpm-doesnt-see-the-extension).
- Each worker scans the installed fonts on its first PDF unless the PHP user can
  write a font cache; see
  [Troubleshooting](troubleshooting.md#the-first-pdf-in-each-php-process-is-slow).
- PlutoBook writes a `WARNING:` line to stderr for each file it skips. FPM only
  keeps those lines when the pool has `catch_workers_output = yes`.
- Rendering counts toward `max_execution_time`, and FPM's
  `request_terminate_timeout` still applies. See
  [Errors and time limits](../guides/errors-and-time-limits.md).
- If you compiled against unpatched system libraries, set `pm.max_requests` so
  workers restart regularly; see [Limitations](../limitations.md). The same goes
  for long-running queue workers.

## Tested combinations

Every release's packages are installed, used to render a page and removed again in
clean containers for these combinations, on both x86_64 and arm64. Packages exist
for every PHP version from 8.2 to 8.6 on each system and architecture.

| System | PHP | PHP from |
| --- | --- | --- |
| ![](../assets/icons/debian.svg) Debian 12 | 8.2 | Debian |
| ![](../assets/icons/debian.svg) Debian 13 | 8.4 | Debian |
| ![](../assets/icons/debian.svg) Debian 13 | 8.5, 8.6 | Surý's repository |
| ![](../assets/icons/ubuntu.svg) Ubuntu 22.04 | 8.3 | Surý's PPA |
| ![](../assets/icons/ubuntu.svg) Ubuntu 24.04 | 8.3 | Ubuntu |
| ![](../assets/icons/almalinux.svg) AlmaLinux 8 | 8.2 | AppStream |
| ![](../assets/icons/almalinux.svg) AlmaLinux 8 | 8.4 | Remi's repository |
| ![](../assets/icons/almalinux.svg) AlmaLinux 9 | 8.3 | AppStream |
| ![](../assets/icons/almalinux.svg) AlmaLinux 9 | 8.5, 8.6 | Remi's repository |
| ![](../assets/icons/almalinux.svg) AlmaLinux 10 | 8.3 | AppStream |
| ![](../assets/icons/almalinux.svg) AlmaLinux 10 | 8.4 | Remi's repository |

## What the ready-made builds contain

In file names, `VERSION` stands for the release's version number.

**Linux.** One self-contained `plutobook.so` per PHP version and architecture.
PIE's ZIP for PHP 8.4 is
`php_plutobook-VERSION_php8.4-x86_64-linux-glibc-nts.zip`, or
`php_plutobook-VERSION_php8.4-arm64-linux-glibc-nts.zip` on arm64. The module
comes in two variants, which differ in where libcurl comes from:

- **`linux`** runs on glibc 2.28 or newer with the system's libcurl 7.68.0 or
  newer: version 9 and later of the RHEL family, Debian 11 and later, Ubuntu 20.04
  and later. PIE installs it, and the deb packages and the version 9 and 10 rpm
  packages contain it.
- **`el8`** is for AlmaLinux, Rocky Linux and CloudLinux 8, whose libcurl is too
  old; see [Version 8: use the rpm](rhel.md#version-8-use-the-rpm). Only the
  version 8 rpm packages contain it, because PIE can't tell these systems apart
  from other glibc systems.

The module includes PlutoBook, Cairo, pixman, HarfBuzz, FreeType, Fontconfig,
libpng, zlib, Expat, ICU, libjpeg-turbo and libwebp, with fixes for two upstream
memory leaks.
[THIRD_PARTY.md](https://github.com/oblakhost/php-plutobook/blob/master/THIRD_PARTY.md)
lists their licenses. To keep the file small, only the Unicode data PlutoBook needs
is included; text in 25 languages and ten scripts renders the same as with the full
data. From the system, the module needs only glibc, the GCC 8 `libstdc++` and
`libgcc_s`, and libcurl or GnuTLS.

**Windows.** PIE picks the ZIP for your PHP version, thread safety, compiler and
architecture, for example `php_plutobook-VERSION-8.4-nts-vs17-x86_64.zip` for
non-thread-safe PHP 8.4. The extension includes libcurl and zlib, and uses
Windows' own TLS (Schannel) for HTTPS. See [Windows](windows.md).

## Verifying downloads

Every release includes `SHA256SUMS`, signed as `SHA256SUMS.asc`, and the rpm files
are signed too. The signing key is `php-plutobook-signing-key.asc` in each release
and
[`tools/keys/release-signing-key.asc`](https://github.com/oblakhost/php-plutobook/blob/master/tools/keys/release-signing-key.asc)
in the repository. Its fingerprint is
`D80D 92A4 A247 D7F6 BF32 4E1A BFE0 F7EC 429C 222F`.

```sh
gpg --import php-plutobook-signing-key.asc
gpg --verify SHA256SUMS.asc SHA256SUMS
sha256sum --ignore-missing -c SHA256SUMS

sudo rpm --import php-plutobook-signing-key.asc
rpm -K php-plutobook-*.rpm   # reports "digests signatures OK"
```
