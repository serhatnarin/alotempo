// Copies the platform brand assets the site needs from ../brand (the source of truth, ADR-0029)
// into public/brand/. The copy is generated and git-ignored; never edit it by hand.
import { copyFile, mkdir, rm } from "node:fs/promises";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const site = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const brand = resolve(site, "..", "brand");
const target = join(site, "public", "brand");

const files = [
  "fonts/fonts.css",
  "fonts/OFL.txt",
  "fonts/PlusJakartaSans[wght]-latin-ext.woff2",
  "fonts/PlusJakartaSans-Italic[wght]-latin-ext.woff2",
  "logo/svg/alotempo-lockup-horizontal.svg",
  "logo/svg/alotempo-lockup-horizontal-white.svg",
  "favicon/favicon.ico",
  "favicon/favicon.svg",
  "favicon/apple-touch-icon.png",
];

await rm(target, { recursive: true, force: true });
for (const file of files) {
  const to = join(target, file);
  await mkdir(dirname(to), { recursive: true });
  await copyFile(join(brand, file), to);
}
console.log(`sync-brand: copied ${files.length} files from brand/`);
