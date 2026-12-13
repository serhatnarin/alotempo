# alotempo.com public website

Static Astro site for alotempo.com ([ADR-0033](../docs/adr/0033-public-website-and-cost-calculator.md)). English and Turkish, brand from [`../brand`](../brand/README.md), no third-party scripts or font CDNs.

## Pages

| Path | What |
| --- | --- |
| `/{en,tr}/cost-calculator/` | À-la-carte monthly cost calculator: visitors add and remove agent teams, countries, AI voice agent campaigns and WhatsApp messages. Customer prices only, approximate-estimate disclaimer, never names suppliers. The visitor's order is kept in their own browser (`localStorage`) only. |
| `/internal/{en,tr}/cost-model/` | Internal build only: vendor cost, customer price and margin per line. Never deployed publicly. |

## Commands

```bash
cd site
npm ci
npm run dev            # local server
npm run check          # astro check, TypeScript strictest
npm test               # pricing engine and data tests
npm run build          # public build + assertion that no internal pricing is shipped
npm run build:internal # adds the internal cost model (dist-internal/)
npm run preview:bundle # self-contained HTML previews in preview/ (for private review links)
```

## Supplier names are confidential

Owner rule (2026-12-12): the infrastructure and service suppliers behind alotempo are SellTickets Ltd commercial secrets. Public pages never name them, never link their price pages, and never reveal hosting regions that identify them. `scripts/assert-public-build.mjs` fails the public build if any known supplier name, the supplier price sources or any internal pricing field appears in `dist/`. When a new supplier is added to `vendor-rates.json`, add its name to the `suppliers` list in that script in the same commit. Supplier names and sources are shown only in the internal build.

## Prices

All prices are data in `src/data/pricing/`:

- `vendor-rates.json`: vendor list prices in integer micro-units (1 USD = 1,000,000), with `checkedOn` and sources. **Internal.**
- `commercial.json`: markup in basis points, set by the owner. **Internal.**
- `defaults.json`: the calculator's starting inputs (Omnipulse sizing).

To update a price: change the value, update `checkedOn` and the source, run `npm test && npm run build`, and commit. Customer prices are derived at build time (`src/lib/pricing/ratecard.ts`); never hand-edit a customer price.

## Hosting and release

[ADR-0045](../docs/adr/0045-public-website-hosting.md). CI job `site-deploy` publishes the verified `dist/` artefact to https://alotempo.com on every green push to `main` (`wrangler.jsonc`), then smoke-tests it. Security headers live in `public/_headers`, redirects in `public/_redirects`. Never deploy by hand and never deploy `dist-internal/`. Rollback: `npx wrangler rollback` or revert the commit and push.
