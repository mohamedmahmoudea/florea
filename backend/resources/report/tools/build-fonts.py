"""Builds the PDF fonts (resources/report/fonts) from the official Noto Naskh Arabic and Amiri (both SIL OFL 1.1).

mPDF does its own Arabic shaping and cannot follow the rules of modern fonts (dots as separate glyphs, contextual
lookups). So HarfBuzz draws every letter in its four forms here, once, and the result is a plain font with only
init/medi/fina and the lam-alef ligatures, which mPDF joins correctly.

    pip install fonttools uharfbuzz
    python build-fonts.py <folder with the official .ttf files> ../fonts
"""
import sys
import uharfbuzz as hb
from fontTools.feaLib.builder import addOpenTypeFeaturesFromString
from fontTools.fontBuilder import FontBuilder
from fontTools.pens.recordingPen import DecomposingRecordingPen
from fontTools.pens.transformPen import TransformPen
from fontTools.pens.ttGlyphPen import TTGlyphPen
from fontTools.ttLib import TTFont
from mark_positions import add as add_mark_positions

ZWJ = "\u200d"
PLAIN = [*range(0x20, 0x7F), *range(0xA0, 0x100), 0x152, 0x153, 0x2013, 0x2014, 0x2018, 0x2019, 0x201C, 0x201D, 0x2022, 0x2026, 0x2212,
         0x60C, 0x61B, 0x61F, 0x640, *range(0x660, 0x66D)]
MARKS = [*range(0x64B, 0x653), 0x670]
LETTERS = [*range(0x621, 0x63B), *range(0x641, 0x64B), 0x671, 0x67E, 0x686, 0x698, 0x6A4, 0x6A9, 0x6AF, 0x6CC]
NO_JOIN = {0x621}
RIGHT_ONLY = {0x622, 0x623, 0x624, 0x625, 0x627, 0x629, 0x62F, 0x630, 0x631, 0x632, 0x648, 0x649, 0x671, 0x698}
ALEFS = [0x622, 0x623, 0x625, 0x627]
BLANK = [0x200C, 0x200D, 0x200E, 0x200F, 0x2066, 0x2067, 0x2068, 0x2069]  # direction marks must never print as boxes


def build(source, target):
    src = TTFont(source)
    glyph_set, order, upm = src.getGlyphSet(), src.getGlyphOrder(), src["head"].unitsPerEm
    font = hb.Font(hb.Face(hb.Blob.from_file_path(source)))
    glyphs, metrics, cmap = {}, {}, {}

    def draw(name, text):
        buf = hb.Buffer()
        buf.add_str(text)
        buf.guess_segment_properties()
        buf.direction = "rtl" if any(0x600 <= ord(c) <= 0x6FF for c in text) else "ltr"
        hb.shape(font, buf, {"kern": False, "liga": False})
        pen, x = TTGlyphPen(None), 0
        for info, pos in zip(buf.glyph_infos, buf.glyph_positions):
            rec = DecomposingRecordingPen(glyph_set)
            glyph_set[order[info.codepoint]].draw(rec)
            rec.replay(TransformPen(pen, (1, 0, 0, 1, x + pos.x_offset, pos.y_offset)))
            x += pos.x_advance
        glyphs[name] = pen.glyph()
        metrics[name] = x

    glyphs[".notdef"], metrics[".notdef"] = TTGlyphPen(None).glyph(), upm // 2
    for code in PLAIN:
        draw(f"u{code:04X}", chr(code))
        cmap[code] = f"u{code:04X}"
    for code in MARKS:
        name = f"u{code:04X}"
        draw(name, chr(code))
        metrics[name] = 0
        cmap[code] = name
    for code in BLANK:
        glyphs[f"u{code:04X}"], metrics[f"u{code:04X}"] = TTGlyphPen(None).glyph(), 0
        cmap[code] = f"u{code:04X}"

    init, medi, fina, lig = [], [], [], []
    for code in LETTERS:
        base, ch = f"u{code:04X}", chr(code)
        draw(base, ch)
        cmap[code] = base
        if code in NO_JOIN:
            continue
        draw(base + ".fina", ZWJ + ch)
        fina.append(f"sub {base} by {base}.fina;")
        if code not in RIGHT_ONLY:
            draw(base + ".init", ch + ZWJ)
            draw(base + ".medi", ZWJ + ch + ZWJ)
            init.append(f"sub {base} by {base}.init;")
            medi.append(f"sub {base} by {base}.medi;")
    for alef in ALEFS:
        name = f"lamalef{alef:04X}"
        draw(name, chr(0x644) + chr(alef))
        draw(name + ".fina", ZWJ + chr(0x644) + chr(alef))
        lig += [f"sub u0644.init u{alef:04X}.fina by {name};", f"sub u0644.medi u{alef:04X}.fina by {name}.fina;"]

    private = 0xE000  # mPDF asks for a code on every glyph
    for name in glyphs:
        if name != ".notdef" and name not in cmap.values():
            cmap[private] = name
            private += 1

    fb = FontBuilder(upm, isTTF=True)
    fb.setupGlyphOrder(list(glyphs))
    fb.setupCharacterMap(cmap)
    fb.setupGlyf(glyphs)
    fb.setupHorizontalMetrics({n: (round(w), fb.font["glyf"][n].xMin if fb.font["glyf"][n].numberOfContours else 0) for n, w in metrics.items()})
    hhea, names = src["hhea"], src["name"]
    fb.setupHorizontalHeader(ascent=hhea.ascent, descent=hhea.descent)
    family = names.getBestFamilyName() + " Report"
    style = names.getBestSubFamilyName()
    fb.setupNameTable({"familyName": family, "styleName": style, "psName": f"{family}-{style}".replace(" ", ""),
                       "copyright": names.getDebugName(0) or "", "licenseDescription": names.getDebugName(13) or "", "licenseInfoURL": names.getDebugName(14) or ""})
    os2 = src["OS/2"]
    fb.setupOS2(sTypoAscender=hhea.ascent, sTypoDescender=hhea.descent, usWinAscent=os2.usWinAscent, usWinDescent=os2.usWinDescent,
                usWeightClass=os2.usWeightClass, sCapHeight=getattr(os2, "sCapHeight", 700), ulUnicodeRange1=0x2043, fsSelection=os2.fsSelection)
    fb.setupPost()
    nl = " "
    marks = " ".join(f"u{c:04X}" for c in MARKS)
    addOpenTypeFeaturesFromString(fb.font, f"""
        languagesystem DFLT dflt; languagesystem arab dflt;
        table GDEF {{ GlyphClassDef , , [{marks}], ; }} GDEF;
        feature init {{ lookupflag IgnoreMarks; {nl.join(init)} }} init;
        feature medi {{ lookupflag IgnoreMarks; {nl.join(medi)} }} medi;
        feature fina {{ lookupflag IgnoreMarks; {nl.join(fina)} }} fina;
        feature rlig {{ lookupflag IgnoreMarks; {nl.join(lig)} }} rlig;""")
    add_mark_positions(fb.font)
    fb.save(target)
    print(target, len(glyphs), "glyphs")


for font_name in ("NotoNaskhArabic-Regular", "NotoNaskhArabic-Bold", "Amiri-Regular", "Amiri-Bold"):
    build(f"{sys.argv[1]}/{font_name}.ttf", f"{sys.argv[2]}/{font_name}.ttf")
