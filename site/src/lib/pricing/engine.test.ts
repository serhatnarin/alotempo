import { describe, expect, it } from "vitest";
import vendorRates from "../../data/pricing/vendor-rates.json";
import defaults from "../../data/pricing/defaults.json";
import { calculate, toMinorUnits } from "./engine";
import { applyMarkup, costRateCard, customerRateCard, type VendorRates } from "./ratecard";
import type { CalculatorInputs, RateCard } from "./types";

const card: RateCard = {
  kind: "cost",
  currency: "USD",
  checkedOn: "2026-12-12",
  destinations: [
    { country: "AA", landlineMicros: 10_000, mobileMicros: 50_000, numberMonthlyMicros: 2_000_000, whatsappMarketingMicros: 40_000, whatsappUtilityMicros: 10_000 },
    { country: "BB", landlineMicros: 30_000, mobileMicros: 70_000, numberMonthlyMicros: null, whatsappMarketingMicros: 60_000, whatsappUtilityMicros: 20_000 },
  ],
  aiAgentMinuteMicros: 80_000,
  llm: [
    { id: "fast", minuteMicros: 10_000 },
    { id: "advanced", minuteMicros: 70_000 },
  ],
  carrierRoundingMinutesPerCall: 0.5,
  recordingStorageGbMonthMicros: 24_500,
  recordingMegabytesPerMinute: 0.5,
  platform: [
    { id: "production", monthlyMicros: 1_000_000_000 },
    { id: "staging", monthlyMicros: 500_000_000 },
  ],
};

const team = { name: "Sales", agents: 10, hoursPerDay: 8, workingDaysPerMonth: 20, occupancyPercent: 50, averageCallMinutes: 4 };
const campaign = { name: "Renewals", callsPerMonth: 1_000, answerRatePercent: 40, averageMinutes: 2, llmId: "fast" };

const inputs: CalculatorInputs = {
  teams: [team],
  destinations: [
    { country: "AA", sharePercent: 50, numbers: 3 },
    { country: "BB", sharePercent: 50, numbers: 5 },
  ],
  mobileSharePercent: 50,
  aiCampaigns: [campaign],
  whatsapp: [
    { country: "AA", category: "marketing", messagesPerMonth: 100 },
    { country: "BB", category: "utility", messagesPerMonth: 200 },
  ],
  recording: { enabled: true, sharePercent: 100, retentionDays: 30 },
};

const empty: CalculatorInputs = {
  teams: [],
  destinations: [],
  mobileSharePercent: 80,
  aiCampaigns: [],
  whatsapp: [],
  recording: { enabled: false, sharePercent: 100, retentionDays: 90 },
};

const line = (b: ReturnType<typeof calculate>, id: string): number => b.lines.find((l) => l.id === id)?.monthlyMicros ?? Number.NaN;

describe("calculate", () => {
  const b = calculate(card, inputs);

  it("derives human minutes from staffing and adds per-call rounding", () => {
    // 10 agents x 8 h x 60 min x 20 days x 50 % = 48,000 min; 12,000 calls x 0.5 = 6,000 rounding minutes.
    expect(b.metrics.agents).toBe(10);
    expect(b.metrics.humanMinutes).toBe(48_000);
    expect(b.metrics.humanBilledMinutes).toBe(54_000);
  });

  it("adds teams together", () => {
    const two = calculate(card, { ...inputs, teams: [team, { ...team, agents: 5, averageCallMinutes: 0 }] });
    expect(two.metrics.agents).toBe(15);
    expect(two.metrics.humanMinutes).toBe(72_000);
    // A team without an average call length adds minutes but no rounding.
    expect(two.metrics.humanBilledMinutes).toBe(78_000);
  });

  it("blends carrier rates by destination share and mobile share", () => {
    // AA: 0.5*50k + 0.5*10k = 30k; BB: 0.5*70k + 0.5*30k = 50k; 50/50 -> 40k micros.
    expect(b.metrics.carrierMinuteMicros).toBe(40_000);
    expect(line(b, "humanVoice")).toBe(54_000 * 40_000);
  });

  it("charges numbers only where a local voice number exists", () => {
    expect(line(b, "phoneNumbers")).toBe(3 * 2_000_000);
  });

  it("prices AI campaigns with agent, chosen LLM and carrier leg", () => {
    // 1,000 calls x 40 % = 400 answered x 2 min = 800 min.
    expect(b.metrics.aiMinutes).toBe(800);
    expect(line(b, "aiAgent")).toBe(800 * 90_000);
    expect(line(b, "aiCarrier")).toBe((800 + 400 * 0.5) * 40_000);
    const both = calculate(card, { ...inputs, aiCampaigns: [campaign, { ...campaign, llmId: "advanced" }] });
    expect(line(both, "aiAgent")).toBe(800 * 90_000 + 800 * 150_000);
    expect(both.metrics.perAiCallMicros).toBe(Math.round((line(both, "aiAgent") + line(both, "aiCarrier")) / 2_000));
  });

  it("falls back to the first LLM for an unknown model id", () => {
    const unknown = calculate(card, { ...inputs, aiCampaigns: [{ ...campaign, llmId: "nope" }] });
    expect(line(unknown, "aiAgent")).toBe(800 * 90_000);
  });

  it("has no AI cost without AI campaigns", () => {
    const off = calculate(card, { ...inputs, aiCampaigns: [] });
    expect(line(off, "aiAgent")).toBe(0);
    expect(line(off, "aiCarrier")).toBe(0);
    expect(off.metrics.perAiCallMicros).toBe(0);
    expect(off.metrics.perAiMinuteMicros).toBe(0);
  });

  it("prices WhatsApp messages by country and category", () => {
    expect(line(b, "whatsapp")).toBe(100 * 40_000 + 200 * 20_000);
  });

  it("sizes recording storage over the retention period", () => {
    // (48,000 + 800) min x 0.5 MB / 1024 x (30 / 30) months.
    const gb = (48_800 * 0.5) / 1024;
    expect(b.metrics.recordingStorageGb).toBeCloseTo(gb, 10);
    expect(line(b, "recordings")).toBe(Math.round(gb * 24_500));
    const off = calculate(card, { ...inputs, recording: { ...inputs.recording, enabled: false } });
    expect(line(off, "recordings")).toBe(0);
  });

  it("totals every line and reports per-agent and per-AI metrics", () => {
    expect(b.totalMicros).toBe(b.lines.reduce((s, l) => s + l.monthlyMicros, 0));
    const ai = line(b, "aiAgent") + line(b, "aiCarrier");
    expect(b.metrics.perAgentMonthlyMicros).toBe(Math.round((b.totalMicros - ai) / 10));
    expect(b.metrics.perAiCallMicros).toBe(Math.round(ai / 1_000));
    expect(b.metrics.perAiMinuteMicros).toBe(Math.round(ai / 800));
  });

  it("normalises destination shares that do not add up to 100 %", () => {
    const skewed = calculate(card, {
      ...inputs,
      destinations: [
        { country: "AA", sharePercent: 30, numbers: 0 },
        { country: "BB", sharePercent: 30, numbers: 0 },
      ],
    });
    expect(skewed.mixTotalPercent).toBe(60);
    expect(skewed.metrics.carrierMinuteMicros).toBe(40_000);
  });

  it("ignores destinations and WhatsApp countries missing from the rate card", () => {
    const unknown = calculate(card, {
      ...inputs,
      destinations: [...inputs.destinations, { country: "ZZ", sharePercent: 100, numbers: 9 }],
      whatsapp: [...inputs.whatsapp, { country: "ZZ", category: "marketing", messagesPerMonth: 1_000 }],
    });
    expect(unknown.lines).toEqual(b.lines);
  });

  it("flags calls ordered without any destination", () => {
    const none = calculate(card, { ...inputs, destinations: [] });
    expect(none.needsDestination).toBe(true);
    expect(line(none, "humanVoice")).toBe(0);
    expect(b.needsDestination).toBe(false);
  });

  it("charges only the platform for an empty order", () => {
    const e = calculate(card, empty);
    expect(e.totalMicros).toBe(1_500_000_000);
    expect(e.needsDestination).toBe(false);
    expect(e.metrics.perAgentMonthlyMicros).toBe(0);
  });

  it("treats negative, empty and non-finite inputs as zero", () => {
    const bad = calculate(card, {
      ...inputs,
      teams: [{ ...team, agents: -5, hoursPerDay: Number.NaN }],
      destinations: [
        { country: "AA", sharePercent: -10, numbers: -1 },
        { country: "BB", sharePercent: Number.POSITIVE_INFINITY, numbers: 0 },
      ],
      aiCampaigns: [{ ...campaign, callsPerMonth: -1 }],
      whatsapp: [{ country: "AA", category: "marketing", messagesPerMonth: Number.NaN }],
    });
    expect(line(bad, "humanVoice")).toBe(0);
    expect(line(bad, "phoneNumbers")).toBe(0);
    expect(line(bad, "aiAgent")).toBe(0);
    expect(line(bad, "whatsapp")).toBe(0);
    expect(bad.metrics.perAgentMonthlyMicros).toBe(0);
    expect(bad.totalMicros).toBe(line(bad, "platform") + line(bad, "recordings"));
  });

  it("caps percentages at 100", () => {
    const over = calculate(card, { ...inputs, teams: [{ ...team, occupancyPercent: 250 }] });
    expect(over.metrics.humanMinutes).toBe(96_000);
  });
});

describe("markup", () => {
  it("rounds every marked-up rate up to a whole micro", () => {
    expect(applyMarkup(13_800, 1_000)).toBe(15_180);
    expect(applyMarkup(1, 1_000)).toBe(2);
    expect(applyMarkup(0, 1_000)).toBe(0);
    expect(() => applyMarkup(-1, 1_000)).toThrow(RangeError);
    expect(() => applyMarkup(1.5, 1_000)).toThrow(RangeError);
    expect(() => applyMarkup(100, -1)).toThrow(RangeError);
  });

  it("builds the customer card at cost plus 10 %, never below it", () => {
    const customer = customerRateCard(card, { markupBasisPoints: 1_000 });
    expect(customer.kind).toBe("customer");
    const cost = calculate(card, inputs);
    const price = calculate(customer, inputs);
    for (const l of cost.lines) {
      const p = price.lines.find((x) => x.id === l.id)?.monthlyMicros ?? 0;
      expect(p).toBeGreaterThanOrEqual(Math.floor(l.monthlyMicros * 1.1));
      // Per-rate rounding adds at most one micro per unit; the price stays within 0.1 % of exactly 10 %.
      expect(p).toBeLessThanOrEqual(Math.ceil(l.monthlyMicros * 1.1 * 1.001) + 1);
    }
  });

  it("refuses to mark up a card that is already a customer card", () => {
    const customer = customerRateCard(card, { markupBasisPoints: 1_000 });
    expect(() => customerRateCard(customer, { markupBasisPoints: 1_000 })).toThrow(TypeError);
  });
});

describe("repository pricing data", () => {
  const cost = costRateCard(vendorRates as VendorRates);
  const def = defaults as CalculatorInputs;
  const countries = new Set(cost.destinations.map((d) => d.country));

  it("uses only priced countries in the example order", () => {
    for (const d of def.destinations) expect(countries.has(d.country)).toBe(true);
    for (const w of def.whatsapp) expect(countries.has(w.country)).toBe(true);
    expect(def.destinations.reduce((s, d) => s + d.sharePercent, 0)).toBe(100);
  });

  it("only orders numbers that can be bought", () => {
    for (const d of def.destinations) {
      const rate = cost.destinations.find((r) => r.country === d.country);
      if (rate?.numberMonthlyMicros === null) expect(d.numbers).toBe(0);
    }
  });

  it("knows every example campaign's language model", () => {
    for (const c of def.aiCampaigns) expect(cost.llm.map((l) => l.id)).toContain(c.llmId);
  });

  it("produces a finite total for the example order", () => {
    const b = calculate(cost, def);
    expect(Number.isSafeInteger(b.totalMicros)).toBe(true);
    expect(b.totalMicros).toBeGreaterThan(0);
    expect(b.needsDestination).toBe(false);
  });
});

describe("toMinorUnits", () => {
  it("converts micros to cents, rounding half up", () => {
    expect(toMinorUnits(1_234_567)).toBe(123);
    expect(toMinorUnits(1_235_000)).toBe(124);
    expect(toMinorUnits(0)).toBe(0);
  });
});
