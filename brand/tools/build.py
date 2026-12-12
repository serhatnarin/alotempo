"""Generate every vector deliverable of the alotempo brand bundle.

Outputs (relative to brand/):
  logo/svg/*.svg           master vectors (mark, wordmark, lockups, mono, reversed)
  logo/print/*.pdf, *.eps  CMYK print masters (K100), written directly, no conversion
  motion/*.svg             CSS-animated SVG (honours prefers-reduced-motion)
  motion/*.json            Lottie animations
  favicon/site.webmanifest, favicon/favicon.svg
  fonts/*.woff2, fonts/fonts.css
  build/render-jobs.json   raster jobs for tools/render.mjs (not committed)

Run through tools/build.sh, which also renders rasters and video.
"""

from __future__ import annotations

import json
import math
import sys
from pathlib import Path

from fontTools import subset
from fontTools.pens.basePen import BasePen
from fontTools.svgLib.path import parse_path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import geometry as g  # noqa: E402
import wordmark as wm  # noqa: E402

ROOT = Path(__file__).resolve().parent.parent
BLACK = "#000000"
WHITE = "#FFFFFF"

STD = g.STANDARD
MARK_W, MARK_H = STD.width, STD.height

# Lockup proportions (grid units, mark height = 550).
WORD_RATIO = 0.44  # wordmark ascender-to-descender height / mark height
H_GAP = 0.40 * MARK_W  # horizontal lockup: space between mark and wordmark
S_WORD_WIDTH = 3.0 * MARK_W  # stacked lockup: wordmark width
S_GAP = 0.20 * MARK_H  # stacked lockup: space between mark and wordmark
CLEAR = 0.25 * MARK_H  # clear space on every side (documented, not baked in)
TILE_RADIUS = 0.2237  # app-tile corner radius as a share of the side


def write(rel: str, text: str) -> None:
    p = ROOT / rel
    p.parent.mkdir(parents=True, exist_ok=True)
    p.write_text(text if text.endswith("\n") else text + "\n", encoding="utf-8")


def num(v: float) -> str:
    return g.num(v)


# --------------------------------------------------------------------------- mark


def mark_d(spec: g.Spec = STD) -> str:
    m = g.mark_paths(spec)
    return g.to_svg(m["body"] + m["arcs"] + m["dot"])


WORD = wm.outline()
WX0, WY0, WX1, WY1 = WORD.bounds


def word_scale_h() -> float:
    return MARK_H * WORD_RATIO / (WY1 - WY0)


def svg_doc(w: float, h: float, body: str, title: str, extra: str = "") -> str:
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {num(w)} {num(h)}" '
        f'width="{num(w)}" height="{num(h)}" role="img" aria-labelledby="t">'
        f"<title id=\"t\">{title}</title>{extra}{body}</svg>"
    )


def mark_el(color: str, spec: g.Spec = STD, tf: str = "") -> str:
    t = f' transform="{tf}"' if tf else ""
    return f'<path{t} fill="{color}" fill-rule="evenodd" d="{mark_d(spec)}"/>'


def word_el(color: str, tf: str) -> str:
    return f'<path transform="{tf}" fill="{color}" d="{WORD.d}"/>'


def horizontal(color: str) -> tuple[str, float, float]:
    k = word_scale_h()
    ty = MARK_H / 2 - (WY0 + WY1) / 2 * k
    tx = MARK_W + H_GAP - WX0 * k
    w = tx + WX1 * k
    body = mark_el(color) + word_el(color, f"translate({num(tx)} {num(ty)}) scale({num(k)})")
    return body, w, MARK_H


def stacked(color: str) -> tuple[str, float, float]:
    k = S_WORD_WIDTH / (WX1 - WX0)
    w = S_WORD_WIDTH
    mx = (w - MARK_W) / 2
    ty = MARK_H + S_GAP - WY0 * k
    h = ty + WY1 * k
    body = mark_el(color, tf=f"translate({num(mx)} 0)") + word_el(
        color, f"translate({num(-WX0 * k)} {num(ty)}) scale({num(k)})"
    )
    return body, w, h


def wordmark_only(color: str) -> tuple[str, float, float]:
    k = 1.0
    w = (WX1 - WX0) * k
    h = (WY1 - WY0) * k
    return word_el(color, f"translate({num(-WX0)} {num(-WY0)})"), w, h


def tile(
    size: float,
    bg: str,
    fg: str,
    mark_share: float,
    spec: g.Spec = STD,
    radius: float | None = TILE_RADIUS,
) -> str:
    """Square tile with the mark centred; mark height = mark_share * size."""
    k = size * mark_share / spec.height
    tx = (size - spec.width * k) / 2
    ty = (size - spec.height * k) / 2
    r = f' rx="{num(size * radius)}"' if radius else ""
    mark = mark_el(fg, spec, f"translate({num(tx)} {num(ty)}) scale({num(k)})")
    return f'<rect width="{num(size)}" height="{num(size)}"{r} fill="{bg}"/>' + mark


def pixel_tile() -> str:
    """16 px favicon from the hand-placed pixel map (geometry.PIXEL_16)."""
    rects = "".join(
        f'<rect x="{x}" y="{y}" width="1" height="1"/>'
        for y, row in enumerate(g.PIXEL_16)
        for x, ch in enumerate(row)
        if ch == "#"
    )
    return (
        f'<rect width="16" height="16" rx="{num(16 * TILE_RADIUS)}" fill="{BLACK}"/>'
        f'<g fill="{WHITE}" shape-rendering="crispEdges">{rects}</g>'
    )


# --------------------------------------------------------------------------- SVG set


def build_svgs() -> dict[str, tuple[str, float, float]]:
    out: dict[str, tuple[str, float, float]] = {}
    title = "alotempo"
    for suffix, color in (("", BLACK), ("-white", WHITE)):
        out[f"alotempo-mark{suffix}"] = (mark_el(color), MARK_W, MARK_H)
        out[f"alotempo-mark-small{suffix}"] = (mark_el(color, g.SMALL), g.SMALL.width, g.SMALL.height)
        out[f"alotempo-wordmark{suffix}"] = wordmark_only(color)
        out[f"alotempo-lockup-horizontal{suffix}"] = horizontal(color)
        out[f"alotempo-lockup-stacked{suffix}"] = stacked(color)
    out["alotempo-app-tile"] = (tile(1024, BLACK, WHITE, 0.62), 1024, 1024)
    out["alotempo-app-tile-light"] = (tile(1024, WHITE, BLACK, 0.62), 1024, 1024)
    for name, (body, w, h) in out.items():
        write(f"logo/svg/{name}.svg", svg_doc(w, h, body, title))
    return out


def build_construction() -> None:
    """Construction drawing used in the guidelines."""
    s = STD
    pad = 60
    W, H = s.width + 2 * pad, s.height + 2 * pad
    guide = "#E5484D"
    lines = []
    for y in (s.bezel_end, s.height - s.bezel_end, s.cy):
        lines.append(f'<line x1="{-pad}" x2="{s.width + pad}" y1="{y}" y2="{y}"/>')
    for x in (s.bezel_side, s.width - s.bezel_side, s.cx):
        lines.append(f'<line y1="{-pad}" y2="{s.height + pad}" x1="{x}" x2="{x}"/>')
    circles = "".join(
        f'<circle cx="{s.cx}" cy="{s.cy}" r="{r}"/>' for r in (*s.radii, s.dot)
    )
    rays = "".join(
        f'<line x1="{s.cx}" y1="{s.cy}" x2="{num(g.polar((s.cx, s.cy), 200, a)[0])}" '
        f'y2="{num(g.polar((s.cx, s.cy), 200, a)[1])}"/>'
        for a in (-s.angle, s.angle)
    )
    body = (
        f'<rect x="{-pad}" y="{-pad}" width="{W}" height="{H}" fill="#fff"/>'
        + mark_el("#111111")
        + f'<g fill="none" stroke="{guide}" stroke-width="1.5" stroke-dasharray="6 5">{"".join(lines)}{rays}</g>'
        + f'<g fill="none" stroke="{guide}" stroke-width="1.5">{circles}</g>'
    )
    doc = (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="{-pad} {-pad} {W} {H}" width="{W}" height="{H}" '
        f'role="img" aria-labelledby="t"><title id="t">alotempo mark construction</title>{body}</svg>'
    )
    write("guidelines/construction.svg", doc)


# --------------------------------------------------------------------------- print (PDF/EPS, CMYK)


class OpsPen(BasePen):
    """Collects path operators for PDF or PostScript, flipping y and scaling."""

    def __init__(self, scale: float, height: float, ps: bool) -> None:
        super().__init__(None)
        self.k, self.h, self.ps, self.ops = scale, height, ps, []
        self._start = None

    def _xy(self, p):
        return f"{p[0] * self.k:.3f} {(self.h - p[1]) * self.k:.3f}"

    def _moveTo(self, p):
        self.ops.append(f"{self._xy(p)} {'moveto' if self.ps else 'm'}")

    def _lineTo(self, p):
        self.ops.append(f"{self._xy(p)} {'lineto' if self.ps else 'l'}")

    def _curveToOne(self, a, b, c):
        self.ops.append(f"{self._xy(a)} {self._xy(b)} {self._xy(c)} {'curveto' if self.ps else 'c'}")

    def _closePath(self):
        self.ops.append("closepath" if self.ps else "h")


class TransformedSvgPen:
    """Feeds an SVG path through an affine transform into another pen."""

    def __init__(self, pen, a, b, c, d, e, f):
        from fontTools.pens.transformPen import TransformPen

        self.inner = TransformPen(pen, (a, b, c, d, e, f))

    def __getattr__(self, item):
        return getattr(self.inner, item)


def print_ops(kind: str, ps: bool, mm_height: float) -> tuple[str, float, float]:
    """Return operators and page size (pt) for a print master."""
    if kind == "mark":
        items = [(mark_d(), (1, 0, 0, 1, 0, 0), True)]
        w, h = MARK_W, MARK_H
    elif kind == "lockup-horizontal":
        k = word_scale_h()
        ty = MARK_H / 2 - (WY0 + WY1) / 2 * k
        tx = MARK_W + H_GAP - WX0 * k
        w, h = tx + WX1 * k, MARK_H
        items = [(mark_d(), (1, 0, 0, 1, 0, 0), True), (WORD.d, (k, 0, 0, k, tx, ty), False)]
    else:  # lockup-stacked
        k = S_WORD_WIDTH / (WX1 - WX0)
        w = S_WORD_WIDTH
        mx = (w - MARK_W) / 2
        ty = MARK_H + S_GAP - WY0 * k
        h = ty + WY1 * k
        items = [(mark_d(), (1, 0, 0, 1, mx, 0), True), (WORD.d, (k, 0, 0, k, -WX0 * k, ty), False)]
    pt_per_unit = (mm_height / 25.4 * 72) / h
    ops = []
    for d, tf, evenodd in items:
        pen = OpsPen(pt_per_unit, h, ps)
        parse_path(d, TransformedSvgPen(pen, *tf))
        ops.extend(pen.ops)
        ops.append(("eofill" if ps else "f*") if evenodd else ("fill" if ps else "f"))
    return "\n".join(ops), w * pt_per_unit, h * pt_per_unit


def write_pdf(rel: str, ops: str, w: float, h: float, title: str) -> None:
    content = f"0 0 0 1 k\n{ops}\n".encode()
    objs = [
        b"<< /Type /Catalog /Pages 2 0 R >>",
        b"<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        f"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {w:.3f} {h:.3f}] /TrimBox [0 0 {w:.3f} {h:.3f}] "
        f"/Contents 4 0 R /Resources << >> >>".encode(),
        b"<< /Length " + str(len(content)).encode() + b" >>\nstream\n" + content + b"endstream",
        f"<< /Title ({title}) /Producer (alotempo brand/tools/build.py) >>".encode(),
    ]
    out = bytearray(b"%PDF-1.4\n%\xe2\xe3\xcf\xd3\n")
    offsets = []
    for i, o in enumerate(objs, 1):
        offsets.append(len(out))
        out += f"{i} 0 obj\n".encode() + o + b"\nendobj\n"
    xref = len(out)
    out += f"xref\n0 {len(objs) + 1}\n0000000000 65535 f \n".encode()
    for off in offsets:
        out += f"{off:010d} 00000 n \n".encode()
    out += f"trailer\n<< /Size {len(objs) + 1} /Root 1 0 R /Info 5 0 R >>\nstartxref\n{xref}\n%%EOF\n".encode()
    p = ROOT / rel
    p.parent.mkdir(parents=True, exist_ok=True)
    p.write_bytes(bytes(out))


def write_eps(rel: str, ops: str, w: float, h: float, title: str) -> None:
    doc = (
        "%!PS-Adobe-3.0 EPSF-3.0\n"
        f"%%BoundingBox: 0 0 {math.ceil(w)} {math.ceil(h)}\n"
        f"%%HiResBoundingBox: 0 0 {w:.3f} {h:.3f}\n"
        f"%%Title: {title}\n%%Creator: alotempo brand/tools/build.py\n"
        "%%DocumentProcessColors: Black\n%%LanguageLevel: 2\n%%EndComments\n"
        "gsave\nnewpath\n0 0 0 1 setcmykcolor\n"
        f"{ops}\ngrestore\nshowpage\n%%EOF\n"
    )
    write(rel, doc)


def build_print() -> None:
    sizes = {"mark": 50, "lockup-horizontal": 30, "lockup-stacked": 60}  # mm tall, vector anyway
    for kind, mm in sizes.items():
        ops, w, h = print_ops(kind, False, mm)
        write_pdf(f"logo/print/alotempo-{kind}-k100.pdf", ops, w, h, f"alotempo {kind}")
        ops, w, h = print_ops(kind, True, mm)
        write_eps(f"logo/print/alotempo-{kind}-k100.eps", ops, w, h, f"alotempo {kind}")


# --------------------------------------------------------------------------- motion

INTRO = 1.6  # seconds
LOOP = 2.4
EASE_OUT = "cubic-bezier(.22,1,.36,1)"
EASE_BACK = "cubic-bezier(.34,1.56,.64,1)"


def intro_times():
    body = (0.0, 0.45)
    dot = (0.30, 0.65)
    arcs = [(0.50 + 0.15 * i, 0.90 + 0.15 * i) for i in range(len(STD.radii))]
    return body, dot, arcs


def loop_keys(i: int):
    """Opacity keyframes (time s, value) for arc i in the signal loop."""
    t0 = 0.15 + 0.22 * i
    return [(0, 0.18), (t0, 0.18), (t0 + 0.3, 1), (1.85, 1), (2.25, 0.18), (LOOP, 0.18)]


def lockup_slide() -> float:
    """Distance from the centred mark to its place in the horizontal lockup."""
    _, w, _ = horizontal(BLACK)
    return (w - MARK_W) / 2


def motion_svg(color: str, mode: str, with_word: bool = False) -> tuple[str, float, float]:
    m = g.mark_paths(STD)
    origin = f"{num(STD.cx)}px {num(STD.cy)}px"
    css = [
        ".m{transform-box:view-box}",
        f".b{{transform-origin:{num(MARK_W / 2)}px {num(MARK_H / 2)}px}}",
        f".d,.a{{transform-origin:{origin}}}",
    ]
    if mode == "intro":
        (b0, b1), (d0, d1), arcs = intro_times()
        css += [
            "@keyframes fb{from{opacity:0;transform:scale(.92)}to{opacity:1;transform:none}}",
            "@keyframes fd{from{transform:scale(0)}to{transform:none}}",
            "@keyframes fa{from{opacity:0;transform:scale(.6)}to{opacity:1;transform:none}}",
            f".b{{animation:fb {b1 - b0}s {EASE_OUT} {b0}s both}}",
            f".d{{animation:fd {d1 - d0:.2f}s {EASE_BACK} {d0}s both}}",
        ]
        for i, (a0, a1) in enumerate(arcs):
            css.append(f".a{i}{{animation:fa {a1 - a0:.2f}s {EASE_OUT} {a0:.2f}s both}}")
        if with_word:
            # The mark plays centred, then slides into the lockup as the wordmark arrives.
            s0 = arcs[-1][1] + 0.05
            css += [
                f"@keyframes fs{{from{{transform:translateX({num(lockup_slide())}px)}}to{{transform:none}}}}",
                "@keyframes fw{from{opacity:0;transform:translateX(-40px)}to{opacity:1;transform:none}}",
                f".s{{animation:fs .7s cubic-bezier(.65,0,.35,1) {s0:.2f}s both}}",
                f".w{{animation:fw .6s {EASE_OUT} {s0 + 0.42:.2f}s both}}",
            ]
    else:
        for i in range(len(STD.radii)):
            keys = loop_keys(i)
            frames = "".join(f"{t / LOOP * 100:.2f}%{{opacity:{v}}}" for t, v in keys)
            css.append(f"@keyframes l{i}{{{frames}}}")
            css.append(f".a{i}{{animation:l{i} {LOOP}s linear infinite}}")
    css.append("@media (prefers-reduced-motion:reduce){.m{animation:none!important}}")
    parts = [
        f'<path class="m b" fill="{color}" fill-rule="evenodd" d="{g.to_svg(m["body"])}"/>',
        f'<path class="m d" fill="{color}" d="{g.to_svg(m["dot"])}"/>',
    ]
    for i, a in enumerate(m["arcs"]):
        parts.append(f'<path class="m a a{i}" fill="{color}" d="{g.to_svg([a])}"/>')
    w, h = MARK_W, MARK_H
    if with_word:
        parts = [f'<g class="m s">{"".join(parts)}</g>']
        k = word_scale_h()
        ty = MARK_H / 2 - (WY0 + WY1) / 2 * k
        tx = MARK_W + H_GAP - WX0 * k
        w = tx + WX1 * k
        parts.append(
            f'<g class="m w"><path transform="translate({num(tx)} {num(ty)}) scale({num(k)})" '
            f'fill="{color}" d="{WORD.d}"/></g>'
        )
    style = f"<style>{''.join(css)}</style>"
    return style + "".join(parts), w, h


def build_motion_svgs() -> None:
    for suffix, color in (("", BLACK), ("-white", WHITE)):
        for mode in ("intro", "loop"):
            body, w, h = motion_svg(color, mode)
            write(f"motion/alotempo-mark-{mode}{suffix}.svg", svg_doc(w, h, body, "alotempo"))
        body, w, h = motion_svg(color, "intro", with_word=True)
        write(f"motion/alotempo-lockup-intro{suffix}.svg", svg_doc(w, h, body, "alotempo"))


# Lottie ---------------------------------------------------------------------

FPS = 60


def _kf(t, s, ease=(0.22, 1, 0.36, 1), last=False):
    k = {"t": round(t * FPS, 3), "s": s}
    if not last:
        dims = len(s)
        k["o"] = {"x": [ease[0]] * dims, "y": [ease[1]] * dims}
        k["i"] = {"x": [ease[2]] * dims, "y": [ease[3]] * dims}
    return k


def _static(v):
    return {"a": 0, "k": v}


def _layer(ind, name, shapes, rgba, op, anchor, scale=None, opacity=None, evenodd=False):
    it = [{"ty": "sh", "nm": f"{name} {n}", "ks": _static(sh)} for n, sh in enumerate(shapes)]
    it.append({"ty": "fl", "nm": "Fill", "c": _static(rgba), "o": _static(100), "r": 2 if evenodd else 1})
    it.append(
        {
            "ty": "tr",
            "p": _static([0, 0]),
            "a": _static([0, 0]),
            "s": _static([100, 100]),
            "r": _static(0),
            "o": _static(100),
        }
    )
    return {
        "ddd": 0,
        "ind": ind,
        "ty": 4,
        "nm": name,
        "sr": 1,
        "ks": {
            "o": opacity or _static(100),
            "r": _static(0),
            "p": _static([anchor[0], anchor[1], 0]),
            "a": _static([anchor[0], anchor[1], 0]),
            "s": scale or _static([100, 100, 100]),
        },
        "ao": 0,
        "shapes": [{"ty": "gr", "nm": name, "it": it, "np": len(it) - 2}],
        "ip": 0,
        "op": op,
        "st": 0,
        "bm": 0,
    }


def lottie(color: str, mode: str) -> dict:
    rgba = [1, 1, 1, 1] if color == WHITE else [0, 0, 0, 1]
    m = g.mark_paths(STD)
    dur = INTRO if mode == "intro" else LOOP
    op = round(dur * FPS)
    centre = (STD.cx, STD.cy)
    mid = (MARK_W / 2, MARK_H / 2)
    layers = []
    if mode == "intro":
        (b0, b1), (d0, d1), arcs = intro_times()
        for i, (a0, a1) in reversed(list(enumerate(arcs))):
            layers.append(
                _layer(
                    len(layers) + 1,
                    f"arc {i + 1}",
                    [g.to_lottie_shape(m["arcs"][i])],
                    rgba,
                    op,
                    centre,
                    scale={"a": 1, "k": [_kf(a0, [60, 60, 100]), _kf(a1, [100, 100, 100], last=True)]},
                    opacity={"a": 1, "k": [_kf(a0, [0]), _kf(a1, [100], last=True)]},
                )
            )
        layers.append(
            _layer(
                len(layers) + 1,
                "dot",
                [g.to_lottie_shape(m["dot"][0])],
                rgba,
                op,
                centre,
                scale={
                    "a": 1,
                    "k": [_kf(d0, [0, 0, 100], ease=(0.34, 1.56, 0.64, 1)), _kf(d1, [100, 100, 100], last=True)],
                },
            )
        )
        layers.append(
            _layer(
                len(layers) + 1,
                "phone",
                [g.to_lottie_shape(p) for p in m["body"]],
                rgba,
                op,
                mid,
                scale={"a": 1, "k": [_kf(b0, [92, 92, 100]), _kf(b1, [100, 100, 100], last=True)]},
                opacity={"a": 1, "k": [_kf(b0, [0]), _kf(b1, [100], last=True)]},
                evenodd=True,
            )
        )
    else:
        for i in reversed(range(len(STD.radii))):
            keys = loop_keys(i)
            ks = [_kf(t, [v * 100], ease=(0.33, 0, 0.67, 1), last=(n == len(keys) - 1)) for n, (t, v) in enumerate(keys)]
            layers.append(
                _layer(len(layers) + 1, f"arc {i + 1}", [g.to_lottie_shape(m["arcs"][i])], rgba, op, centre, opacity={"a": 1, "k": ks})
            )
        layers.append(_layer(len(layers) + 1, "dot", [g.to_lottie_shape(m["dot"][0])], rgba, op, centre))
        layers.append(
            _layer(len(layers) + 1, "phone", [g.to_lottie_shape(p) for p in m["body"]], rgba, op, mid, evenodd=True)
        )
    return {
        "v": "5.7.4",
        "fr": FPS,
        "ip": 0,
        "op": op,
        "w": int(MARK_W),
        "h": int(MARK_H),
        "nm": f"alotempo mark {mode}",
        "ddd": 0,
        "assets": [],
        "layers": layers,
        "markers": [],
    }


def build_lottie() -> None:
    for suffix, color in (("", BLACK), ("-white", WHITE)):
        for mode in ("intro", "loop"):
            data = lottie(color, mode)
            write(f"motion/alotempo-mark-{mode}{suffix}.lottie.json", json.dumps(data, separators=(",", ":")))


# --------------------------------------------------------------------------- web: favicon, manifest, fonts


def build_web() -> None:
    # SVG favicon: small optical size on the black tile.
    write("favicon/favicon.svg", svg_doc(64, 64, tile(64, BLACK, WHITE, 26 / 32, g.SMALL), "alotempo"))
    manifest = {
        "name": "alotempo",
        "short_name": "alotempo",
        "icons": [
            {"src": "/icon-192.png", "sizes": "192x192", "type": "image/png", "purpose": "any"},
            {"src": "/icon-512.png", "sizes": "512x512", "type": "image/png", "purpose": "any"},
            {"src": "/icon-maskable-192.png", "sizes": "192x192", "type": "image/png", "purpose": "maskable"},
            {"src": "/icon-maskable-512.png", "sizes": "512x512", "type": "image/png", "purpose": "maskable"},
        ],
        "theme_color": "#000000",
        "background_color": "#FFFFFF",
        "display": "standalone",
    }
    write("favicon/site.webmanifest", json.dumps(manifest, indent=2))


UNICODES = (
    "U+0000-00FF,U+0100-017F,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0300-0301,"
    "U+0303-0304,U+0306-0308,U+030A-030C,U+0323,U+0327-0328,U+2000-206F,U+20AC,U+20BA,U+2122,"
    "U+2190-2193,U+2212,U+2215,U+FEFF,U+FFFD"
)


def build_fonts() -> None:
    for src, style in (("PlusJakartaSans[wght].ttf", "normal"), ("PlusJakartaSans-Italic[wght].ttf", "italic")):
        out = ROOT / "fonts" / src.replace(".ttf", "-latin-ext.woff2")
        opts = subset.Options()
        opts.flavor = "woff2"
        opts.layout_features = ["*"]
        opts.name_IDs = ["*"]
        opts.notdef_outline = True
        font = subset.load_font(str(ROOT / "fonts" / src), opts)
        sub = subset.Subsetter(opts)
        sub.populate(unicodes=subset.parse_unicodes(UNICODES))
        sub.subset(font)
        subset.save_font(font, str(out), opts)
    css = ["/* Plus Jakarta Sans, SIL OFL 1.1 (see OFL.txt). Self-hosted: no third-party font CDN (ADR-0019). */"]
    for style, fname in (("normal", "PlusJakartaSans[wght]-latin-ext.woff2"), ("italic", "PlusJakartaSans-Italic[wght]-latin-ext.woff2")):
        css.append(
            "@font-face {\n"
            "  font-family: \"Plus Jakarta Sans\";\n"
            f"  font-style: {style};\n"
            "  font-weight: 200 800;\n"
            "  font-display: swap;\n"
            f"  src: url(\"{fname.replace('[', '%5B').replace(']', '%5D')}\") format(\"woff2\");\n"
            f"  unicode-range: {UNICODES.replace(',', ', ')};\n"
            "}"
        )
    css.append(
        ":root {\n"
        "  --font-brand: \"Plus Jakarta Sans\", ui-sans-serif, system-ui, -apple-system, \"Segoe UI\", Roboto, sans-serif;\n"
        "}"
    )
    write("fonts/fonts.css", "\n\n".join(css))


# --------------------------------------------------------------------------- raster jobs


def jobs(svgs: dict[str, tuple[str, float, float]]) -> list[dict]:
    J: list[dict] = []

    def add(out, body, vw, vh, w, h, bg=None):
        J.append({"out": out, "svg": svg_doc(vw, vh, body, "alotempo").replace(
            f'width="{num(vw)}" height="{num(vh)}"', f'width="{w}" height="{h}"'), "w": w, "h": h, "bg": bg})

    # Logo PNGs (transparent), by height.
    for name in ("alotempo-mark", "alotempo-mark-white"):
        body, vw, vh = svgs[name]
        for hpx in (256, 512, 1024):
            add(f"logo/png/{name}-{hpx}.png", body, vw, vh, round(vw * hpx / vh), hpx)
    for name in ("alotempo-lockup-horizontal", "alotempo-lockup-horizontal-white"):
        body, vw, vh = svgs[name]
        for hpx in (64, 128, 256, 512):
            add(f"logo/png/{name}-{hpx}.png", body, vw, vh, round(vw * hpx / vh), hpx)
    for name in ("alotempo-lockup-stacked", "alotempo-lockup-stacked-white", "alotempo-wordmark", "alotempo-wordmark-white"):
        body, vw, vh = svgs[name]
        for wpx in (512, 1024):
            add(f"logo/png/{name}-{wpx}w.png", body, vw, vh, wpx, round(vh * wpx / vw))

    # Favicons: small optical size on the black tile.
    add("favicon/favicon-16.png", pixel_tile(), 16, 16, 16, 16)
    for px in (32, 48):
        add(f"favicon/favicon-{px}.png", tile(px, BLACK, WHITE, 26 / 32, g.SMALL), px, px, px, px)
    add("favicon/apple-touch-icon.png", tile(180, BLACK, WHITE, 0.62, radius=None), 180, 180, 180, 180)
    for px in (192, 512):
        add(f"favicon/icon-{px}.png", tile(px, BLACK, WHITE, 0.62), px, px, px, px)
        # Maskable: full-bleed background, mark inside the 80 % safe circle.
        add(f"favicon/icon-maskable-{px}.png", tile(px, BLACK, WHITE, 0.50, radius=None), px, px, px, px)

    # App stores.
    add("app/ios-app-icon-1024.png", tile(1024, BLACK, WHITE, 0.62, radius=None), 1024, 1024, 1024, 1024, "#000000")
    add("app/android-play-icon-512.png", tile(512, BLACK, WHITE, 0.62, radius=None), 512, 512, 512, 512, "#000000")
    # Android adaptive icon (432 px = 108 dp at xxxhdpi); mark inside the 66 dp safe zone.
    k = 432 * 0.40 / MARK_H
    fg = mark_el(WHITE, tf=f"translate({num((432 - MARK_W * k) / 2)} {num((432 - MARK_H * k) / 2)}) scale({num(k)})")
    add("app/android-adaptive-foreground-432.png", fg, 432, 432, 432, 432)
    add("app/android-adaptive-background-432.png", f'<rect width="432" height="432" fill="{BLACK}"/>', 432, 432, 432, 432)
    add("app/android-adaptive-monochrome-432.png", fg, 432, 432, 432, 432)

    # Social.
    def lockup_on(w, h, bg, fg, share_w=None, share_h=None, stacked_=False):
        body, vw, vh = (stacked if stacked_ else horizontal)(fg)
        k = (w * share_w / vw) if share_w else (h * share_h / vh)
        tx, ty = (w - vw * k) / 2, (h - vh * k) / 2
        return f'<rect width="{w}" height="{h}" fill="{bg}"/><g transform="translate({num(tx)} {num(ty)}) scale({num(k)})">{body}</g>'

    for theme, bg, fg in (("light", WHITE, BLACK), ("dark", BLACK, WHITE)):
        add(f"social/og-image-1200x630-{theme}.png", lockup_on(1200, 630, bg, fg, share_w=0.50), 1200, 630, 1200, 630, bg)
        add(f"social/x-header-1500x500-{theme}.png", lockup_on(1500, 500, bg, fg, share_h=0.28), 1500, 500, 1500, 500, bg)
        add(f"social/linkedin-banner-1584x396-{theme}.png", lockup_on(1584, 396, bg, fg, share_h=0.34), 1584, 396, 1584, 396, bg)
    add("social/avatar-400x400.png", tile(400, BLACK, WHITE, 0.56, radius=None), 400, 400, 400, 400, "#000000")

    # E-mail signature (2x assets; display at half size).
    body, vw, vh = svgs["alotempo-lockup-horizontal"]
    add("email/alotempo-signature-lockup@2x.png", body, vw, vh, round(vw * 64 / vh), 64)
    add("email/alotempo-signature-mark@2x.png", tile(96, BLACK, WHITE, 0.62), 96, 96, 96, 96)
    return J


def main() -> None:
    svgs = build_svgs()
    build_construction()
    build_print()
    build_motion_svgs()
    build_lottie()
    build_web()
    build_fonts()
    build_dir = ROOT / "build"
    build_dir.mkdir(exist_ok=True)
    (build_dir / "render-jobs.json").write_text(json.dumps(jobs(svgs)))


if __name__ == "__main__":
    main()
