import type { CalculatorInputs, CostBreakdown, CostLine, Micros, RateCard } from "./types";

const MINUTES_PER_HOUR = 60;
const MEGABYTES_PER_GIGABYTE = 1024;
const DAYS_PER_STORAGE_MONTH = 30;

/** Clamps user input to a finite, non-negative number (empty or invalid fields count as zero). */
function nonNegative(value: number): number {
  return Number.isFinite(value) && value > 0 ? value : 0;
}

function whole(value: number): number {
  return Math.floor(nonNegative(value));
}

function percent(value: number): number {
  return Math.min(nonNegative(value), 100) / 100;
}

/**
 * Computes the monthly cost breakdown of an order for a rate card.
 * The same function produces vendor cost (cost card) and customer price (customer card).
 * Every list in the order may be empty; destinations unknown to the rate card are ignored.
 */
export function calculate(card: RateCard, inputs: CalculatorInputs): CostBreakdown {
  const rates = new Map(card.destinations.map((d) => [d.country, d]));
  const mobileShare = percent(inputs.mobileSharePercent);

  // Destination mix: shares are normalised to 100 %.
  let mixTotalPercent = 0;
  for (const d of inputs.destinations) if (rates.has(d.country)) mixTotalPercent += nonNegative(d.sharePercent);
  let carrierMinute = 0;
  let numbers = 0;
  for (const d of inputs.destinations) {
    const rate = rates.get(d.country);
    if (!rate) continue;
    const share = mixTotalPercent > 0 ? nonNegative(d.sharePercent) / mixTotalPercent : 0;
    carrierMinute += share * (mobileShare * rate.mobileMicros + (1 - mobileShare) * rate.landlineMicros);
    if (rate.numberMonthlyMicros !== null) numbers += whole(d.numbers) * rate.numberMonthlyMicros;
  }

  // Human agents: connected minutes from each team's staffing; billed minutes include per-call rounding.
  let agents = 0;
  let humanMinutes = 0;
  let humanCalls = 0;
  for (const team of inputs.teams) {
    const teamAgents = whole(team.agents);
    const minutes =
      teamAgents *
      nonNegative(team.hoursPerDay) *
      MINUTES_PER_HOUR *
      nonNegative(team.workingDaysPerMonth) *
      percent(team.occupancyPercent);
    const average = nonNegative(team.averageCallMinutes);
    agents += teamAgents;
    humanMinutes += minutes;
    humanCalls += average > 0 ? minutes / average : 0;
  }
  const humanBilledMinutes = humanMinutes + humanCalls * card.carrierRoundingMinutesPerCall;

  // AI voice agent campaigns: only answered calls incur agent, language-model and carrier minutes.
  let aiAttemptedCalls = 0;
  let aiConnectedCalls = 0;
  let aiMinutes = 0;
  let aiAgentCost = 0;
  let aiBilledCarrierMinutes = 0;
  for (const campaign of inputs.aiCampaigns) {
    const attempted = whole(campaign.callsPerMonth);
    const connected = attempted * percent(campaign.answerRatePercent);
    const minutes = connected * nonNegative(campaign.averageMinutes);
    const llm = card.llm.find((l) => l.id === campaign.llmId) ?? card.llm[0];
    aiAttemptedCalls += attempted;
    aiConnectedCalls += connected;
    aiMinutes += minutes;
    aiAgentCost += minutes * (card.aiAgentMinuteMicros + (llm?.minuteMicros ?? 0));
    if (minutes > 0) aiBilledCarrierMinutes += minutes + connected * card.carrierRoundingMinutesPerCall;
  }

  // WhatsApp: business-initiated template messages, priced by recipient country and category.
  let whatsapp = 0;
  for (const w of inputs.whatsapp) {
    const rate = rates.get(w.country);
    if (!rate) continue;
    const price = w.category === "marketing" ? rate.whatsappMarketingMicros : rate.whatsappUtilityMicros;
    whatsapp += whole(w.messagesPerMonth) * price;
  }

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
    { id: "aiAgent", monthlyMicros: round(aiAgentCost) },
    { id: "aiCarrier", monthlyMicros: round(aiBilledCarrierMinutes * carrierMinute) },
    { id: "whatsapp", monthlyMicros: round(whatsapp) },
    { id: "recordings", monthlyMicros: round(recordingStorageGb * card.recordingStorageGbMonthMicros) },
  ];
  const totalMicros = lines.reduce((sum, l) => sum + l.monthlyMicros, 0);
  const byId = (id: CostLine["id"]): Micros => lines.find((l) => l.id === id)?.monthlyMicros ?? 0;
  const aiTotal = byId("aiAgent") + byId("aiCarrier");

  return {
    kind: card.kind,
    currency: card.currency,
    lines,
    totalMicros,
    metrics: {
      agents,
      humanMinutes,
      humanBilledMinutes,
      aiConnectedCalls,
      aiMinutes,
      recordingStorageGb,
      carrierMinuteMicros: round(carrierMinute),
      perAgentMonthlyMicros: agents > 0 ? round((totalMicros - aiTotal) / agents) : 0,
      perAiMinuteMicros: aiMinutes > 0 ? round(aiTotal / aiMinutes) : 0,
      perAiCallMicros: aiAttemptedCalls > 0 ? round(aiTotal / aiAttemptedCalls) : 0,
    },
    mixTotalPercent,
    needsDestination: (humanMinutes > 0 || aiMinutes > 0) && mixTotalPercent === 0,
  };
}

/** Converts micros to the currency's minor units (cents), rounding half up. */
export function toMinorUnits(micros: Micros): number {
  return Math.round(micros / 10_000);
}
