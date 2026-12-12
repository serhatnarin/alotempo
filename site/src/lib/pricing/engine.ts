import type { CalculatorInputs, CostBreakdown, CostLine, Micros, RateCard } from "./types";

const MINUTES_PER_HOUR = 60;
const MEGABYTES_PER_GIGABYTE = 1024;
const DAYS_PER_STORAGE_MONTH = 30;

/** Clamps user input to a finite, non-negative number (empty or invalid fields count as zero). */
function nonNegative(value: number): number {
  return Number.isFinite(value) && value > 0 ? value : 0;
}

function percent(value: number): number {
  return Math.min(nonNegative(value), 100) / 100;
}

/** Destination weights normalised to sum to 1. Unknown countries are ignored. */
function weights(card: RateCard, mix: Readonly<Record<string, number>>): { weights: Map<string, number>; total: number } {
  let total = 0;
  for (const d of card.destinations) total += nonNegative(mix[d.country] ?? 0);
  const result = new Map<string, number>();
  for (const d of card.destinations) {
    result.set(d.country, total > 0 ? nonNegative(mix[d.country] ?? 0) / total : 0);
  }
  return { weights: result, total };
}

/**
 * Computes the monthly cost breakdown for a rate card.
 * The same function produces vendor cost (cost card) and customer price (customer card).
 */
export function calculate(card: RateCard, inputs: CalculatorInputs): CostBreakdown {
  const { weights: w, total: mixTotalPercent } = weights(card, inputs.mix);
  const mobileShare = percent(inputs.mobileSharePercent);

  // Blended per-minute carrier price and per-message WhatsApp prices for the destination mix.
  let carrierMinute = 0;
  let waMarketing = 0;
  let waUtility = 0;
  let numbers = 0;
  for (const d of card.destinations) {
    const share = w.get(d.country) ?? 0;
    carrierMinute += share * (mobileShare * d.mobileMicros + (1 - mobileShare) * d.landlineMicros);
    waMarketing += share * d.whatsappMarketingMicros;
    waUtility += share * d.whatsappUtilityMicros;
    if (d.numberMonthlyMicros !== null) {
      numbers += Math.floor(nonNegative(inputs.numbers[d.country] ?? 0)) * d.numberMonthlyMicros;
    }
  }

  // Human agents: connected minutes from staffing, billed minutes include per-call rounding.
  const agents = Math.floor(nonNegative(inputs.agents));
  const humanMinutes =
    agents *
    nonNegative(inputs.hoursPerDay) *
    MINUTES_PER_HOUR *
    nonNegative(inputs.workingDaysPerMonth) *
    percent(inputs.occupancyPercent);
  const averageHumanCall = nonNegative(inputs.averageHumanCallMinutes);
  const humanCalls = averageHumanCall > 0 ? humanMinutes / averageHumanCall : 0;
  const humanBilledMinutes = humanMinutes + humanCalls * card.carrierRoundingMinutesPerCall;

  // AI voice agent outbound calls: only answered calls incur agent, LLM and carrier minutes.
  const ai = inputs.ai;
  const llm = card.llm.find((l) => l.id === ai.llmId) ?? card.llm[0];
  const aiAttemptedCalls = ai.enabled ? Math.floor(nonNegative(ai.callsPerMonth)) : 0;
  const aiConnectedCalls = aiAttemptedCalls * percent(ai.answerRatePercent);
  const aiAverage = nonNegative(ai.averageMinutes);
  const aiMinutes = aiConnectedCalls * aiAverage;
  const aiBilledCarrierMinutes = aiConnectedCalls > 0 && aiAverage > 0 ? aiMinutes + aiConnectedCalls * card.carrierRoundingMinutesPerCall : 0;
  const aiAgentMinute = card.aiAgentMinuteMicros + (llm?.minuteMicros ?? 0);

  // Recordings: steady-state stored volume over the retention period.
  const rec = inputs.recording;
  const recordedMinutes = rec.enabled ? (humanMinutes + aiMinutes) * percent(rec.sharePercent) : 0;
  const recordingStorageGb =
    ((recordedMinutes * card.recordingMegabytesPerMinute) / MEGABYTES_PER_GIGABYTE) *
    (nonNegative(rec.retentionDays) / DAYS_PER_STORAGE_MONTH);

  const platform = card.platform.reduce((sum, p) => sum + p.monthlyMicros, 0);

  const round = (v: number): Micros => Math.round(v);
  const lines: CostLine[] = [
    { id: "platform", monthlyMicros: round(platform) },
    { id: "humanVoice", monthlyMicros: round(humanBilledMinutes * carrierMinute) },
    { id: "phoneNumbers", monthlyMicros: round(numbers) },
    { id: "aiAgent", monthlyMicros: round(aiMinutes * aiAgentMinute) },
    { id: "aiCarrier", monthlyMicros: round(aiBilledCarrierMinutes * carrierMinute) },
    {
      id: "whatsapp",
      monthlyMicros: round(
        Math.floor(nonNegative(inputs.whatsapp.marketingPerMonth)) * waMarketing +
          Math.floor(nonNegative(inputs.whatsapp.utilityPerMonth)) * waUtility,
      ),
    },
    { id: "recordings", monthlyMicros: round(recordingStorageGb * card.recordingStorageGbMonthMicros) },
  ];
  const totalMicros = lines.reduce((sum, l) => sum + l.monthlyMicros, 0);
  const byId = (id: CostLine["id"]): Micros => lines.find((l) => l.id === id)?.monthlyMicros ?? 0;
  const aiTotal = byId("aiAgent") + byId("aiCarrier");
  const nonAi = totalMicros - aiTotal;

  return {
    kind: card.kind,
    currency: card.currency,
    lines,
    totalMicros,
    metrics: {
      humanMinutes,
      humanBilledMinutes,
      aiConnectedCalls,
      aiMinutes,
      recordingStorageGb,
      carrierMinuteMicros: round(carrierMinute),
      perAgentMonthlyMicros: agents > 0 ? round(nonAi / agents) : 0,
      perAiMinuteMicros: aiMinutes > 0 ? round(aiTotal / aiMinutes) : 0,
      perAiCallMicros: aiAttemptedCalls > 0 ? round(aiTotal / aiAttemptedCalls) : 0,
    },
    mixTotalPercent,
  };
}

/** Converts micros to the currency's minor units (cents), rounding half up. */
export function toMinorUnits(micros: Micros): number {
  return Math.round(micros / 10_000);
}
