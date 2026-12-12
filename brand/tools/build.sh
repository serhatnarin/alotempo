#!/usr/bin/env bash
# Rebuild the whole alotempo brand bundle from source geometry and the brand font.
# Requirements: Python 3.11+ with fonttools, brotli, uharfbuzz (tools/requirements.txt);
# Node 20+ with Playwright and its Chromium; ffmpeg; ImageMagick (favicon.ico only).
set -euo pipefail

TOOLS="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(dirname "$TOOLS")"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

echo "1/4 vectors, print masters, motion SVG, Lottie, fonts"
python3 "$TOOLS/build.py"

echo "2/4 rasters"
node "$TOOLS/render.mjs" jobs "$ROOT/build/render-jobs.json" "$ROOT"
convert "$ROOT/favicon/favicon-16.png" "$ROOT/favicon/favicon-32.png" "$ROOT/favicon/favicon-48.png" \
  "$ROOT/favicon/favicon.ico"

echo "3/4 motion renders"
R="$ROOT/motion/renders"
mkdir -p "$R"
FPS=30
frames() { # name svg width height bg seconds share
  node "$TOOLS/render.mjs" frames "$2" "$WORK/$1" "$3" "$4" "$5" "$6" "$FPS" "$7"
}
mp4() { ffmpeg -loglevel error -y -framerate "$FPS" -i "$WORK/$1/f%04d.png" \
  -c:v libx264 -pix_fmt yuv420p -crf 20 -preset slow -movflags +faststart "$2"; }
webm() { ffmpeg -loglevel error -y -framerate "$FPS" -i "$WORK/$1/f%04d.png" \
  -c:v libvpx-vp9 -b:v 0 -crf 34 -row-mt 1 $3 "$2"; }  # $3: pixel format flags, word-split on purpose
gif() { ffmpeg -loglevel error -y -framerate "$FPS" -i "$WORK/$1/f%04d.png" \
  -vf "fps=$FPS,scale=$3:-1:flags=lanczos,split[a][b];[a]palettegen=max_colors=32:reserve_transparent=0[p];[b][p]paletteuse=dither=none" \
  -loop 0 "$2"; }

# Lockup intro: 2.5 s of motion plus a hold. Mark intro: 1.6 s of motion plus a 1.4 s hold on the finished mark.
frames intro-light "$ROOT/motion/alotempo-mark-intro.svg" 1080 1080 "#FFFFFF" 3.0 0.6
frames intro-dark "$ROOT/motion/alotempo-mark-intro-white.svg" 1080 1080 "#000000" 3.0 0.6
frames intro-alpha "$ROOT/motion/alotempo-mark-intro-white.svg" 1080 1080 transparent 3.0 0.6
frames loop-light "$ROOT/motion/alotempo-mark-loop.svg" 1080 1080 "#FFFFFF" 2.4 0.6
frames loop-dark "$ROOT/motion/alotempo-mark-loop-white.svg" 1080 1080 "#000000" 2.4 0.6
frames lockup-light "$ROOT/motion/alotempo-lockup-intro.svg" 1920 1080 "#FFFFFF" 3.6 0.30
frames lockup-dark "$ROOT/motion/alotempo-lockup-intro-white.svg" 1920 1080 "#000000" 3.6 0.30

for t in light dark; do
  mp4 "intro-$t" "$R/alotempo-intro-$t-1080.mp4"
  webm "intro-$t" "$R/alotempo-intro-$t-1080.webm" "-pix_fmt yuv420p"
  gif "intro-$t" "$R/alotempo-intro-$t-480.gif" 480
  webm "loop-$t" "$R/alotempo-loop-$t-1080.webm" "-pix_fmt yuv420p"
  gif "loop-$t" "$R/alotempo-loop-$t-480.gif" 480
  mp4 "lockup-$t" "$R/alotempo-lockup-intro-$t-1920x1080.mp4"
done
# Transparent intro (white mark) for video editing over footage.
webm intro-alpha "$R/alotempo-intro-white-alpha-1080.webm" "-pix_fmt yuva420p"

echo "4/4 done"
rm -rf "$ROOT/build"
