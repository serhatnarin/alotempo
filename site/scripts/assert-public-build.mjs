// Fails the public build if internal pricing could reach the public site:
// no internal pages, and every serialised rate card must be a customer card without cost data.
import { readdir, readFile } from "node:fs/promises";
import { join, resolve, dirname } from "node:path";
import { fileURLToPath } from "node:url";

const dist = resolve(dirname(fileURLToPath(import.meta.url)), "..", "dist");
const problems = [];

async function walk(dir) {
  const out = [];
  for (const entry of await readdir(dir, { withFileTypes: true })) {
    const path = join(dir, entry.name);
    if (entry.isDirectory()) out.push(...(await walk(path)));
    else out.push(path);
  }
  return out;
}

const files = await walk(dist);
if (files.some((f) => f.includes(`${join(dist, "internal")}`))) problems.push("internal pages are present in the public build");

// Internal-only fields and strings (src/lib/pricing/data.ts, internalMessages in src/i18n/messages.ts).
const forbidden = ['"kind":"cost"', "markupBasisPoints", "internalBanner", "colMargin", "Markup", "Kâr payı", "vendor cost"];
// Owner rule (2026-12-12): infrastructure suppliers are SellTickets Ltd commercial secrets and are never
// named on public pages. Word-boundary, case-insensitive; "<meta" HTML tags are not a supplier name.
const suppliers = [
  /\btwilio\b/i, /\beleven ?labs\b/i, /\btelnyx\b/i, /\bdidww\b/i, /\bvonage\b/i, /\bverimor\b/i, /\bnetgsm\b/i,
  /\baws\b/i, /\bamazon\b/i, /\bbedrock\b/i, /\banthropic\b/i, /\bclaude\b/i, /\bhaiku\b/i, /\bsonnet\b/i,
  /\bcloudflare\b/i, /\bmeta platforms\b/i, /facebook\.com/i, /\bfrankfurt\b/i, /eu-central-1/i,
];
let cards = 0;
for (const file of files.filter((f) => /\.(html|js|json)$/.test(f))) {
  const text = await readFile(file, "utf8");
  for (const needle of forbidden) {
    if (text.includes(needle)) problems.push(`${file.slice(dist.length)} contains ${needle}`);
  }
  for (const pattern of suppliers) {
    const match = text.match(pattern);
    if (match) problems.push(`${file.slice(dist.length)} names a supplier (${match[0]})`);
  }
  cards += (text.match(/"kind":"customer"/g) ?? []).length;
}
if (cards === 0) problems.push("no customer rate card found; the calculator did not render");

if (problems.length > 0) {
  console.error("assert-public-build: FAILED\n" + problems.map((p) => `- ${p}`).join("\n"));
  process.exit(1);
}
console.log(`assert-public-build: ok (${files.length} files, ${cards} customer rate card(s), no internal data)`);
