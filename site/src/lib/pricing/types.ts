/**
 * Cost calculator domain types.
 *
 * Money is held as integer micro-units of the currency (1 USD = 1,000,000 micros)
 * because per-minute carrier rates are finer than ISO 4217 minor units (cents).
 * Amounts are rounded to minor units only when displayed.
 */

export type Micros = number;

/** Whose prices a rate card holds: our vendor cost, or the price the customer pays. */
export type RateCardKind = "cost" | "customer";

export interface DestinationRate {
  /** ISO 3166-1 alpha-2 country code. */
  readonly country: string;
  readonly landlineMicros: Micros;
  readonly mobileMicros: Micros;
  /** Monthly price of one local voice number; null when no local voice number is offered. */
  readonly numberMonthlyMicros: Micros | null;
  readonly whatsappMarketingMicros: Micros;
  readonly whatsappUtilityMicros: Micros;
}

export interface LlmRate {
  readonly id: string;
  readonly minuteMicros: Micros;
}

export interface PlatformItem {
  readonly id: string;
  readonly monthlyMicros: Micros;
}

export interface RateCard {
  readonly kind: RateCardKind;
  /** ISO 4217 currency code. */
  readonly currency: string;
  /** ISO 8601 date the vendor prices were last checked. */
  readonly checkedOn: string;
  readonly destinations: readonly DestinationRate[];
  readonly aiAgentMinuteMicros: Micros;
  readonly llm: readonly LlmRate[];
  readonly carrierRoundingMinutesPerCall: number;
  readonly recordingStorageGbMonthMicros: Micros;
  readonly recordingMegabytesPerMinute: number;
  readonly platform: readonly PlatformItem[];
}

/** A group of human agents with the same working pattern. */
export interface TeamInput {
  readonly name: string;
  readonly agents: number;
  readonly hoursPerDay: number;
  readonly workingDaysPerMonth: number;
  /** Share of logged-in time spent on calls. */
  readonly occupancyPercent: number;
  readonly averageCallMinutes: number;
}

/** A country the customer calls, with its share of call minutes and the local numbers rented there. */
export interface DestinationInput {
  /** ISO 3166-1 alpha-2 country code; must exist in the rate card. */
  readonly country: string;
  readonly sharePercent: number;
  readonly numbers: number;
}

/** An outbound AI voice agent campaign. */
export interface AiCampaignInput {
  readonly name: string;
  readonly callsPerMonth: number;
  readonly answerRatePercent: number;
  readonly averageMinutes: number;
  readonly llmId: string;
}

export type WhatsappCategory = "marketing" | "utility";

/** A monthly volume of business-initiated WhatsApp template messages to one country. */
export interface WhatsappInput {
  readonly country: string;
  readonly category: WhatsappCategory;
  readonly messagesPerMonth: number;
}

/** The customer's order: every list can be empty (a la carte). */
export interface CalculatorInputs {
  readonly teams: readonly TeamInput[];
  readonly destinations: readonly DestinationInput[];
  readonly mobileSharePercent: number;
  readonly aiCampaigns: readonly AiCampaignInput[];
  readonly whatsapp: readonly WhatsappInput[];
  readonly recording: {
    readonly enabled: boolean;
    readonly sharePercent: number;
    readonly retentionDays: number;
  };
}

export type LineId =
  | "platform"
  | "humanVoice"
  | "phoneNumbers"
  | "aiAgent"
  | "aiCarrier"
  | "whatsapp"
  | "recordings";

export interface CostLine {
  readonly id: LineId;
  readonly monthlyMicros: Micros;
}

export interface CostBreakdown {
  readonly kind: RateCardKind;
  readonly currency: string;
  readonly lines: readonly CostLine[];
  readonly totalMicros: Micros;
  readonly metrics: {
    readonly agents: number;
    readonly humanMinutes: number;
    readonly humanBilledMinutes: number;
    readonly aiConnectedCalls: number;
    readonly aiMinutes: number;
    readonly recordingStorageGb: number;
    /** Blended carrier price per billed minute for the destination mix. */
    readonly carrierMinuteMicros: Micros;
    /** Everything except AI lines, divided by agents. */
    readonly perAgentMonthlyMicros: Micros;
    /** AI agent + LLM + carrier per connected AI minute. */
    readonly perAiMinuteMicros: Micros;
    /** AI cost per attempted AI call. */
    readonly perAiCallMicros: Micros;
  };
  /** Sum of the destination shares as entered; the engine normalises it to 100 %. */
  readonly mixTotalPercent: number;
  /** True when calls are ordered but no destination with a share is chosen, so call minutes cannot be priced. */
  readonly needsDestination: boolean;
}
