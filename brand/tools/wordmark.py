"""Outline the "alotempo" wordmark from the brand typeface.

The wordmark ships as outlines (no font dependency in logo files). It is
set in Plus Jakarta Sans at a fixed weight with tuned tracking, shaped with
HarfBuzz so the font's own kerning applies.
"""

from __future__ import annotations

import io
from dataclasses import dataclass
from pathlib import Path

import uharfbuzz as hb
from fontTools.pens.boundsPen import BoundsPen
from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.ttLib import TTFont
from fontTools.varLib.instancer import instantiateVariableFont

FONT = Path(__file__).resolve().parent.parent / "fonts" / "PlusJakartaSans[wght].ttf"
TEXT = "alotempo"
WEIGHT = 600
TRACKING_EM = -0.012


@dataclass
class Outline:
    d: str  # SVG path data, y down, origin at baseline-left
    advance: float
    bounds: tuple[float, float, float, float]  # xmin, ymin, xmax, ymax (y down)
    x_height: float
    upm: int


def _ntos(v: float) -> str:
    v = round(v, 2)
    return str(int(v)) if v == int(v) else f"{v:.2f}".rstrip("0").rstrip(".")


def outline(text: str = TEXT, weight: int = WEIGHT, tracking_em: float = TRACKING_EM) -> Outline:
    vf = TTFont(FONT)
    inst = instantiateVariableFont(vf, {"wght": weight}, inplace=False)
    buf = io.BytesIO()
    inst.save(buf)
    data = buf.getvalue()
    font = TTFont(io.BytesIO(data))
    upm = font["head"].unitsPerEm
    hb_font = hb.Font(hb.Face(data))
    hb_buf = hb.Buffer()
    hb_buf.add_str(text)
    hb_buf.guess_segment_properties()
    hb_buf.language = "tr"
    hb.shape(hb_font, hb_buf, {"kern": True, "liga": False})
    glyphs = font.getGlyphSet()
    order = font.getGlyphOrder()
    pen = SVGPathPen(glyphs, ntos=_ntos)
    bpen = BoundsPen(glyphs)
    x = 0.0
    infos = list(zip(hb_buf.glyph_infos, hb_buf.glyph_positions))
    for idx, (info, pos) in enumerate(infos):
        name = order[info.codepoint]
        t = (1, 0, 0, -1, x + pos.x_offset, -pos.y_offset)
        glyphs[name].draw(TransformPen(pen, t))
        glyphs[name].draw(TransformPen(bpen, t))
        x += pos.x_advance
        if idx < len(infos) - 1:
            x += tracking_em * upm
    return Outline(
        d=pen.getCommands(),
        advance=x,
        bounds=bpen.bounds,
        x_height=font["OS/2"].sxHeight,
        upm=upm,
    )
