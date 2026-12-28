#!/usr/bin/env python3
"""Build the Sichos catalog and feature-page mapping from the upload sheet.

Reads /cursor/stores/bot/sichos-upload-sheet.xlsx (or a path given as argv[1]),
matches Dropbox PDF names, and writes:
  src/data/sichosCatalog.json
  src/data/featureSichos.json
  admin/database/data/sichosCatalog.json
  admin/database/data/featureSichos.json
"""
from __future__ import annotations

import json
import re
import sys
import zipfile
from collections import OrderedDict
from pathlib import Path
from urllib.parse import unquote
from xml.etree import ElementTree as ET

ROOT = Path(__file__).resolve().parents[1]
DEFAULT_SHEET = Path("/cursor/stores/bot/sichos-upload-sheet.xlsx")
NS = {"m": "http://schemas.openxmlformats.org/spreadsheetml/2006/main"}

YIDDISH_FOLDER = (
    "https://www.dropbox.com/scl/fo/c5z7fxcal5ouiwvw9vj9m/"
    "APi315qBnsFIJPIwpva6CSY?rlkey=wkwdfzcf5j3uun44b49lxgg2i&dl=0"
)
ENGLISH_FOLDER = (
    "https://www.dropbox.com/scl/fo/5xiev9piund775f2uwqv2/"
    "AF9rR_3r28WEe0RbjQ6xOkg?rlkey=59a0qqbmd1ifp8if3l3bze5sx&dl=0"
)

FEATURE_PAGE_HINTS = {
    "Orders From Our General": lambda pid: pid.endswith("orders"),
    "Yom Tov Living": lambda pid: pid.startswith("yt") and True,
    "Parsha Podcast 1": lambda pid: pid.startswith("hk20"),
    "Parsha Podcast 2": lambda pid: pid.startswith("hk30"),
    "Fly With Me": lambda pid: pid.startswith("yt"),
    "Parshafier 1": lambda pid: False,
    "Parshafier 2": lambda pid: False,
    "Sender's Adventures": lambda pid: pid.startswith("yt"),
    "Esty's Entries": lambda pid: pid.startswith("yt"),
}


def colrow(cell_ref: str) -> tuple[int, int]:
    m = re.match(r"([A-Z]+)(\d+)", cell_ref)
    col, row = m.group(1), int(m.group(2))
    n = 0
    for ch in col:
        n = n * 26 + (ord(ch) - 64)
    return n, row


def load_sheet(z: zipfile.ZipFile, ss: list[str], name: str) -> list[list[str]]:
    root = ET.fromstring(z.read(name))
    rows: dict[int, dict[int, str]] = {}
    maxc = 0
    for c in root.findall(".//m:c", NS):
        ref = c.attrib.get("r")
        if not ref:
            continue
        col, row = colrow(ref)
        maxc = max(maxc, col)
        t = c.attrib.get("t")
        v = c.find("m:v", NS)
        val = ""
        if t == "s" and v is not None and v.text is not None:
            val = ss[int(v.text)]
        elif v is not None and v.text is not None:
            val = v.text
        rows.setdefault(row, {})[col] = val
    out = []
    if not rows:
        return out
    for r in range(1, max(rows) + 1):
        out.append([rows.get(r, {}).get(c, "") for c in range(1, maxc + 1)])
    return out


def read_xlsx(path: Path) -> tuple[list[list[str]], list[list[str]], list[list[str]]]:
    with zipfile.ZipFile(path) as z:
        ss: list[str] = []
        root = ET.fromstring(z.read("xl/sharedStrings.xml"))
        for si in root.findall("m:si", NS):
            ss.append("".join(t.text or "" for t in si.findall(".//m:t", NS)))
        return (
            load_sheet(z, ss, "xl/worksheets/sheet1.xml"),
            load_sheet(z, ss, "xl/worksheets/sheet2.xml"),
            load_sheet(z, ss, "xl/worksheets/sheet3.xml"),
        )


def same_label(a: str, b: str) -> bool:
    def norm(s: str) -> str:
        return re.sub(r"\s+", " ", (s or "").strip()).rstrip(".").strip()

    return norm(a) == norm(b)


def book_number(raw: str) -> str:
    raw = (raw or "").strip()
    if re.fullmatch(r"\d+\.0", raw):
        return raw[:-2]
    if re.fullmatch(r"\d+", raw):
        return raw
    return raw


def yiddish_dropbox_name(sheet_name: str) -> str:
    name = (sheet_name or "").strip()
    if not name or name == ".pdf":
        return ""
    return re.sub(r"(vol\.?\s*\d+)\s+p\b", r"\1 - p", name, flags=re.I)


def english_dropbox_name(sheet_name: str) -> str:
    name = (sheet_name or "").strip()
    if not name or name == ".pdf":
        return ""
    return name


def pdf_href(file_name: str) -> str:
    if not file_name:
        return ""
    from urllib.parse import quote

    # Keep commas and periods readable. Vite's dev server treats %2C as a missing file.
    return "sichos/" + quote(file_name, safe=",.()-'")


def parse_ids(cell: str) -> list[str]:
    return re.findall(r"[YE]\d+", cell or "", flags=re.I)


def english_id_for(yiddish_id: str) -> str:
    yiddish_id = yiddish_id.strip().upper()
    if yiddish_id.startswith("Y") and yiddish_id[1:].isdigit():
        return "E" + yiddish_id[1:]
    return ""


def yiddish_id_for(english_id: str) -> str:
    english_id = english_id.strip().upper()
    if english_id.startswith("E") and english_id[1:].isdigit():
        return "Y" + english_id[1:]
    return ""


def tokens(text: str) -> set[str]:
    parts = re.findall(r"[a-z]+|\d+", (text or "").lower())
    out = set()
    for p in parts:
        if p.isdigit():
            out.add(str(int(p)))
        else:
            out.add(p)
    return out


def load_pages() -> dict[str, str]:
    pages: dict[str, str] = {}
    for slug in ("date", "campaign"):
        path = ROOT / "src/data/pages" / f"{slug}.json"
        pages.update(json.loads(path.read_text()))
    return pages


def page_print_names(html: str) -> list[str]:
    names = []
    for href in re.findall(r'href="([^"]+\.pdf)"', html):
        names.append(unquote(href).split("/")[-1])
    return names


# Rows the sheet has wrong, checked against the PDFs and approved: (feature, spread, cell) -> (spread, cell).
FEATURE_CORRECTIONS = {
    ("Parshafier 1", "503 Noach", "Y370"): ("503 Noach", "Y369"),
    ("Parshafier 2", "06 573 Behar", "Y440"): ("06 574 Bechukosai", "Y440"),
}


def series_ok(feature: str, page_id: str, html: str) -> bool:
    if feature == "Orders From Our General":
        return page_id.endswith("orders")
    if feature == "Parsha Podcast 1":
        return page_id.startswith("hk20")
    if feature == "Parsha Podcast 2":
        return page_id.startswith("hk30")
    if feature == "Parshafier 1":
        return page_id.startswith("hk906")
    if feature == "Parshafier 2":
        return page_id.startswith("hk1006")
    if feature == "Yom Tov Living":
        return page_id.startswith("yt") and "Yom Tov Seasons" in html
    if feature == "Fly With Me":
        return page_id.startswith("yt") and "Fly With Me" in html
    if feature == "Sender's Adventures":
        return page_id.startswith("yt") and "Sender" in html
    if feature == "Esty's Entries":
        return page_id.startswith("yt") and "Esty" in html
    return False


def names_match(sheet_name: str, page_name: str) -> bool:
    """True when the sheet file and the page's print PDF name the same spread."""
    a = tokens(sheet_name)
    b = tokens(page_name)
    if not a or not b:
        return False
    if a == b:
        return True
    # Same numbers (volume prefix + issue) and the same parsha/holiday words.
    nums_a = {t for t in a if t.isdigit()}
    nums_b = {t for t in b if t.isdigit()}
    words_a = {t for t in a if not t.isdigit()}
    words_b = {t for t in b if not t.isdigit()}
    return bool(nums_a and nums_a == nums_b and words_a and words_a == words_b)


def match_page(feature: str, spread: str, file_name: str, pages: dict[str, str]) -> str | None:
    file_name = (file_name or "").strip()
    spread = (spread or "").strip()
    issue = None
    m = re.search(r"\b(\d{3})\b", spread or file_name)
    if m:
        issue = str(int(m.group(1)))

    if feature == "Orders From Our General" and issue:
        # The admin makes i682orders when Hachayol #682 is added, so the page need not be in src/data yet.
        return f"i{int(issue)}orders"

    if feature.startswith("Parshafier"):
        # An issue has one Parshafier, and the sheet spells the parshiyos differently from the printed name.
        return next(
            (
                pid
                for pid, html in pages.items()
                if series_ok(feature, pid, html) and any(issue in tokens(p) for p in page_print_names(html))
            ),
            None,
        )

    hits = []
    for pid, html in pages.items():
        if not series_ok(feature, pid, html):
            continue
        prints = page_print_names(html)
        if any(names_match(file_name or spread, p) for p in prints):
            hits.append(pid)
    if hits:
        return hits[0]
    return match_by_number(feature, file_name or spread, pages)


def match_by_number(feature: str, sheet_name: str, pages: dict[str, str]) -> str | None:
    """The sheet sometimes names another parsha (06 602 Yisro is the Mishpotim page). The numbers still say which page."""
    want = {t for t in tokens(sheet_name) if t.isdigit()}
    if len(want) < 2:
        return None
    hits = [
        pid
        for pid, html in pages.items()
        if series_ok(feature, pid, html)
        and any({t for t in tokens(p) if t.isdigit()} == want for p in page_print_names(html))
    ]
    return hits[0] if len(hits) == 1 else None


def build_catalog(sichos_rows: list[list[str]]) -> dict:
    books: OrderedDict[str, dict] = OrderedDict()
    sichos = []
    by_id: dict[str, dict] = {}

    for row in sichos_rows[1:]:
        yid = (row[0] if row else "").strip()
        if not yid:
            continue
        book_no = book_number(row[1] if len(row) > 1 else "")
        book_topic = (row[2] if len(row) > 2 else "").strip()
        y_vol = (row[3] if len(row) > 3 else "").strip()
        y_sheet_file = (row[4] if len(row) > 4 else "").strip()
        y_section = (row[5] if len(row) > 5 else "").strip()
        y_general = (row[6] if len(row) > 6 else "").strip()
        y_specific = (row[7] if len(row) > 7 else "").strip()
        y_overview = (row[8] if len(row) > 8 else "").strip()
        eid = (row[9] if len(row) > 9 else "").strip()
        e_book = book_number(row[10] if len(row) > 10 else "")
        e_vol = (row[11] if len(row) > 11 else "").strip()
        e_sheet_file = (row[12] if len(row) > 12 else "").strip()
        e_section = (row[13] if len(row) > 13 else "").strip()
        e_general = (row[14] if len(row) > 14 else "").strip()
        e_specific = (row[15] if len(row) > 15 else "").strip()
        e_overview = (row[16] if len(row) > 16 else "").strip()

        y_file = yiddish_dropbox_name(y_sheet_file)
        e_file = english_dropbox_name(e_sheet_file)

        if book_no not in books:
            books[book_no] = {
                "id": f"sichos-b{book_no}",
                "number": book_no,
                "topicYi": book_topic,
                "sections": [],
            }
        book = books[book_no]
        section = next((s for s in book["sections"] if same_label(s["yi"], y_section) and same_label(s["en"], e_section)), None)
        if section is None:
            section = {
                "id": f"{book['id']}-s{len(book['sections'])}",
                "yi": y_section,
                "en": e_section,
                "generals": [],
            }
            book["sections"].append(section)
        general = next((g for g in section["generals"] if same_label(g["yi"], y_general) and same_label(g["en"], e_general)), None)
        if general is None:
            general = {
                "id": f"{section['id']}-g{len(section['generals'])}",
                "yi": y_general,
                "en": e_general,
                "specifics": [],
            }
            section["generals"].append(general)
        specific = next((s for s in general["specifics"] if same_label(s["yi"], y_specific) and same_label(s["en"], e_specific)), None)
        if specific is None:
            specific = {
                "id": f"{general['id']}-p{len(general['specifics'])}",
                "yi": y_specific,
                "en": e_specific,
                "sichos": [],
            }
            general["specifics"].append(specific)

        item = {
            "yid": yid,
            "eid": eid,
            "book": book_no,
            "bookTopicYi": book_topic,
            "englishBook": e_book,
            "ySection": y_section,
            "eSection": e_section,
            "yGeneral": y_general,
            "eGeneral": e_general,
            "ySpecific": y_specific,
            "eSpecific": e_specific,
            "yOverview": y_overview,
            "eOverview": e_overview,
            "yVolume": y_vol,
            "eVolume": e_vol,
            "ySheetFile": y_sheet_file,
            "eSheetFile": e_sheet_file if e_sheet_file != ".pdf" else "",
            "yFile": y_file,
            "eFile": e_file,
            "yHref": pdf_href(y_file),
            "eHref": pdf_href(e_file),
            "yText": "",
            "eText": "",
            "sectionId": section["id"],
            "generalId": general["id"],
            "specificId": specific["id"],
            "pageId": f"sichos-{yid.lower()}",
        }
        specific["sichos"].append(yid)
        sichos.append(item)
        by_id[yid] = item
        if eid:
            by_id[eid] = item

    return {
        "yiddishFolder": YIDDISH_FOLDER,
        "englishFolder": ENGLISH_FOLDER,
        "books": list(books.values()),
        "sichos": sichos,
    }


def build_features(feature_rows: list[list[str]], catalog: dict, pages: dict[str, str]) -> dict:
    by_y = {s["yid"]: s for s in catalog["sichos"]}
    by_e = {s["eid"]: s for s in catalog["sichos"]}
    mappings = []
    skipped = []
    unmatched = []
    page_map: dict[str, list[dict]] = {}

    for row in feature_rows[1:]:
        feature = (row[0] if row else "").strip()
        spread = (row[1] if len(row) > 1 else "").strip()
        file_name = (row[2] if len(row) > 2 else "").strip()
        cell = (row[3] if len(row) > 3 else "").strip()
        if not feature:
            continue
        if (feature, spread, cell) in FEATURE_CORRECTIONS:
            spread, cell = FEATURE_CORRECTIONS[(feature, spread, cell)]
            file_name = f"{spread}.pdf"
        ids = [i.upper() for i in parse_ids(cell)]
        y_ids = []
        for i in ids:
            if i.startswith("Y"):
                y_ids.append(i)
            elif i.startswith("E"):
                y = yiddish_id_for(i)
                if y:
                    y_ids.append(y)
        # unique, keep order
        seen = set()
        ordered = []
        for y in y_ids:
            if y not in seen:
                seen.add(y)
                ordered.append(y)

        if not ordered:
            skipped.append(
                {
                    "feature": feature,
                    "spread": spread,
                    "fileName": file_name,
                    "cell": cell,
                    "reason": "column D does not start with Y or E",
                }
            )
            continue

        page_id = match_page(feature, spread, file_name, pages)
        pairs = []
        for yid in ordered:
            item = by_y.get(yid) or by_e.get(english_id_for(yid))
            eid = english_id_for(yid)
            if item is None:
                pairs.append({"yid": yid, "eid": eid, "missing": True})
                continue
            # verify English ID against column J
            if item["eid"] != eid:
                eid = item["eid"]
            pairs.append(
                {
                    "yid": item["yid"],
                    "eid": item["eid"],
                    "yFile": item["yFile"],
                    "eFile": item["eFile"],
                    "yHref": item["yHref"],
                    "eHref": item["eHref"],
                    "yVolume": item["yVolume"],
                    "eVolume": item["eVolume"],
                    "pageId": item["pageId"],
                    "missingEnglishPdf": not item["eFile"],
                }
            )

        entry = {
            "feature": feature,
            "spread": spread,
            "fileName": file_name,
            "cell": cell,
            "pageId": page_id,
            "sichos": pairs,
        }
        mappings.append(entry)
        if not page_id:
            unmatched.append(entry)
        else:
            page_map.setdefault(page_id, []).extend(pairs)

    return {
        "pages": page_map,
        "mappings": mappings,
        "skipped": skipped,
        "unmatched": [
            {"feature": u["feature"], "spread": u["spread"], "fileName": u["fileName"], "cell": u["cell"]}
            for u in unmatched
        ],
    }


def write_json(path: Path, data: dict) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data, ensure_ascii=False, separators=(",", ":")) + "\n")


def main() -> None:
    sheet = Path(sys.argv[1]) if len(sys.argv) > 1 else DEFAULT_SHEET
    sichos, features, _links = read_xlsx(sheet)
    catalog = build_catalog(sichos)
    pages = load_pages()
    feature_map = build_features(features, catalog, pages)

    for dest in (
        ROOT / "src/data/sichosCatalog.json",
        ROOT / "admin/database/data/sichosCatalog.json",
    ):
        write_json(dest, catalog)
    for dest in (
        ROOT / "src/data/featureSichos.json",
        ROOT / "admin/database/data/featureSichos.json",
    ):
        write_json(dest, feature_map)

    print(
        f"sichos {len(catalog['sichos'])} books {len(catalog['books'])} "
        f"feature pages {len(feature_map['pages'])} skipped {len(feature_map['skipped'])} "
        f"unmatched {len(feature_map['unmatched'])}"
    )


if __name__ == "__main__":
    main()
