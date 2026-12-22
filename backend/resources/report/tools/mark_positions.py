"""Gives every letter of a report font the place its marks sit in: just above it (the damma of «سُمو») or just below it.

Without this a mark is drawn at one height for all letters, far above the short ones. build-fonts.py runs it on what it
builds; on its own it does the fonts that are there already:  python mark_positions.py ../fonts/*.ttf
After changing a font, change the folder PdfFile keeps mPDF's cache in, or the old one goes on being used.
"""
import sys
from fontTools.feaLib.builder import addOpenTypeFeaturesFromString
from fontTools.pens.recordingPen import DecomposingRecordingPen
from fontTools.ttLib import TTFont

BELOW = {0x64D, 0x650}
SHADDA = 0x651
MARKS = [*range(0x64B, 0x653), 0x670]
GAP = 0.055  # of the em, between the letter and its mark


def points(glyphs, name):
    """Points along the outline, close enough to know how high the letter is at any place."""
    pen, out, last, start = DecomposingRecordingPen(glyphs), [], (0, 0), (0, 0)
    glyphs[name].draw(pen)
    for op, args in pen.value:
        if op == "moveTo":
            start = last = args[0]
            out.append(last)
        elif op in ("lineTo", "qCurveTo"):
            stops = [last, *[p for p in args if p is not None]]
            for a, b in zip(stops, stops[1:]):
                out += [(a[0] + (b[0] - a[0]) * t / 8, a[1] + (b[1] - a[1]) * t / 8) for t in range(1, 9)]
            last = args[-1] or start
    return out


def add(font):
    glyphs, order, gap = font.getGlyphSet(), font.getGlyphOrder(), GAP * font["head"].unitsPerEm
    marks = {f"u{c:04X}": c for c in MARKS if f"u{c:04X}" in order}
    classes, bases, stacked, width = [], [], [], {}
    for m, code in marks.items():
        p = points(glyphs, m)
        x0, x1, y0, y1 = min(x for x, _ in p), max(x for x, _ in p), min(y for _, y in p), max(y for _, y in p)
        width[m] = x1 - x0
        classes.append(f"markClass {m} <anchor {round((x0 + x1) / 2)} {round(y1 if code in BELOW else y0)}> @{m};")
    for name in order:
        letter = name.startswith("lamalef") or (name[0] == "u" and 0x621 <= int(name[1:5], 16) <= 0x6CC and name not in marks)
        p = points(glyphs, name) if letter else []
        if not p:
            continue
        middle = (min(x for x, _ in p) + max(x for x, _ in p)) / 2
        anchors = []
        for m, code in marks.items():
            near = [y for x, y in p if abs(x - middle) <= width[m] / 2 + gap / 2] or [y for _, y in p]
            y = min(near) - gap if code in BELOW else max(near) + gap
            anchors.append(f"<anchor {round(middle)} {round(y)}> mark @{m}")
        bases.append(f"pos base {name} {' '.join(anchors)};")
    shadda = f"u{SHADDA:04X}"
    p = points(glyphs, shadda)
    middle, top = (min(x for x, _ in p) + max(x for x, _ in p)) / 2, max(y for _, y in p) + gap * 0.6
    stacked = [f"<anchor {round(middle)} {round(top)}> mark @{m}" for m, c in marks.items() if c != SHADDA and c not in BELOW]
    addOpenTypeFeaturesFromString(font, f"""
        languagesystem DFLT dflt; languagesystem arab dflt;
        {' '.join(classes)}
        feature mark {{ {' '.join(bases)} }} mark;
        feature mkmk {{ pos mark {shadda} {' '.join(stacked)}; }} mkmk;""", tables=["GPOS"])


if __name__ == "__main__":
    for path in sys.argv[1:]:
        font = TTFont(path)
        add(font)
        font.save(path)
        print(path)
