"""Construction geometry of the alotempo mark.

The mark is built on a 320 x 550 unit grid (phone body) so that every
measurement is a whole number and the artwork is perfectly symmetrical.
Every curve is stored as straight lines and cubic Bezier segments so the
same geometry feeds SVG, PDF and Lottie output without re-tracing.

Grid (units):
  body 320 x 550, corner radius 44
  side bezel 25, top and bottom bezel 72 (screen 270 x 406)
  notch: 120 wide at the edge, 54 wide at the floor, 12 deep, top and bottom
  signal centre (160, 353); dot radius 24
  arcs: stroke 26 (gap between arcs = stroke), radii 63 / 115 / 167,
        +/-40 degrees from vertical, round caps
"""

from __future__ import annotations

import math
from dataclasses import dataclass, field

Point = tuple[float, float]


@dataclass(frozen=True)
class Spec:
    """One optical size of the mark. All values in grid units."""

    width: float = 320
    height: float = 550
    corner: float = 44
    bezel_side: float = 25
    bezel_end: float = 72
    notch_outer: float = 60  # half-width of the notch at the edge
    notch_inner: float = 27  # half-width of the notch floor
    notch_depth: float = 12
    cx: float = 160
    cy: float = 353
    stroke: float = 26
    radii: tuple[float, ...] = (63, 115, 167)
    dot: float = 24
    angle: float = 40


# Standard mark: used from 32 px (screen) / 8 mm (print) upwards.
STANDARD = Spec()

# Small optical size: used from 17 to 31 px and for the SVG favicon. Drawn so
# that at 32 px (mark 26 px tall) every edge lands on the pixel grid: 2 px
# side bezels, 3 px end bezels, 2 px arcs and gaps, a 4 px dot, no notch,
# and a slightly wider body so the outer arc clears the bezel.
_P32 = 550 / 26
SMALL = Spec(
    width=18 * _P32,
    corner=3 * _P32,
    bezel_side=2 * _P32,
    bezel_end=3 * _P32,
    notch_depth=0,
    cx=9 * _P32,
    cy=18 * _P32,
    stroke=2 * _P32,
    radii=(5 * _P32, 9 * _P32),
    dot=2 * _P32,
    angle=36,
)

# Extra-small size: the 16 px favicon is hand-placed on the pixel grid,
# because no outline survives anti-aliasing at that size. "#" = mark pixel.
PIXEL_16 = (
    "................",
    "....########....",
    "...##########...",
    "...#........#...",
    "...#........#...",
    "...#..####..#...",
    "...#.#....#.#...",
    "...#...##...#...",
    "...#..#..#..#...",
    "...#........#...",
    "...#...##...#...",
    "...#...##...#...",
    "...#........#...",
    "...##########...",
    "....########....",
    "................",
)


@dataclass
class SubPath:
    start: Point
    segs: list[tuple] = field(default_factory=list)  # ("L", p) | ("C", c1, c2, p)

    @property
    def end(self) -> Point:
        return self.segs[-1][-1] if self.segs else self.start

    def line(self, p: Point) -> "SubPath":
        self.segs.append(("L", p))
        return self

    def curve(self, c1: Point, c2: Point, p: Point) -> "SubPath":
        self.segs.append(("C", c1, c2, p))
        return self

    def arc(self, centre: Point, r: float, phi0: float, phi1: float) -> "SubPath":
        """Circular arc, angles in degrees clockwise from 12 o'clock (y down)."""
        n = max(1, math.ceil(abs(phi1 - phi0) / 90 - 1e-9))
        step = (phi1 - phi0) / n
        for i in range(n):
            a0 = math.radians(phi0 + step * i)
            a1 = math.radians(phi0 + step * (i + 1))
            k = 4 / 3 * math.tan((a1 - a0) / 4)
            p0 = polar(centre, r, math.degrees(a0))
            p1 = polar(centre, r, math.degrees(a1))
            c1 = (p0[0] + k * r * math.cos(a0), p0[1] + k * r * math.sin(a0))
            c2 = (p1[0] - k * r * math.cos(a1), p1[1] - k * r * math.sin(a1))
            self.curve(c1, c2, p1)
        return self


def polar(centre: Point, r: float, deg: float) -> Point:
    t = math.radians(deg)
    return (centre[0] + r * math.sin(t), centre[1] - r * math.cos(t))


def body(s: Spec) -> list[SubPath]:
    """Outer phone silhouette plus the screen cut-out (fill with even-odd)."""
    W, H, r, d = s.width, s.height, s.corner, s.notch_depth
    cx = s.width / 2
    a, b = cx - s.notch_outer, cx - s.notch_inner
    c, e = cx + s.notch_inner, cx + s.notch_outer
    m, n = (a + b) / 2, (c + e) / 2
    p = SubPath((r, 0))
    if d:
        p.line((a, 0)).curve((m, 0), (m, d), (b, d)).line((c, d)).curve((n, d), (n, 0), (e, 0))
    p.line((W - r, 0)).arc((W - r, r), r, 0, 90)
    p.line((W, H - r)).arc((W - r, H - r), r, 90, 180)
    if d:
        p.line((e, H)).curve((n, H), (n, H - d), (c, H - d)).line((b, H - d)).curve(
            (m, H - d), (m, H), (a, H)
        )
    p.line((r, H)).arc((r, H - r), r, 180, 270)
    p.line((0, r)).arc((r, r), r, 270, 360)
    bs, be = s.bezel_side, s.bezel_end
    hole = SubPath((bs, be)).line((bs, H - be)).line((W - bs, H - be)).line((W - bs, be)).line((bs, be))
    return [p, hole]


def signal_arc(s: Spec, radius: float) -> SubPath:
    """One signal arc as a filled outline with round caps."""
    h = s.stroke / 2
    centre = (s.cx, s.cy)
    q_end = polar(centre, radius, s.angle)
    q_start = polar(centre, radius, -s.angle)
    p = SubPath(polar(centre, radius + h, -s.angle))
    p.arc(centre, radius + h, -s.angle, s.angle)
    p.arc(q_end, h, s.angle, s.angle + 180)
    p.arc(centre, radius - h, s.angle, -s.angle)
    p.arc(q_start, h, -s.angle + 180, -s.angle + 360)
    return p


def signal_arc_centreline(s: Spec, radius: float) -> SubPath:
    centre = (s.cx, s.cy)
    return SubPath(polar(centre, radius, -s.angle)).arc(centre, radius, -s.angle, s.angle)


def dot(s: Spec) -> SubPath:
    return SubPath((s.cx, s.cy - s.dot)).arc((s.cx, s.cy), s.dot, 0, 360)


def num(v: float) -> str:
    v = round(v, 3)
    if v == int(v):
        return str(int(v))
    return f"{v:.3f}".rstrip("0").rstrip(".")


def to_svg(paths: list[SubPath]) -> str:
    out = []
    for p in paths:
        cmd = [f"M{num(p.start[0])} {num(p.start[1])}"]
        for seg in p.segs:
            if seg[0] == "L":
                cmd.append(f"L{num(seg[1][0])} {num(seg[1][1])}")
            else:
                _, c1, c2, q = seg
                cmd.append(
                    f"C{num(c1[0])} {num(c1[1])} {num(c2[0])} {num(c2[1])} {num(q[0])} {num(q[1])}"
                )
        cmd.append("Z")
        out.append("".join(cmd))
    return "".join(out)


def to_lottie_shape(p: SubPath, closed: bool = True, dx: float = 0, dy: float = 0) -> dict:
    """Lottie bezier shape: vertices plus relative in/out tangents."""
    verts = [p.start]
    ins: list[Point] = [(0, 0)]
    outs: list[Point] = []
    for seg in p.segs:
        if seg[0] == "L":
            outs.append((0, 0))
            verts.append(seg[1])
            ins.append((0, 0))
        else:
            _, c1, c2, q = seg
            prev = verts[-1]
            outs.append((c1[0] - prev[0], c1[1] - prev[1]))
            verts.append(q)
            ins.append((c2[0] - q[0], c2[1] - q[1]))
    outs.append((0, 0))
    if closed and len(verts) > 1 and math.dist(verts[0], verts[-1]) < 1e-6:
        # Closing vertex duplicates the start: fold its in-tangent onto the start.
        ins[0] = ins[-1]
        verts.pop()
        ins.pop()
        outs.pop()
    r3 = lambda pt: [round(pt[0] + dx, 3), round(pt[1] + dy, 3)]  # noqa: E731
    r3t = lambda pt: [round(pt[0], 3), round(pt[1], 3)]  # noqa: E731
    return {
        "c": closed,
        "v": [r3(v) for v in verts],
        "i": [r3t(v) for v in ins],
        "o": [r3t(v) for v in outs],
    }


def mark_paths(s: Spec = STANDARD) -> dict[str, list[SubPath]]:
    return {
        "body": body(s),
        "arcs": [signal_arc(s, r) for r in s.radii],
        "dot": [dot(s)],
    }
