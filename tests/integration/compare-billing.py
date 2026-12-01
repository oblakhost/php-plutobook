#!/usr/bin/env python3
"""Compare billing fixture PDFs with their Chromium references, word by word and page by page.

Usage: compare-billing.py OURS.pdf REFERENCE.pdf [OURS.pdf REFERENCE.pdf ...]

Both PDFs must have the same pages, and every word on a page must appear on the same page of
the other PDF, with the same text, within TOLERANCE_MM of where it is there. Words are matched
by position rather than in pdftotext's reading order: side-by-side columns whose lines sit a
fraction of a millimetre apart change that order without anything moving on the page. An
amount with its digits swapped, such as 27,00 for 72,00, a missing or extra word, words that
changed places and text that moved to another page still fail.
"""

import math
import re
import subprocess
import sys
from html import unescape

# PlutoBook draws the fixtures' text up to 0.7 mm from where Chromium does
# (tests/fixtures/invoices/README.md).
TOLERANCE_MM = 1.0
POINTS_PER_MM = 72 / 25.4
PAGE = re.compile(r'<page width="([\d.]+)" height="([\d.]+)">(.*?)</page>', re.S)
WORD = re.compile(r'<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="[\d.]+" yMax="[\d.]+">(.*?)</word>')


def pages(pdf):
    """Each page's size in points and its words as (text, x, y), from the top left corner."""
    xhtml = subprocess.run(["pdftotext", "-bbox", "-enc", "UTF-8", pdf, "-"], check=True,
                           capture_output=True, text=True).stdout
    return [((float(width), float(height)),
             [(unescape(text), float(x), float(y)) for x, y, text in WORD.findall(body)])
            for width, height, body in PAGE.findall(xhtml)]


def unmatched(words, others):
    """The words with no unused word of the same text within the tolerance in others."""
    left = list(others)
    missing = []
    for text, x, y in words:
        near = [(math.dist((x, y), (ox, oy)), i) for i, (other, ox, oy) in enumerate(left)
                if other == text]
        distance, index = min(near, default=(math.inf, -1))
        if distance > TOLERANCE_MM * POINTS_PER_MM:
            missing.append((text, x, y))
        else:
            del left[index]
    return missing


def describe(word):
    text, x, y = word
    return f"{text!r} at {x / POINTS_PER_MM:.1f}, {y / POINTS_PER_MM:.1f} mm"


def compare(ours, reference):
    problems = []
    a, b = pages(ours), pages(reference)
    if len(a) != len(b):
        problems.append(f"{len(a)} pages, the reference has {len(b)}")
    for number, ((size, words), (reference_size, reference_words)) in enumerate(zip(a, b), 1):
        if any(abs(p - q) > 0.5 for p, q in zip(size, reference_size)):
            problems.append(f"page {number} is {size[0]:.1f} x {size[1]:.1f} pt, the reference "
                            f"{reference_size[0]:.1f} x {reference_size[1]:.1f} pt")
        problems += [f"page {number}: reference word {describe(w)} is missing"
                     for w in unmatched(reference_words, words)]
        problems += [f"page {number}: word {describe(w)} isn't in the reference"
                     for w in unmatched(words, reference_words)]
    words = sum(len(page_words) for _, page_words in b)
    return problems, f"{len(b)} page{'s' * (len(b) != 1)}, {words} words"


if len(sys.argv) < 3 or len(sys.argv) % 2 == 0:
    sys.exit(__doc__.split("\n\n")[1])
failed = False
for ours, reference in zip(sys.argv[1::2], sys.argv[2::2]):
    problems, summary = compare(ours, reference)
    if problems:
        failed = True
        print(f"{ours}: differs from {reference} ({len(problems)} problems):", file=sys.stderr)
        for problem in problems[:12]:
            print(f"  {problem}", file=sys.stderr)
    else:
        print(f"{ours}: {summary}, each word within {TOLERANCE_MM} mm of {reference}")
sys.exit(1 if failed else 0)
