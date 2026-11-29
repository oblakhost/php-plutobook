# Font fixtures

`dejavu-sans-bold.woff2` is DejaVu Sans Bold from DejaVu fonts 2.37 (the
`dejavu-fonts-ttf-2.37.tar.bz2` pinned in `tools/sources.sha256`), converted
without changes to WOFF2 with `woff2_compress` from Google's woff2 1.0.2:

```sh
woff2_compress DejaVuSans-Bold.ttf
```

The font keeps its copyright and license notices in its name table. DejaVu's
license is at <https://dejavu-fonts.github.io/License.html>.

`tests/unit/woff2.phpt` uses it as a web font on text set at normal weight, so
"DejaVuSans-Bold" reaches the PDF only if the WOFF2 file was decoded.
