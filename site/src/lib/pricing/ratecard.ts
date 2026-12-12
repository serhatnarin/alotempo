import type { DestinationRate, Micros, RateCard } from "./types";

/** Raw vendor price data as stored in src/data/pricing/vendor-rates.json. */
export interface VendorRates {
  readonly currency: string;
  readonly checkedOn: string;
  readonly destinations: readonly (DestinationRate & { readonly note?: string })[];
  readonly aiVoice: {
    readonly agentMinuteMicros: Micros;
    readonly llm: readonly { readonly id: string; readonly minuteMicros: Micros }[];
  };
  readonly billing: { readonly carrierRoundingMinutesPerCall: number };
  readonly recordings: {
    readonly storageGbMonthMicros: Micros;
    readonly megabytesPerMinute: number;
  };
  readonly platform: readonly { readonly id: string; readonly monthlyMicros: Micros }[];
}

export interface CommercialTerms {
  /** Markup on vendor cost in basis points (1000 = 10 %). */
  readonly markupBasisPoints: number;
}

const BASIS_POINTS = 10_000;

function assertMicros(value: number, field: string): void {
  if (!Number.isSafeInteger(value) || value < 0) {
    throw new RangeError(`${field} must be a non-negative integer number of micros, got ${value}`);
  }
}

/** Builds the vendor-cost rate card, validating every amount. */
export function costRateCard(vendor: VendorRates): RateCard {
  for (const d of vendor.destinations) {
    assertMicros(d.landlineMicros, `${d.country}.landlineMicros`);
    assertMicros(d.mobileMicros, `${d.country}.mobileMicros`);
    if (d.numberMonthlyMicros !== null) assertMicros(d.numberMonthlyMicros, `${d.country}.numberMonthlyMicros`);
    assertMicros(d.whatsappMarketingMicros, `${d.country}.whatsappMarketingMicros`);
    assertMicros(d.whatsappUtilityMicros, `${d.country}.whatsappUtilityMicros`);
  }
  assertMicros(vendor.aiVoice.agentMinuteMicros, "aiVoice.agentMinuteMicros");
  for (const l of vendor.aiVoice.llm) assertMicros(l.minuteMicros, `llm.${l.id}`);
  assertMicros(vendor.recordings.storageGbMonthMicros, "recordings.storageGbMonthMicros");
  for (const p of vendor.platform) assertMicros(p.monthlyMicros, `platform.${p.id}`);

  return {
    kind: "cost",
    currency: vendor.currency,
    checkedOn: vendor.checkedOn,
    destinations: vendor.destinations.map((d) => ({
      country: d.country,
      landlineMicros: d.landlineMicros,
      mobileMicros: d.mobileMicros,
      numberMonthlyMicros: d.numberMonthlyMicros,
      whatsappMarketingMicros: d.whatsappMarketingMicros,
      whatsappUtilityMicros: d.whatsappUtilityMicros,
    })),
    aiAgentMinuteMicros: vendor.aiVoice.agentMinuteMicros,
    llm: vendor.aiVoice.llm.map((l) => ({ id: l.id, minuteMicros: l.minuteMicros })),
    carrierRoundingMinutesPerCall: vendor.billing.carrierRoundingMinutesPerCall,
    recordingStorageGbMonthMicros: vendor.recordings.storageGbMonthMicros,
    recordingMegabytesPerMinute: vendor.recordings.megabytesPerMinute,
    platform: vendor.platform.map((p) => ({ id: p.id, monthlyMicros: p.monthlyMicros })),
  };
}

/** Applies the markup to one amount, rounding up so a customer rate never falls below cost plus markup. */
export function applyMarkup(micros: Micros, markupBasisPoints: number): Micros {
  assertMicros(micros, "amount");
  if (!Number.isSafeInteger(markupBasisPoints) || markupBasisPoints < 0) {
    throw new RangeError(`markupBasisPoints must be a non-negative integer, got ${markupBasisPoints}`);
  }
  return Math.ceil((micros * (BASIS_POINTS + markupBasisPoints)) / BASIS_POINTS);
}

/**
 * Derives the customer rate card: every price is the vendor cost with the markup built in.
 * This is the only rate card the public site serialises; it carries no cost or markup fields.
 */
export function customerRateCard(cost: RateCard, terms: CommercialTerms): RateCard {
  if (cost.kind !== "cost") throw new TypeError("customerRateCard expects a cost rate card");
  const m = (v: Micros): Micros => applyMarkup(v, terms.markupBasisPoints);
  return {
    ...cost,
    kind: "customer",
    destinations: cost.destinations.map((d) => ({
      country: d.country,
      landlineMicros: m(d.landlineMicros),
      mobileMicros: m(d.mobileMicros),
      numberMonthlyMicros: d.numberMonthlyMicros === null ? null : m(d.numberMonthlyMicros),
      whatsappMarketingMicros: m(d.whatsappMarketingMicros),
      whatsappUtilityMicros: m(d.whatsappUtilityMicros),
    })),
    aiAgentMinuteMicros: m(cost.aiAgentMinuteMicros),
    llm: cost.llm.map((l) => ({ id: l.id, minuteMicros: m(l.minuteMicros) })),
    recordingStorageGbMonthMicros: m(cost.recordingStorageGbMonthMicros),
    platform: cost.platform.map((p) => ({ id: p.id, monthlyMicros: m(p.monthlyMicros) })),
  };
}
