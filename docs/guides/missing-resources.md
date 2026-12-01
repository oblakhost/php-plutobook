# Missing images and fonts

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
the PDF is written. Each `loadHtml()` clears the list, and rendering adds to it.
Each resource appears once. To treat missing files as an error, throw when the
list isn't empty. With a document root, URLs are reported as the document sees
them, for example `file:///assets/missing.png` rather than the path on the server.

`reason` is a stable code you can match on, and `detail` is a human-readable
explanation. [Resource errors](../reference/resource-errors.md) lists every
reason.

When the system has no fonts at all, the list holds a `no-fonts` entry with an
empty `url` after every load, and the first load in each PHP process also shows a
warning. See [Text is missing](../install/troubleshooting.md#text-is-missing).
Added in 1.3.1.

## What the list doesn't cover

The list covers files the extension couldn't find, read or download. It can't see
what happens once PlutoBook has the bytes. These are left out of the PDF without
an entry:

- an image PlutoBook can't decode: a damaged file, a file that isn't really an
  image, or broken SVG
- a web font PlutoBook can't read
- an image in a `data:` URL that can't be decoded
- CSS rules with mistakes in them, which are skipped quietly, as in a browser

So an empty list means every file was found and read, not that every one made it
into the PDF. For example, a `logo.png` that is really a text file gives a PDF
without the logo and an empty list. If images come from uploads or other places
you don't control, check them when you accept them, for example with
`getimagesize()`. While you work on a template, keep an eye on stderr.

## Warnings on stderr

PlutoBook prints a `WARNING:` line to stderr for each resource it leaves out:

- `WARNING: Asset skipped, outside the asset directory: file:///…` for one the
  extension couldn't get. These are in `getResourceErrors()` too.
- `WARNING: Unable to load image 'file:///…/logo.png': image decode error: unknown image type`
  or `WARNING: Unable to load font …` for one PlutoBook got but couldn't use.
  Only stderr shows these.

The extension can't turn these lines off. Under PHP-FPM, they only reach the log
when the pool has `catch_workers_output = yes`.
