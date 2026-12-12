// Turns built pages into self-contained HTML files (CSS, scripts, fonts and logos inlined) so a page
// can be previewed outside the site, for example as a private review link before alotempo.com is live.
// Usage: node scripts/bundle-preview.mjs <distDir> <outDir> <page=outFile>... [--link <href>=<outFile>]...
//   node scripts/bundle-preview.mjs dist preview /en/cost-calculator/=index.html /tr/cost-calculator/=tr.html
import { mkdir, readFile, writeFile } from "node:fs/promises";
import { join, resolve } from "node:path";

const [distArg, outArg, ...rest] = process.argv.slice(2);
if (!distArg || !outArg || rest.length === 0) {
  console.error("usage: bundle-preview.mjs <distDir> <outDir> <page=outFile>... [--link <href>=<outFile>]...");
  process.exit(2);
}
const dist = resolve(distArg);
const out = resolve(outArg);
const pages = [];
const links = new Map();
for (let i = 0; i < rest.length; i += 1) {
  const arg = rest[i];
  const target = arg === "--link" ? rest[++i] : arg;
  const [from, to] = (target ?? "").split("=");
  if (!from || !to) throw new Error(`bad argument: ${arg}`);
  if (arg === "--link") links.set(from, to);
  else {
    pages.push({ from, to });
    links.set(from, to);
  }
}

const mime = { ".svg": "image/svg+xml", ".woff2": "font/woff2", ".png": "image/png" };
async function dataUri(path) {
  const ext = path.slice(path.lastIndexOf("."));
  const type = mime[ext];
  if (!type) throw new Error(`no MIME type for ${path}`);
  return `data:${type};base64,${(await readFile(path)).toString("base64")}`;
}
const fromRoot = (href) => join(dist, decodeURIComponent(href));

async function inlineFontsCss(href) {
  const css = await readFile(fromRoot(href), "utf8");
  const base = href.slice(0, href.lastIndexOf("/") + 1);
  let result = css;
  for (const match of css.matchAll(/url\("([^"]+)"\)/g)) {
    result = result.replace(match[0], `url("${await dataUri(fromRoot(base + match[1]))}")`);
  }
  return result;
}

await mkdir(out, { recursive: true });
for (const { from, to } of pages) {
  let html = await readFile(join(dist, from, "index.html"), "utf8");

  for (const match of html.matchAll(/<link rel="stylesheet" href="([^"]+)">/g)) {
    const css = match[1].includes("/brand/fonts/") ? await inlineFontsCss(match[1]) : await readFile(fromRoot(match[1]), "utf8");
    html = html.replace(match[0], `<style>${css}</style>`);
  }
  for (const match of html.matchAll(/<script type="module" src="([^"]+)"><\/script>/g)) {
    const js = (await readFile(fromRoot(match[1]), "utf8")).replace(/<\/script/gi, "<\\/script");
    html = html.replace(match[0], `<script type="module">${js}</script>`);
  }
  for (const match of html.matchAll(/<img([^>]*) src="(\/brand\/[^"]+)"/g)) {
    html = html.replace(match[0], `<img${match[1]} src="${await dataUri(fromRoot(match[2]))}"`);
  }
  html = html.replace(/<link rel="(?:icon|apple-touch-icon)"[^>]*>/g, "");
  for (const [href, file] of links) html = html.replaceAll(`href="${href}"`, `href="${file}"`);
  html = html.replace(/(<title>[^<]*<\/title>)/, `$1<meta name="claude:search" content="Interactive monthly cost calculator for a call centre on the alotempo platform. Adjust agents, destination countries, AI voice agent calls, WhatsApp templates and call recording to see the estimated monthly total and a breakdown by category, in English or Turkish. Black and white pricing page.">`);

  await writeFile(join(out, to), html);
  console.log(`bundle-preview: ${from} -> ${join(outArg, to)} (${Math.round(html.length / 1024)} KB)`);
}
