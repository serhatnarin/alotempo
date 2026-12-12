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

export interface CalculatorInputs {
  readonly agents: number;
  readonly hoursPerDay: number;
  readonly workingDaysPerMonth: number;
  readonly occupancyPercent: number;
  readonly averageHumanCallMinutes: number;
  readonly mobileSharePercent: number;
  /** Share of call minutes (and WhatsApp messages) per destination, in percent. */
  readonly mix: Readonly<Record<string, number>>;
  /** Local voice numbers rented per destination. */
  readonly numbers: Readonly<Record<string, number>>;
  readonly ai: {
    readonly enabled: boolean;
    readonly callsPerMonth: number;
    readonly answerRatePercent: number;
    readonly averageMinutes: number;
    readonly llmId: string;
  };
  readonly whatsapp: {
    readonly marketingPerMonth: number;
    readonly utilityPerMonth: number;
  };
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
  /** Sum of the destination mix as entered; the engine normalises it to 100 %. */
  readonly mixTotalPercent: number;
}
