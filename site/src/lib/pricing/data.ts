/**
 * Build-time access to pricing data. Import only from Astro frontmatter (server side):
 * vendor costs and commercial terms must never reach a client bundle of the public site.
 */
import vendorRates from "../../data/pricing/vendor-rates.json";
import commercial from "../../data/pricing/commercial.json";
import defaults from "../../data/pricing/defaults.json";
import { costRateCard, customerRateCard, type VendorRates } from "./ratecard";
import type { CalculatorInputs, RateCard } from "./types";

export interface Source {
  readonly id: string;
  readonly url: string;
  readonly label: string;
}

const vendor = vendorRates as VendorRates & { readonly sources: readonly Source[] };

export const sources: readonly Source[] = vendor.sources;
export const defaultInputs: CalculatorInputs = defaults as CalculatorInputs;

/** The prices Omnipulse and other tenants see. Safe to serialise into the public build. */
export function publicRateCard(): RateCard {
  return customerRateCard(costRateCard(vendor), commercial);
}

/** INTERNAL: vendor cost rate card and markup, for the internal cost model only. */
export function internalRateCards(): { cost: RateCard; customer: RateCard; markupBasisPoints: number } {
  const cost = costRateCard(vendor);
  return { cost, customer: customerRateCard(cost, commercial), markupBasisPoints: commercial.markupBasisPoints };
}

/** True only in the internal build (`npm run build:internal`); the public build never renders internal pages. */
export function internalViewEnabled(): boolean {
  return process.env["ALOTEMPO_INTERNAL_VIEW"] === "1";
}
