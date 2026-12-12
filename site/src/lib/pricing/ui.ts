/**
 * Client-side behaviour of the cost calculator: reads the form, runs the engine, renders results.
 * All text is inserted with textContent; nothing from data is parsed as markup.
 */
import { calculate } from "./engine";
import type { CalculatorInputs, CostBreakdown, LineId, RateCard } from "./types";
import { format, type InternalMessages, type Messages } from "../../i18n/messages";

interface Payload {
  readonly locale: string;
  readonly card: RateCard;
  readonly defaults: CalculatorInputs;
  readonly t: Messages;
  readonly internal: { readonly cost: RateCard; readonly markupBasisPoints: number; readonly t: InternalMessages } | null;
}

type Mutable<T> = { -readonly [K in keyof T]: T[K] extends object ? Mutable<T[K]> : T[K] };

function el<K extends keyof HTMLElementTagNameMap>(tag: K, className?: string, text?: string): HTMLElementTagNameMap[K] {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function setPath(target: Record<string, unknown>, path: string, value: unknown): void {
  const keys = path.split(".");
  let node: Record<string, unknown> = target;
  for (const key of keys.slice(0, -1)) {
    const next = node[key];
    if (typeof next !== "object" || next === null) return;
    node = next as Record<string, unknown>;
  }
  const last = keys[keys.length - 1];
  if (last !== undefined && last in node) node[last] = value;
}

function readInputs(form: HTMLFormElement, defaults: CalculatorInputs): CalculatorInputs {
  const inputs = structuredClone(defaults) as Mutable<CalculatorInputs>;
  for (const field of form.querySelectorAll<HTMLInputElement | HTMLSelectElement>("[data-path]")) {
    const path = field.dataset["path"];
    if (!path) continue;
    let value: unknown;
    if (field instanceof HTMLInputElement && field.type === "checkbox") value = field.checked;
    else if (field instanceof HTMLInputElement && field.type === "number") value = field.value === "" ? 0 : Number(field.value);
    else value = field.value;
    setPath(inputs as unknown as Record<string, unknown>, path, value);
  }
  return inputs;
}

export function mount(root: HTMLElement): void {
  const dataNode = root.querySelector<HTMLScriptElement>("script[data-calculator-data]");
  const form = root.querySelector<HTMLFormElement>("form[data-form]");
  if (!dataNode?.textContent || !form) return;
  const data = JSON.parse(dataNode.textContent) as Payload;
  const { t, locale, card, internal } = data;

  const currency = (digits: number) =>
    new Intl.NumberFormat(locale, { style: "currency", currency: card.currency, currencyDisplay: "narrowSymbol", minimumFractionDigits: digits, maximumFractionDigits: digits });
  const whole = currency(0);
  const cents = currency(2);
  const perMinute = currency(4);
  const count = new Intl.NumberFormat(locale, { maximumFractionDigits: 0 });
  const usd = (micros: number, f: Intl.NumberFormat) => f.format(micros / 1_000_000);

  const out = (name: string) => root.querySelector<HTMLElement>(`[data-out="${name}"]`);
  const label = (id: LineId): string => (t as unknown as Record<string, string>)[`line_${id}`] ?? id;

  function render(price: CostBreakdown, cost: CostBreakdown | null, inputs: CalculatorInputs): void {
    const total = out("total");
    if (total) total.textContent = whole.format(price.totalMicros / 1_000_000);
    const perAgent = out("perAgent");
    if (perAgent) perAgent.textContent = usd(price.metrics.perAgentMonthlyMicros, whole);
    const perAiMinute = out("perAiMinute");
    if (perAiMinute) perAiMinute.textContent = usd(price.metrics.perAiMinuteMicros, cents);
    const perAiCall = out("perAiCall");
    if (perAiCall) perAiCall.textContent = usd(price.metrics.perAiCallMicros, cents);
    for (const node of root.querySelectorAll<HTMLElement>("[data-ai-only]")) node.hidden = !inputs.ai.enabled;
    for (const node of root.querySelectorAll<HTMLElement>("[data-ai-input]")) toggle(node, inputs.ai.enabled);
    for (const node of root.querySelectorAll<HTMLElement>("[data-rec-input]")) toggle(node, inputs.recording.enabled);

    const mix = out("mixTotal");
    if (mix) mix.textContent = Math.abs(price.mixTotalPercent - 100) < 1e-9 ? t.mixOk : format(t.mixTotal, { value: count.format(price.mixTotalPercent) });

    const lines = out("lines");
    if (lines) {
      const max = Math.max(1, ...price.lines.map((l) => l.monthlyMicros));
      const items = price.lines
        .filter((l) => l.monthlyMicros > 0)
        .sort((a, b) => b.monthlyMicros - a.monthlyMicros)
        .map((l) => {
          const li = el("li", "bar");
          const head = el("div", "bar-head");
          head.append(el("span", "bar-label", label(l.id)), el("span", "bar-value", usd(l.monthlyMicros, whole)));
          const track = el("div", "bar-track");
          const fill = el("div", "bar-fill");
          fill.style.width = `${Math.max(0.5, (l.monthlyMicros / max) * 100)}%`;
          track.append(fill);
          li.append(head, track);
          return li;
        });
      lines.replaceChildren(...items);
    }

    const rows = out("internalRows");
    if (rows && cost) {
      const tr = (name: string, c: number, p: number, strong = false) => {
        const row = el("tr", strong ? "strong" : undefined);
        const th = el("th", undefined, name);
        th.scope = "row";
        row.append(th, el("td", undefined, usd(c, whole)), el("td", undefined, usd(p, whole)), el("td", undefined, usd(p - c, whole)));
        return row;
      };
      const body = price.lines.map((l) => tr(label(l.id), cost.lines.find((x) => x.id === l.id)?.monthlyMicros ?? 0, l.monthlyMicros));
      body.push(tr(internal?.t.totalRow ?? "", cost.totalMicros, price.totalMicros, true));
      rows.replaceChildren(...body);
    }

    const usage = out("usage");
    if (usage) {
      const items = [
        format(t.usageHumanMinutes, { value: count.format(price.metrics.humanMinutes) }),
        format(t.blendedMinute, { value: usd(price.metrics.carrierMinuteMicros, perMinute) }),
      ];
      if (inputs.ai.enabled) {
        items.push(format(t.usageAiMinutes, { value: count.format(price.metrics.aiMinutes), calls: count.format(price.metrics.aiConnectedCalls) }));
      }
      if (inputs.recording.enabled) items.push(format(t.usageStorage, { value: count.format(price.metrics.recordingStorageGb) }));
      usage.replaceChildren(...items.map((text) => el("li", undefined, text)));
    }
  }

  function toggle(node: HTMLElement, enabled: boolean): void {
    if (enabled) node.removeAttribute("data-disabled");
    else node.setAttribute("data-disabled", "");
    for (const field of node.querySelectorAll<HTMLInputElement | HTMLSelectElement>("input, select")) field.disabled = !enabled;
  }

  function update(): void {
    if (!form) return;
    const inputs = readInputs(form, data.defaults);
    render(calculate(card, inputs), internal ? calculate(internal.cost, inputs) : null, inputs);
  }

  form.addEventListener("input", update);
  form.addEventListener("change", update);
  form.addEventListener("submit", (event) => event.preventDefault());
  update();
}
