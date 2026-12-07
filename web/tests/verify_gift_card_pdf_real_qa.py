#!/usr/bin/env python3
"""Offline structural QA of synthetic Dompdf output. Requires PyMuPDF and Pillow.
Run: python web/tests/verify_gift_card_pdf_real_qa.py /tmp/uc017-qa-.../report.json
Manual comparison against original cards remains mandatory, even if all checks pass.
"""
import hashlib
import io
import json
import re
import sys
import unicodedata
from pathlib import Path

import fitz
from PIL import Image


def digest(data):
    return hashlib.sha256(data).hexdigest()


def norm(text):
    return " ".join(unicodedata.normalize("NFC", text).split())


def fontkey(text):
    return re.sub(r"[^a-z0-9]", "", text.lower())


def rgb_signature(data):
    with Image.open(io.BytesIO(data)) as img:
        rgb = img.convert("RGB")
        return rgb.size, digest(rgb.tobytes())


def check_case(case, directory, source):
    checks = {}
    file = directory / (case["id"] + ".pdf")
    if case.get("result") != "RENDERED_NOT_VISUALLY_VALIDATED" or not file.is_file():
        return {"id": case["id"], "checks": {"rendered": False}, "ok": False}
    data = file.read_bytes()
    checks["hash"] = digest(data) == case["sha256"]
    checks["no_reported_warnings"] = not case.get("warnings")
    expected = case["expected"]
    with fitz.open(stream=data, filetype="pdf") as doc:
        checks["one_page"] = len(doc) == 1
        if not len(doc):
            return {"id": case["id"], "checks": checks, "ok": False}
        page = doc[0]
        checks["a4_landscape"] = abs(page.rect.width - 841.89) < 2 and abs(page.rect.height - 595.28) < 2
        text = norm(page.get_text())
        for field in ("recipient", "sender", "code", "title"):
            checks["text_" + field] = norm(expected[field]) in text
        for i, line in enumerate(expected["dedication"].splitlines(), 1):
            checks["dedication_line_" + str(i)] = norm(line) in text
        used = set()
        boxes = []
        for block in page.get_text("dict", flags=fitz.TEXTFLAGS_DICT & ~fitz.TEXT_PRESERVE_IMAGES)["blocks"]:
            for line in block.get("lines", []):
                for span in line.get("spans", []):
                    if span.get("text", "").strip():
                        used.add(fontkey(span["font"]))
                        boxes.append(fitz.Rect(span["bbox"]))
        checks["text_within_page"] = bool(boxes) and all(
            page.rect.x0 - 1 <= b.x0 <= b.x1 <= page.rect.x1 + 1
            and page.rect.y0 - 1 <= b.y0 <= b.y1 <= page.rect.y1 + 1 for b in boxes
        )
        embedded = set()
        for font in page.get_fonts(full=True):
            xref, _, _, basefont = font[:4]
            if xref > 0 and doc.extract_font(xref)[3]:
                embedded.add(fontkey(basefont))
        for family in ("goboldcuts", "goboldbold"):
            checks["embedded_and_used_" + family] = (
                any(family in f for f in used) and any(family in f for f in embedded)
            )
        # Compare decoded pixels; exact match is intentionally conservative.
        # If Dompdf re-encodes a JPEG, the mismatch requires manual investigation.
        original = source.read_bytes()
        original_sig = rgb_signature(original)
        matching = []
        for info in page.get_image_info(xrefs=True):
            xref = info.get("xref", 0)
            if xref <= 0:
                continue
            extracted = doc.extract_image(xref)
            if not extracted:
                continue
            try:
                same = digest(extracted["image"]) == digest(original) or rgb_signature(extracted["image"]) == original_sig
            except (OSError, ValueError):
                same = False
            if same:
                matching.append(list(info["bbox"]))
        checks["original_background_pixels"] = bool(matching)
        # Rasterize all pages for visual review (extra pages are an explicit failure).
        for i, p in enumerate(doc, 1):
            p.get_pixmap(dpi=144, alpha=False).save(str(directory / (case["id"] + "-p" + str(i) + ".png")))
    return {"id": case["id"], "checks": checks, "fonts_used": sorted(used),
            "fonts_embedded": sorted(embedded), "matching_background_boxes": matching,
            "ok": all(checks.values())}


def main():
    if len(sys.argv) != 2:
        raise SystemExit("Usage: verify_gift_card_pdf_real_qa.py /private/qa/report.json")
    report_file = Path(sys.argv[1]).resolve(strict=True)
    report = json.loads(report_file.read_text(encoding="utf-8"))
    directory = report_file.parent
    repo = Path(__file__).resolve().parents[2]
    expected_ids = {f"style-{s}-{kind}" for s in range(1, 7) for kind in ("hours", "course")}
    cases = report["cases"]
    ids = [c["id"] for c in cases]
    if len(ids) != 12 or set(ids) != expected_ids:
        raise SystemExit("FAIL: incomplete or unexpected 12-case matrix")
    if report.get("environment") not in ("development", "preproduction") or report.get("mode") not in ("web", "pay-mirror", "pay-bridge"):
        raise SystemExit("FAIL: unsupported QA environment or entry point")
    assets = report["assets"]
    asset_ok = len(assets) == 6 and {a["style"] for a in assets} == set(range(1, 7)) and all(a["ok"] for a in assets)
    results = []
    for case in cases:
        style = int(case["id"].split("-")[1])
        source = repo / "web/public/img/regal" / f"val-regal-estil-{style}.jpg"
        try:
            results.append(check_case(case, directory, source))
        except Exception as exc:
            results.append({"id": case["id"], "ok": False, "error_type": type(exc).__name__})
    success = (asset_ok and report.get("result") == "RENDERED_REQUIRES_PDF_AND_VISUAL_QA"
               and all(r["ok"] for r in results))
    output = {"automatic_checks": "PASS" if success else "FAIL_OR_REVIEW_REQUIRED",
              "manual_visual_comparison": "PENDING", "assets": asset_ok, "cases": results}
    path = directory / "verification.json"
    path.write_text(json.dumps(output, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    print(output["automatic_checks"] + "; visual comparison still PENDING: " + str(path))
    return 0 if success else 1


if __name__ == "__main__":
    sys.exit(main())
