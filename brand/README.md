# alotempo brand bundle · Marka paketi

The platform brand of alotempo (SellTickets Ltd). Decision record: [ADR-0029](../docs/adr/0029-platform-brand-identity.md).

This is the **platform** brand only. Tenants run alotempo under their own brand kit ([ADR-0019](../docs/adr/0019-tenant-white-label-branding.md)); nothing here may appear on a tenant-branded surface except the optional "Powered by alotempo" badge.

Bu paket yalnızca alotempo platform markasıdır. Kiracılar (çağrı merkezleri) kendi marka kitlerini kullanır; kiracı ekranlarında yalnızca isteğe bağlı "Powered by alotempo" rozeti görünebilir.

## The mark · Logo

A phone with a signal inside it: agents connected from anywhere. Redrawn by hand from the owner's chosen concept on a 320 × 550 unit grid, perfectly symmetrical, with every curve a true circle arc:

| Element | Units |
| --- | --- |
| Body | 320 × 550, corner radius 44 |
| Bezels | 25 at the sides, 72 at top and bottom (screen 270 × 406) |
| Notches | 120 wide at the edge, 54 at the floor, 12 deep, top and bottom |
| Signal | centre (160, 353); dot radius 24; three arcs of radius 63 / 115 / 167, stroke 26, ±40°, round caps |
| Rhythm | gap between arcs = stroke width = 26 |

Construction drawing: [guidelines/construction.svg](guidelines/construction.svg). Source of truth: [tools/geometry.py](tools/geometry.py). Never redraw, trace or edit the files by hand; change the geometry and rebuild.

### Optical sizes

| Size on screen | Use |
| --- | --- |
| 32 px tall and up | Standard mark (`alotempo-mark*.svg`) |
| 17 to 31 px | Small mark (`alotempo-mark-small*.svg`): heavier bezels, two arcs, no notch, pixel-fitted at 32 px |
| 16 px | Hand-placed pixel favicon (`favicon/favicon-16.png`, inside `favicon.ico`) |

## Files · Dosyalar

| Folder | Contents |
| --- | --- |
| `logo/svg/` | Mark, small mark, wordmark, horizontal and stacked lockups, each in black and white; app tile (white on black, and black on white) |
| `logo/png/` | Transparent PNGs of the above at several sizes |
| `logo/print/` | Print masters as PDF and EPS, CMYK 0/0/0/100 (K100), pure vector, no RGB |
| `motion/` | Animated SVG (intro and signal loop), Lottie JSON, and MP4 / WebM / GIF renders in `motion/renders/` |
| `favicon/` | `favicon.ico` (16/32/48), `favicon.svg`, PNG 16 to 512, `apple-touch-icon.png`, maskable PWA icons, `site.webmanifest` |
| `app/` | iOS 1024 icon, Google Play 512 icon, Android adaptive icon layers (foreground, background, monochrome) |
| `social/` | Open Graph 1200 × 630, X header 1500 × 500, LinkedIn banner 1584 × 396 (light and dark), avatar 400 × 400 |
| `email/` | E-mail signature lockup and mark at 2× (display at half the pixel size) |
| `fonts/` | Plus Jakarta Sans variable fonts (TTF, and WOFF2 subset for the web), `fonts.css`, licence |
| `tools/` | The generator that builds everything above |

### Website head snippet

```html
<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">
<meta name="theme-color" content="#000000">
<meta property="og:image" content="https://alotempo.com/og-image-1200x630-light.png">
```

## Colour · Renk

The brand is black and white. No brand accent colour is defined yet; one will be added by a new ADR when the website design starts.

| Name | Screen | Print |
| --- | --- | --- |
| Black | `#000000` | CMYK 0/0/0/100 (K100) for the logo. Use rich black (for example 60/40/40/100) only for large solid backgrounds, never for the logo or small type. |
| White | `#FFFFFF` | Paper, or knockout |

Use the black mark on light backgrounds and the white mark on dark backgrounds or photography with enough contrast (at least 3:1 against the background, WCAG 2.2 non-text contrast). The screen of the phone is always a cut-out: it shows the background, never a third colour.

## Lockups · Logo yerleşimleri

- **Horizontal** (default): mark plus wordmark; the wordmark's ascender-to-descender height is 44 % of the mark height and it sits 0.4 mark-widths to the right.
- **Stacked**: for square and tall spaces; the wordmark is three mark-widths wide.
- **Mark only**: app icons, favicons, avatars, and anywhere the name is already present.
- **Wordmark only**: running text headers where the mark already appears nearby.

The wordmark is always lowercase `alotempo`, set in Plus Jakarta Sans Bold (700) with −1.2 % tracking and shipped as outlines. Do not retype it.

## Clear space and minimum size · Boşluk ve en küçük boyut

- **Clear space:** keep one quarter of the mark height free on every side of the mark or of any lockup. Nothing (text, edges, other logos) enters it.
- **Minimum size, screen:** mark 16 px tall (using the matching optical size); horizontal lockup 32 px tall; stacked lockup 64 px tall.
- **Minimum size, print:** mark 6 mm tall; horizontal lockup 6 mm tall; stacked lockup 15 mm tall.

## Do not · Yapılmaz

Do not stretch, rotate, outline, add shadows or gradients, recolour parts of the mark, fill the screen, change the number of arcs, rearrange the lockup, retype the wordmark, place the logo on busy backgrounds without contrast, or put the platform logo on a tenant-branded surface.

## Motion · Hareket

| File | What it does |
| --- | --- |
| `motion/alotempo-mark-intro*.svg` / `.lottie.json` | The phone appears, the dot pops, the three arcs open outward (1.6 s, plays once) |
| `motion/alotempo-mark-loop*.svg` / `.lottie.json` | The arcs light up one after another (2.4 s loop): loading and "connecting" states |
| `motion/alotempo-lockup-intro*.svg` | The mark intro, then the mark slides left as the wordmark arrives (about 2.5 s) |
| `motion/renders/` | MP4 (H.264) and WebM (VP9) at 1080 px, GIF at 480 px, a transparent WebM, and 1920 × 1080 lockup intros |

The animated SVG files honour `prefers-reduced-motion: reduce` and show the finished, static logo instead (WCAG 2.2, criterion 2.3.3). In code, respect the same setting before playing Lottie or video. Do not loop the intro; the loop is for waiting states only.

## Typography · Yazı tipi

**Brand typeface: Plus Jakarta Sans** (SIL Open Font License 1.1, free for commercial use, on Google Fonts). Used for the wordmark and the website. Full Turkish support (İ ı Ş ş Ğ ğ Ç ç Ö ö Ü ü, Turkish locale casing, the ₺ sign), a variable weight axis 200 to 800 with italics, and a 41 KB WOFF2 per style for Latin and Latin Extended.

Self-host it with [fonts/fonts.css](fonts/fonts.css); never load it from a third-party font CDN (privacy, ADR-0019). Suggested scale for the website: headlines 600 to 700 with −1 % to −2 % tracking; body 400 at 16 to 18 px with 1.5 line height.

Alternatives that were considered and are also suitable (all OFL, all with full Turkish support): **Inter** (the closest free match to the Apple system font, best for dense interfaces; heavier, about 129 KB per style) and **Manrope** (more technical, wider; about 29 KB). All three are offered in the tenant font list for white-label workspaces.

## Rebuild · Yeniden üretme

```bash
python3 -m pip install -r brand/tools/requirements.txt
(cd brand/tools && npm ci)   # Playwright, if not already installed
brand/tools/build.sh
```

Requires Python 3.11+, Node 20+, Chromium for Playwright, ffmpeg and ImageMagick. The build is deterministic for the vectors, print files, Lottie and fonts; raster and video files may differ by a few bytes between encoder versions.

## Licences · Lisanslar

The alotempo logo and wordmark are the property of SellTickets Ltd. Plus Jakarta Sans is © The Plus Jakarta Sans Project Authors, under the SIL Open Font License 1.1 ([fonts/OFL.txt](fonts/OFL.txt)); source: Google Fonts, version 2.071.
