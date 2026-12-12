// Rasterise the brand bundle with headless Chromium (Playwright).
//   node render.mjs jobs <render-jobs.json> <brand-root>
//   node render.mjs frames <animated.svg> <out-dir> <width> <height> <bg|transparent> <seconds> <fps> <mark-share>
// Frames are captured by pausing the CSS animations and seeking them, so the
// renders match the shipped animated SVG frame for frame.
import { createRequire } from "node:module";
import { mkdirSync, readFileSync } from "node:fs";
import { dirname, join } from "node:path";

// CommonJS resolution so a globally provided Playwright (NODE_PATH) also works.
const { chromium } = createRequire(import.meta.url)("playwright");

const [, , mode, ...args] = process.argv;
const browser = await chromium.launch();
try {
  if (mode === "jobs") {
    const [jobsFile, root] = args;
    const jobs = JSON.parse(readFileSync(jobsFile, "utf8"));
    const page = await browser.newPage();
    for (const j of jobs) {
      await page.setViewportSize({ width: j.w, height: j.h });
      const bg = j.bg ?? "transparent";
      await page.setContent(
        `<!doctype html><style>html,body{margin:0;background:${bg}}svg{display:block}</style>${j.svg}`,
      );
      const out = join(root, j.out);
      mkdirSync(dirname(out), { recursive: true });
      await page.screenshot({ path: out, omitBackground: !j.bg, clip: { x: 0, y: 0, width: j.w, height: j.h } });
    }
  } else if (mode === "frames") {
    const [svgFile, outDir, w, h, bg, seconds, fps, share] = args;
    const W = Number(w), H = Number(h);
    const svg = readFileSync(svgFile, "utf8");
    const page = await browser.newPage({ viewport: { width: W, height: H } });
    const transparent = bg === "transparent";
    await page.setContent(
      `<!doctype html><style>html,body{margin:0;width:${W}px;height:${H}px;background:${transparent ? "transparent" : bg};` +
        `display:flex;align-items:center;justify-content:center}svg{width:${Number(share) * 100}%;height:auto;max-height:${Number(share) * 100}%}</style>${svg}`,
    );
    // An explicit SVG height would win over CSS sizing; size by the share instead.
    await page.evaluate((s) => {
      const el = document.querySelector("svg");
      const [, , vw, vh] = el.getAttribute("viewBox").split(" ").map(Number);
      el.removeAttribute("width");
      el.removeAttribute("height");
      const byH = (innerHeight * s) / vh, byW = (innerWidth * 0.86) / vw;
      const k = Math.min(byH, byW);
      el.style.width = `${vw * k}px`;
      el.style.height = `${vh * k}px`;
      el.style.maxHeight = "none";
    }, Number(share));
    mkdirSync(outDir, { recursive: true });
    const total = Math.round(Number(seconds) * Number(fps));
    for (let f = 0; f < total; f++) {
      const t = (f / Number(fps)) * 1000;
      await page.evaluate((ms) => {
        for (const a of document.getAnimations()) {
          a.pause();
          a.currentTime = ms;
        }
      }, t);
      await page.screenshot({ path: join(outDir, `f${String(f).padStart(4, "0")}.png`), omitBackground: transparent });
    }
  } else {
    throw new Error(`unknown mode ${mode}`);
  }
} finally {
  await browser.close();
}
