---
status: accepted
date: 2026-12-12
deciders: Serhat Narin (owner, chose the logo concept); Claude (engineering authority delegated by the owner, 2026-12-12) for geometry, typeface and bundle
---

# ADR-0029: Platform brand identity: logo, typeface and brand bundle

## Context and problem statement

alotempo needs a platform identity for the website, the Platform Console, app stores, documents and social profiles. On 2026-12-12 the owner chose a logo concept: a phone outline with a Wi-Fi signal inside it, black on white. The supplied artwork was an AI-generated raster image, which cannot be used as a logo: it is not vector, not exactly symmetrical, and has no small-size, print, motion or lockup variants.

The owner also asked for free, easy-to-get typefaces that suit the logo and the website. Turkish is a launch language (rulebook 10), so the typeface must render İ ı Ş ş Ğ ğ correctly, including Turkish casing. Fonts must be self-hosted (ADR-0019: no third-party font CDNs).

This identity is the platform brand only; tenants use their own brand kit (ADR-0019).

## Decision drivers

- One source of truth that regenerates every format, so no file drifts from the geometry.
- Legibility from a 16 px favicon to a billboard; print in pure black (K100).
- Accessibility: motion must respect reduced-motion settings; contrast rules from WCAG 2.2.
- Typeface: open licence for commercial use and redistribution, complete Turkish support, small web payload, a tone that matches the rounded geometry of the mark.

## Considered options

Logo production:
1. Auto-trace the supplied image.
2. Hand-draw in a design tool and export files manually.
3. Define the geometry in code (`brand/tools/geometry.py`) and generate every asset from it.

Typeface (all SIL OFL 1.1, all with full Turkish coverage and `locl` features, checked on the font files):
1. Plus Jakarta Sans: geometric with open, round counters; variable 200 to 800 with italics; 41 KB WOFF2 per style (Latin + Latin Extended).
2. Inter: neutral, closest free match to the Apple system font, superb for dense UI; about 129 KB per style.
3. Manrope: geometric-grotesk, wider and more technical; about 29 KB per style.
4. Figtree and Geist were also reviewed; both are good but less distinctive at wordmark size.

## Decision outcome

- **Logo: option 3.** The mark is rebuilt on a 320 × 550 unit grid (symmetrical, true circle arcs, gap between signal arcs equal to the stroke). Two further optical sizes exist for small screens (17 to 31 px, pixel-fitted at 32 px; and a hand-placed 16 px favicon). `brand/tools/build.sh` produces SVG, PNG, CMYK PDF and EPS, favicons and manifest, app icons, social and e-mail images, animated SVG, Lottie and video renders. Print masters are written directly as K100 vectors, not colour-converted.
- **Typeface: Plus Jakarta Sans** for the wordmark (Bold 700, −1.2 % tracking, outlined) and the website, self-hosted from `brand/fonts/`. Its round forms echo the round caps and dot of the mark. Inter and Manrope stay acceptable alternatives and join Plus Jakarta Sans in the tenant font list.
- **Colour:** black and white only for now; an accent colour, if any, comes with the website design in a new ADR.
- **Motion:** intro (once) and signal loop (waiting states); static under `prefers-reduced-motion`.

Guidelines: `brand/README.md`.

### Consequences

- Good: every file is reproducible from Git (rulebook 00, principle 6); a change to the geometry or wordmark is one edit and one rebuild.
- Good: no licence cost or risk for the typeface; no third-party font requests.
- Good: crisp favicons at 16 and 32 px, and print files any printer accepts.
- Bad: designers cannot tweak exported files by hand; changes go through the generator (intentional).
- Neutral: the logo concept came from an AI image generator; the shipped artwork is a new, hand-constructed geometric drawing. A trademark search and filing for the name and mark remain an owner decision (see rulebook 11 and the EU ALTEMPO risk noted on 2026-12-12).
