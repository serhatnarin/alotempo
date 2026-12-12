# alotempo.com public website

Static Astro site for alotempo.com ([ADR-0033](../docs/adr/0033-public-website-and-cost-calculator.md)). English and Turkish, brand from [`../brand`](../brand/README.md), no third-party scripts or font CDNs.

## Pages

| Path | What |
| --- | --- |
| `/{en,tr}/cost-calculator/` | Interactive monthly cost calculator. Shows customer prices only. |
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

## Prices

All prices are data in `src/data/pricing/`:

- `vendor-rates.json`: vendor list prices in integer micro-units (1 USD = 1,000,000), with `checkedOn` and sources. **Internal.**
- `commercial.json`: markup in basis points, set by the owner. **Internal.**
- `defaults.json`: the calculator's starting inputs (Omnipulse sizing).

To update a price: change the value, update `checkedOn` and the source, run `npm test && npm run build`, and commit. Customer prices are derived at build time (`src/lib/pricing/ratecard.ts`); never hand-edit a customer price.
