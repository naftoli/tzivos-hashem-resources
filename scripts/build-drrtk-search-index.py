#!/usr/bin/env python3
"""
Build the passage search index for the Der Rebbe Ret Tzu Kinder page.

Reads every Yiddish (`DRRTK vol N - p A-B.pdf`) and English (`TRSTC vol. N, p. A-B.pdf`)
PDF in `public/sichos/` and writes `src/data/drrtkSearchIndex.json`. The page loads
that file on demand, so Vite puts it in its own hashed asset.

    pip install -r scripts/requirements-drrtk-search.txt
    npm run build:drrtk-search

Every PDF page is a spread of two printed pages. What is on a page is told apart by
font, size and position:

  * paragraphs, stories in a frame, and the English "Summary" -> indexed
  * the line with the date of the talk (and, in a few Yiddish sichos, footnote 1) -> origin
  * running heads, page numbers, titles, ornaments, footnotes -> not indexed
  * gray pull quotes -> not indexed: they repeat a sentence of the paragraph beside them

The Yiddish PDFs use "Mirror-*" fonts from before Unicode. A glyph's code is the key
that types that letter on a Hebrew keyboard (`rgsbhe` is קינדער right to left), and
text is stored in the order it is seen on the page, so digits and brackets come out
backwards until they are turned around.
"""

from __future__ import annotations

import argparse
import json
import re
import sys
from collections import Counter
from dataclasses import dataclass, field
from pathlib import Path

import pymupdf

ROOT = Path(__file__).resolve().parents[1]
PDF_DIR = ROOT / "public/sichos"
OUT = ROOT / "src/data/drrtkSearchIndex.json"

YIDDISH_FILE = re.compile(r"^DRRTK vol (\d+) - p (\d+)(?:-(\d+))?\.pdf$")
ENGLISH_FILE = re.compile(r"^TRSTC vol\. (\d+), p\. (\d+)(?:-(\d+))?\.pdf$")

# ---------------------------------------------------------------------------
# Legacy Hebrew font encoding, shared by all the Mirror-* fonts and HebNarkisMedium
# ---------------------------------------------------------------------------

LEGACY = dict(zip("tcdsvuzjyhlfkonibxg;p.mera,", "אבגדהוזחטיךכלםמןנסעףפץצקרשת"))
LEGACY.update(
    {
        "R": "אַ",
        "T": "אָ",
        "P": "פּ",
        "A": "שׂ",
        # Shifted keys are the same letter with a dagesh. They are typing slips in
        # these books (about 100 in 1.8 million letters), so the plain letter is kept.
        "B": "נ",
        "C": "ב",
        "D": "ג",
        "E": "ק",
        "F": "כ",
        "G": "ע",
        "H": "י",
        "I": "ן",
        "J": "ח",
        "K": "ל",
        "L": "ך",
        "M": "צ",
        "N": "מ",
        "O": "ם",
        "S": "ד",
        "U": "ו",
        "V": "ה",
        "X": "ס",
        "Y": "ט",
        "Z": "ז",
        "'": ",",
        "/": ".",
        "Q": ";",
        "W": '"',
        "w": "'",
        "q": "/",
        "_": "–",
        "(": ")",
        ")": "(",
        "[": "]",
        "]": "[",
        "{": "}",
        "}": "{",
        "\0": "",
        "@": "",
    }
)
for _same in ' "-!?:*0123456789':
    LEGACY.setdefault(_same, _same)

MARKS = re.compile(r"[\u0591-\u05bd\u05bf\u05c1\u05c2\u05c4\u05c5\u05c7]")
HEBREW = re.compile(r"[\u0590-\u05ff\ufb1d-\ufb4f]")
LATIN = re.compile(r"[A-Za-z]")


@dataclass
class Glyph:
    text: str
    x0: float
    x1: float
    y: float  # baseline
    font: str
    size: float
    gray: bool = False


@dataclass
class Line:
    text: str
    x0: float
    x1: float
    y: float
    size: float
    kind: str
    fonts: Counter = field(default_factory=Counter)
    cap: str = ""  # "first" for the line a drop cap belongs to, "beside" for the next ones


@dataclass
class Paragraph:
    kind: str  # main, box, summary
    text: str
    page: int
    sheet: int  # 1-based page of the PDF file
    ends_open: bool = False  # the last line runs to the margin
    starts_open: bool = False  # the first line is not indented
    breaks: list = field(default_factory=list)  # [offset, page, sheet]
    origin: str = ""


class Problems:
    def __init__(self) -> None:
        self.unknown: Counter = Counter()
        self.notes: list[str] = []

    def note(self, text: str) -> None:
        self.notes.append(text)


PROBLEMS = Problems()


def font_name(raw: str) -> str:
    return raw.split("+")[-1]


def read_glyphs(page: pymupdf.Page) -> list[Glyph]:
    # A pull quote is about 96pt wide. A box as wide as the page holds a whole passage.
    boxes = [
        d["rect"]
        for d in page.get_drawings()
        if d.get("fill")
        and d["type"] in ("f", "fs")
        and 0.7 < min(d["fill"])
        and max(d["fill"]) < 0.97
        and d["rect"].width < 140
    ]
    out: list[Glyph] = []
    for block in page.get_text("rawdict")["blocks"]:
        for line in block.get("lines", []):
            for span in line["spans"]:
                font = font_name(span["font"])
                legacy = font.startswith("Mirror-") or font == "HebNarkisMedium"
                for char in span["chars"]:
                    c = char["c"]
                    x0, y0, x1, y1 = char["bbox"]
                    if legacy:
                        if c not in LEGACY:
                            PROBLEMS.unknown[(font, c)] += 1
                        c = LEGACY.get(c, "")
                    elif font.startswith("Woodtype"):
                        c = "" if c == " " else "\u2756"
                    if not c:
                        continue
                    # Vowel points and the second half of an "fi" ligature have no width of their own:
                    # keep them on their letter.
                    if out and (MARKS.fullmatch(c) or (c.isalpha() and x1 - x0 < 0.05)):
                        out[-1].text += c
                        continue
                    mid = pymupdf.Point((x0 + x1) / 2, (y0 + y1) / 2)
                    out.append(
                        Glyph(c, x0, x1, char["origin"][1], font, span["size"], any(mid in box for box in boxes))
                    )
    return out


# ---------------------------------------------------------------------------
# Glyphs to lines
# ---------------------------------------------------------------------------


def spaced(glyphs: list[Glyph], rtl: bool) -> list[Glyph]:
    """Glyphs in reading direction, with a space wherever the page has a gap but no space character."""
    glyphs = sorted(glyphs, key=(lambda g: -g.x1) if rtl else (lambda g: g.x0))
    out: list[Glyph] = []
    for g in glyphs:
        if out:
            prev = out[-1]
            gap = prev.x0 - g.x1 if rtl else g.x0 - prev.x1
            if gap > g.size * 0.17 and prev.text != " " and g.text != " ":
                out.append(Glyph(" ", prev.x1, g.x0, g.y, g.font, g.size))
        out.append(g)
    return out


def yiddish_text(glyphs: list[Glyph]) -> str:
    """Right-to-left text. Numbers and Latin words are turned back around."""
    chars = [g.text for g in spaced(glyphs, rtl=True)]
    text = "".join(chars)
    text = re.sub(r"\d+", lambda m: m.group()[::-1], text)
    return re.sub(r"[A-Za-z](?:[A-Za-z ,.'\u2019-]*[A-Za-z])?", lambda m: m.group()[::-1], text)


def english_text(glyphs: list[Glyph]) -> str:
    """Left-to-right text. Runs of Hebrew, with what is between them, are turned back around."""
    items = [g.text for g in spaced(glyphs, rtl=False)]
    out: list[str] = []
    i = 0
    while i < len(items):
        if not HEBREW.search(items[i]):
            out.append(items[i])
            i += 1
            continue
        end = i
        for j in range(i, len(items)):
            if HEBREW.search(items[j]):
                end = j
            elif LATIN.search(items[j]) or items[j] in "—“”":
                break
        run = items[i : end + 1][::-1]
        swap = {"(": ")", ")": "(", "[": "]", "]": "["}
        joined = "".join(swap.get(c, c) for c in run)
        out.append(re.sub(r"\d+", lambda m: m.group()[::-1], joined))
        i = end + 1
    return "".join(out)


def tidy(text: str) -> str:
    text = text.replace("ﬁ", "fi").replace("ﬂ", "fl").replace("\xad", "")
    text = re.sub(r"\s+", " ", text).strip()
    text = re.sub(r"\s+([,.;:!?)\]])", r"\1", text)
    return re.sub(r"([(\[])\s+", r"\1", text)


def make_lines(glyphs: list[Glyph], kind_of, yiddish: bool) -> list[Line]:
    """Rows of one kind of text. A row can hold glyphs of different kinds side by side."""
    rows: list[tuple[float, str, list[Glyph]]] = []
    for g in sorted(glyphs, key=lambda g: g.y):
        kind = kind_of(g)
        if not kind:
            continue
        for row in reversed(rows[-8:]):
            if row[1] == kind and abs(row[0] - g.y) < 4:
                row[2].append(g)
                break
        else:
            rows.append((g.y, kind, [g]))
    # A word in another font is part of its row, not text of its own.
    text_kinds = ("main", "box", "intro", "source")
    for row in rows:
        if row[1] == "source" and yiddish_text(row[2]).lstrip().startswith("("):
            continue
        for other in rows:
            if (
                other is not row
                and row[1] in text_kinds
                and other[1] in text_kinds
                and other[1] != "source"
                and abs(row[0] - other[0]) < 4
                and (len(other[2]) <= len(row[2]) or row[1] == "source")
            ):
                bigger, smaller = (other, row) if row[1] == "source" else (row, other)
                bigger[2].extend(smaller[2])
                smaller[2].clear()
                if row is smaller:
                    break
    lines = []
    for _, kind, row in rows:
        ink = [g for g in row if g.text != " "]
        if not ink:
            continue
        fonts = Counter(g.font for g in ink)
        lines.append(
            Line(
                yiddish_text(row) if yiddish else english_text(row),
                min(g.x0 for g in ink),
                max(g.x1 for g in ink),
                Counter(round(g.y, 1) for g in ink).most_common(1)[0][0],
                Counter(round(g.size, 1) for g in ink).most_common(1)[0][0],
                kind,
                fonts,
            )
        )
    return lines


# ---------------------------------------------------------------------------
# What each glyph is
# ---------------------------------------------------------------------------


def yiddish_kind(g: Glyph) -> str:
    if g.y < 74:
        return "head"
    if g.gray:
        return ""
    if g.font.startswith("Woodtype"):
        return "break"
    if 40 < g.size < 58:
        return "drop"
    if g.font == "Mirror-Outline" or g.size > (20 if "Narkis" in g.font else 16.5):
        return "title"
    if g.font.startswith("Mirror-Frankreel"):
        return "note"
    if g.size < 8.2:
        # Raised footnote numbers in the text.
        return "" if "Miriam" not in g.font else "note"
    if g.font.startswith("Mirror-Miriam"):
        return "source" if g.size > 9.4 else "note"
    if g.font.startswith("Mirror-Hadasah"):
        if g.size < 10.5:
            return ""
        if g.font == "Mirror-HadasahBold":
            return "date" if g.size < 12 else "title"
        return "intro"
    if g.font.startswith("Mirror-Koren"):
        return "box"
    return "main"


def english_kind(g: Glyph) -> str:
    if g.y < 50:
        return "head"
    if g.font == "Bruna-Regular" and g.size > 11.5:
        return "folio"
    if g.size > 45:
        return "drop"
    if g.size > 14:
        return "title"
    if g.font.startswith("FbAdama") or g.font.startswith("AdobeHebrew"):
        if g.text.isdigit():
            return ""
        return "pull" if g.font == "FbAdamaPro-Bold" and g.size < 12 else "nearest"
    if g.font.startswith("Stone"):
        if g.font.startswith("StoneInformalStd-MediumI"):
            return "source" if g.size < 10.5 else "main"
        if g.text in "’‘'":
            return "nearest"
        return "note" if g.size < 9 else "main"
    if g.font == "Bruna-Medium" and g.size < 9.5:
        return ""
    if g.font == "Bruna-Medium" and g.size > 12:
        return "title"
    return "summary" if g.size < 10.5 else "pull"


def place_nearest(glyphs: list[Glyph]) -> dict[int, str]:
    """Hebrew words and stray apostrophes have one font everywhere: they belong to the English text they sit in."""
    kinds = {id(g): english_kind(g) for g in glyphs}
    anchors = [
        g for g in glyphs if g.text != " " and kinds[id(g)] in ("main", "pull", "title", "summary", "source")
    ]
    for g in glyphs:
        if kinds[id(g)] != "nearest":
            continue
        best = min(
            anchors,
            key=lambda a: abs(a.y - g.y) * 12 + max(a.x0 - g.x1, g.x0 - a.x1, 0),
            default=None,
        )
        kinds[id(g)] = kinds[id(best)] if best else "main"
    return kinds


# ---------------------------------------------------------------------------
# Lines to paragraphs
# ---------------------------------------------------------------------------


@dataclass
class HalfPage:
    number: int
    sheet: int
    paragraphs: list[Paragraph]
    notes: str
    sources: list  # (paragraphs above it, kind of the text above it, text, "source" or "date")
    titles: list  # paragraphs above each title


def join_lines(texts: list[str], words: Counter | None) -> str:
    out = ""
    texts = [re.sub(r"(\w-\w+-) (?=\w)", r"\1", text) for text in texts]
    for text in texts:
        text = text.strip()
        if not text:
            continue
        if out and re.search(r"\w-$", out):
            # A hyphen at the end of a line either belongs to the word or only splits it.
            left = re.search(r"([^\s\-—]+)-$", out)
            right = re.match(r"[^\s\-—,.;:!?]+", text)
            if words is not None and left and right and words[(left.group(1) + right.group()).lower()] > 0:
                out = out[:-1] + text
            else:
                out += text
        elif out.endswith(("—", "/")):
            out += text
        else:
            out += (" " if out else "") + text
    return tidy(out)


def group_lines(lines: list[Line], yiddish: bool, left: float) -> list[list[Line]]:
    """Split the lines of one kind into paragraphs."""
    groups = [[lines[0]]]
    for i, (prev, line) in enumerate(zip(lines, lines[1:])):
        gap = line.y - prev.y
        if line.cap == "beside":
            new = False
        elif not yiddish:
            # Lines are 14 or 17 points apart, paragraphs 22.5.
            new = gap > 18.5
        elif line.kind == "intro":
            new = gap > 13.8
        else:
            # Lines are at most 17 points apart. Most paragraphs have 1.5 to 3.5 more above them.
            # The others show by a last line that stops short, or by an indented first line.
            after = lines[i + 2] if i + 2 < len(lines) else None
            indented = prev.x1 > line.x1 + 9 and after is not None and after.x1 > line.x1 + 9
            new = gap > 17.8 or prev.x0 > left + 9 or (indented and re.search(r"[.!?:;]\W*$", prev.text))
        if new:
            groups.append([line])
        else:
            groups[-1].append(line)
    return groups


def split_kinds(lines: list[Line]) -> list[list[Line]]:
    """Runs of the same kind, from the top of the page down."""
    runs: list[list[Line]] = []
    for line in lines:
        if runs and runs[-1][0].kind == line.kind:
            runs[-1].append(line)
        else:
            runs.append([line])
    return runs


def add_drop_cap(lines: list[Line], glyphs: list[Glyph], yiddish: bool, words: Counter) -> None:
    clusters: list[list[Glyph]] = []
    for g in sorted(glyphs, key=lambda g: g.y):
        if clusters and abs(clusters[-1][0].y - g.y) < 6:
            clusters[-1].append(g)
        else:
            clusters.append([g])
    for cluster in clusters:
        cluster.sort(key=lambda g: -g.x1 if yiddish else g.x0)
        cap = "".join(g.text for g in cluster)
        if not cap.strip():
            continue
        top = cluster[0].y - cluster[0].size * 0.7
        beside = [l for l in lines if l.kind in ("main", "box") and top + 4 < l.y <= cluster[0].y + 6]
        if not beside:
            PROBLEMS.note(f"drop cap without a line: {cap}")
            continue
        first = beside[0]
        word = re.match(r"[^\s,.;:!?\"”“’—–-]*", first.text).group().lower()
        whole = (cap + word).lower()
        # The page has no space after a one-letter word set as a drop cap.
        alone = cap.lower() in ("a", "אַ") and not words[whole] and words[word]
        # מ'האָט is one word; the space after the apostrophe is there for the drop cap.
        rest = first.text.replace("' ", "'", 1) if cap == "מ" and first.text.startswith("' ") else first.text
        first.text = cap + (" " if alone else "") + rest
        first.cap = "first"
        for l in beside[1:]:
            l.cap = "beside"
        if yiddish:
            for l in beside:
                l.x1 = max(g.x1 for g in cluster)
        else:
            first.x0 = min(g.x0 for g in cluster)


def half_page(glyphs: list[Glyph], number: int, sheet: int, yiddish: bool, words: Counter) -> HalfPage:
    if yiddish:
        kinds = {id(g): yiddish_kind(g) for g in glyphs}
    else:
        kinds = place_nearest(glyphs)
    lines = make_lines(glyphs, lambda g: kinds[id(g)], yiddish)
    lines = [l for l in lines if l.kind not in ("head", "drop", "folio", "pull")]
    for i, l in enumerate(lines):
        italic = all("MediumI" in f for f in l.fonts)
        if not yiddish and l.kind == "main" and italic and re.search(r"\b57\d\d\b", l.text) and l.y < 140:
            l.kind = "date"
            if i and lines[i - 1].kind == "main" and all("MediumI" in f for f in lines[i - 1].fonts):
                lines[i - 1].kind = "date"
        if yiddish and l.kind == "title" and "ה'תש" in l.text:
            l.kind = "date"  # the camp talks in volume 6 have their date for a title
        if yiddish and l.kind == "box" and l.size >= 13.9 and "Mirror-KorenBold" in l.fonts:
            if l.text.lstrip().startswith("–") or l.x1 - l.x0 < 100 and l.x0 > 700:
                l.kind = "title"  # a subtitle, or a pull quote that runs out of its box
    lines.sort(key=lambda l: l.y)
    add_drop_cap(lines, [g for g in glyphs if kinds[id(g)] == "drop"], yiddish, words)

    page = HalfPage(number, sheet, [], "", [], [])
    notes: list[str] = []
    last_kind = "main"
    margins = {
        kind: (min(l.x0 for l in lines if l.kind == kind), max(l.x1 for l in lines if l.kind == kind))
        for kind in {l.kind for l in lines}
    }
    for run in split_kinds(lines):
        kind = run[0].kind
        if yiddish and kind == "source" and not run[0].text.lstrip().startswith("("):
            kind = "intro"  # an editor's note in brackets
            for l in run:
                l.kind = kind
            margins.setdefault(kind, margins["source"])
        if kind == "note":
            notes.extend(l.text for l in run)
        elif kind == "title":
            page.titles.append(len(page.paragraphs))
        elif kind in ("source", "date"):
            page.sources.append((len(page.paragraphs), last_kind, join_lines([l.text for l in run], None), kind))
        elif kind in ("main", "box", "intro", "summary"):
            left, right = margins[kind]
            for group in [run] if kind == "summary" else group_lines(run, yiddish, left):
                text = join_lines([l.text for l in group], words)
                headed = kind == "summary" and text.startswith("SUMMARY")
                if headed:
                    text = re.sub(r"^SUMMARY:?\s*", "", text)
                if not re.search(r"\w\w", text):
                    continue
                if yiddish:
                    ends_open = group[-1].x0 <= left + 9
                    starts_open = group[0].x1 >= right - 9
                else:
                    # Beside a pull quote the margin is that of the lines next to it.
                    ends_open = group[-1].x1 >= max(l.x1 for l in group[-3:]) - 12
                    follow = group[1].x0 if len(group) > 1 else left
                    starts_open = group[0].x0 <= follow + 9
                if kind == "summary":
                    ends_open, starts_open = True, not headed
                if group[0].cap:
                    starts_open = False
                page.paragraphs.append(Paragraph(kind, text, number, sheet, ends_open, starts_open))
            last_kind = kind if kind != "intro" else "main"
    page.notes = " ".join(notes)
    return page


# ---------------------------------------------------------------------------
# Files
# ---------------------------------------------------------------------------


@dataclass
class Book:
    lang: str
    volume: int
    first: int
    last: int
    path: Path


def find_pdfs(folder: Path) -> tuple[list[Book], list[str]]:
    books, other = [], []
    for path in sorted(folder.glob("*.pdf")):
        for lang, pattern in (("yi", YIDDISH_FILE), ("en", ENGLISH_FILE)):
            hit = pattern.match(path.name)
            if hit:
                volume, first, last = hit.groups()
                books.append(Book(lang, int(volume), int(first), int(last or first), path))
                break
        else:
            other.append(path.name)
    books.sort(key=lambda b: (b.lang != "yi", b.volume, b.first, b.last))
    return books, other


def printed_number(half: list[Glyph], yiddish: bool) -> int | None:
    if yiddish:
        digits = [g for g in half if g.y < 74 and g.font == "HebNarkisMedium" and g.text.isdigit()]
    else:
        digits = [g for g in half if english_kind(g) == "folio" and g.y > 595 and g.text.isdigit()]
    # Four of the page numbers are printed twice, one on top of the other.
    text = "".join({round(g.x0): g.text for g in sorted(digits, key=lambda g: g.x0)}.values())
    return int(text) if text else None


def read_halves(book: Book) -> list[tuple[int, int, list[Glyph]]]:
    """(printed page number, sheet, glyphs) for both sides of every sheet, in page order."""
    yiddish = book.lang == "yi"
    out = []
    with pymupdf.open(book.path) as doc:
        for index, page in enumerate(doc):
            glyphs = read_glyphs(page)
            middle = page.rect.width / 2
            sides = [
                [g for g in glyphs if (g.x0 + g.x1) / 2 < middle],
                [g for g in glyphs if (g.x0 + g.x1) / 2 >= middle],
            ]
            if yiddish:
                sides.reverse()
            numbers = [printed_number(side, yiddish) for side in sides]
            if numbers[0] is None and numbers[1] is not None:
                numbers[0] = numbers[1] - 1
            if numbers[1] is None and numbers[0] is not None:
                numbers[1] = numbers[0] + 1
            for number, side in zip(numbers, sides):
                if any(g.text.strip() for g in side):
                    out.append((number, index + 1, side))
    return out


# The last word of a line may be cut off by a hyphen, so a word counts only with something after it.
WHOLE_WORD = re.compile(r"[^\W\d_][\w\u0591-\u05c7'’]*(?=[\s,.;:!?”\"])")


def collect_words(halves) -> dict[str, Counter]:
    words = {"yi": Counter(), "en": Counter()}
    for book, sides in halves:
        for _, _, glyphs in sides:
            if book.lang == "yi":
                lines = make_lines(glyphs, lambda g: "main" if yiddish_kind(g) == "main" else "", True)
            else:
                lines = make_lines(glyphs, lambda g: "main" if english_kind(g) == "main" else "", False)
            for line in lines:
                words[book.lang].update(w.lower() for w in WHOLE_WORD.findall(line.text))
    return words


def first_note(notes: str) -> str:
    """Footnote 1, when the notes start with it."""
    hit = re.match(r"\s*1\)\s*(.+?)(?=\s+\*?\d{1,3}\*?\)\s|$)", notes)
    return tidy(hit.group(1)) if hit else ""


# A first footnote that says where the talk was given or printed, not where a verse is from.
NOTE_IS_ORIGIN = re.compile(r"נדפס|משיחת")


def share_pages(books: list[Book]) -> dict[tuple[str, int, int], list[Book]]:
    """Which PDFs a printed page is indexed from.

    A page is in more than one PDF when a talk ends and the next one begins on it, or when
    one PDF's range runs over its neighbors. Each passage should be found once, and open
    the PDF of its own talk.
    """
    owners: dict[tuple[str, int, int], list[Book]] = {}
    for book in books:
        for number in range(book.first, book.last + 1):
            owners.setdefault((book.lang, book.volume, number), []).append(book)
    for (_, _, number), found in owners.items():
        if len(found) > 1:
            found.sort(key=lambda b: b.last - b.first)
            ends = [b for b in found if b.last == number and b.first < number]
            starts = [b for b in found if b.first == number and b.last > number]
            found[:] = [ends[0], starts[0]] if len(found) == 2 and ends and starts else found[:1]
    return owners


def page_part(page: HalfPage, last_part: bool) -> HalfPage | None:
    """The page's text above its last title, or from that title on."""
    cut = next((at for at in reversed(page.titles) if at), None)
    if cut is None:
        return page if last_part else None
    if last_part:
        sources = [(at - cut, *rest) for at, *rest in page.sources if at > cut]
        return HalfPage(page.number, page.sheet, page.paragraphs[cut:], page.notes, sources, [0])
    return HalfPage(page.number, page.sheet, page.paragraphs[:cut], "", [s for s in page.sources if s[0] <= cut], [])


def book_pages(book: Book, sides, owners, words: Counter) -> list[HalfPage]:
    pages = []
    for number, sheet, glyphs in sides:
        if number is None:
            PROBLEMS.note(f"{book.path.name}, PDF page {sheet}: no page number (a chapter's title page)")
            continue
        found = owners.get((book.lang, book.volume, number), [])
        if book not in found:
            continue
        page = half_page(glyphs, number, sheet, book.lang == "yi", words)
        if len(found) == 2:
            page = page_part(page, last_part=found[1] is book)
        if page:
            pages.append(page)
    return sorted(pages, key=lambda p: p.number)


def continues(before: Paragraph, para: Paragraph) -> bool:
    if before.ends_open and para.starts_open:
        return True
    # Text that stops without any punctuation goes on, whatever the shape of the lines.
    return bool(re.search(r"[^\W\d]$", before.text)) and (para.starts_open or para.text[:1].islower())


def index_book(pages: list[HalfPage], words: Counter) -> tuple[list[Paragraph], str]:
    """The paragraphs of one PDF, each with its origin, and footnote 1 when it is an origin."""
    flow: list[Paragraph] = []
    waiting: list[Paragraph] = []  # paragraphs whose origin line has not come yet
    origin = ""
    footnote = ""
    for page in pages:
        footnote = footnote or first_note(page.notes)
        for i in range(len(page.paragraphs) + 1):
            for at, above, text, how in page.sources:
                if at != i:
                    continue
                if how == "date":
                    origin = text
                    continue
                boxed = above == "box"
                claimed = [p for p in waiting if (p.kind == "box") == boxed]
                for p in claimed:
                    p.origin = text
                waiting = [p for p in waiting if p not in claimed]
                if not boxed:
                    origin = text
            if i == len(page.paragraphs):
                break
            para = page.paragraphs[i]
            before = next((p for p in reversed(flow) if p.kind == para.kind), None)
            if (
                before in waiting
                and all(p.kind != para.kind for p in page.paragraphs[:i])
                and not any(at <= i for at in page.titles)
                and (before.breaks[-1][1] if before.breaks else before.page) == page.number - 1
                and continues(before, para)
            ):
                before.text = join_lines([before.text, para.text], words)
                before.breaks.append([len(before.text) - len(para.text), para.page, para.sheet])
                before.ends_open = para.ends_open
                continue
            flow.append(para)
            waiting.append(para)
    note = f"(1) {footnote}" if NOTE_IS_ORIGIN.search(footnote) else ""
    for p in waiting:
        p.origin = origin or note
    return flow, note


def build(folder: Path) -> tuple[dict, dict]:
    books, other = find_pdfs(folder)
    halves = [(book, read_halves(book)) for book in books]
    words = collect_words(halves)
    owners = share_pages(books)

    done: list[tuple[Book, list[Paragraph]]] = []
    for book, sides in halves:
        pages = book_pages(book, sides, owners, words[book.lang])
        paragraphs, note = index_book(pages, words[book.lang])
        if note and done and book in owners[(book.lang, book.volume, book.first)][1:]:
            # The talk before this one ends on the same page, and its footnotes are printed here too.
            for p in done[-1][1]:
                p.origin = p.origin or note
        if not paragraphs:
            PROBLEMS.note(f"{book.path.name}: nothing to index")
        numbers = {n for n in range(book.first, book.last + 1) if book in owners[(book.lang, book.volume, n)]}
        blank = sorted(numbers - {p.number for p in pages if p.paragraphs})
        if blank:
            PROBLEMS.note(f"{book.path.name}: no paragraphs on page {', '.join(map(str, blank))}")
        done.append((book, paragraphs))

    files = [book.path.name for book, _ in done]
    origins: dict[str, int] = {}
    rows: list[list] = []
    counts: dict[str, Counter] = {"yi": Counter(), "en": Counter()}
    for file_id, (book, paragraphs) in enumerate(done):
        count = counts[book.lang]
        count["pdfs"] += 1
        count["pages"] += len({page for p in paragraphs for page in [p.page, *(b[1] for b in p.breaks)]})
        for p in paragraphs:
            origin = origins.setdefault(p.origin, len(origins)) if p.origin else -1
            rows.append([file_id, p.page, p.sheet, p.text, origin, *([p.breaks] if p.breaks else [])])
            count["paragraphs"] += 1
            count["with origin"] += bool(p.origin)
            count[f"vol {book.volume}"] += 1
    return {"files": files, "origins": list(origins), "passages": rows}, {"counts": counts, "other": other}


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    parser.add_argument("--pdfs", type=Path, default=PDF_DIR)
    parser.add_argument("--out", type=Path, default=OUT)
    args = parser.parse_args()
    index, report = build(args.pdfs)
    args.out.write_text(json.dumps(index, ensure_ascii=False, separators=(",", ":")) + "\n", encoding="utf-8")

    for lang, name in (("yi", "Yiddish"), ("en", "English")):
        c = report["counts"][lang]
        volumes = sorted(k for k in c if k.startswith("vol "))
        print(
            f"{name}: {c['pdfs']} PDFs, {len(volumes)} volumes, {c['pages']} pages, "
            f"{c['paragraphs']} paragraphs, {c['with origin']} with an origin line"
        )
        print("   " + ", ".join(f"{v}: {c[v]}" for v in volumes))
    print(f"Not part of the books, skipped: {', '.join(report['other']) or 'none'}")
    for note in PROBLEMS.notes:
        print(f"note: {note}")
    print(f"{args.out}: {args.out.stat().st_size / 1e6:.1f} MB")
    if PROBLEMS.unknown:
        sys.exit(f"Characters the decoder does not know: {dict(PROBLEMS.unknown)}")


if __name__ == "__main__":
    main()
