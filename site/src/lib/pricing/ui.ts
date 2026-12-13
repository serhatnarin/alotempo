/**
 * Client-side behaviour of the cost calculator: an a-la-carte order the visitor builds by adding and
 * removing teams, countries, AI campaigns and WhatsApp messages. Runs the engine on every change.
 * All text is inserted with textContent; nothing typed or loaded is ever parsed as markup.
 */
import { calculate } from "./engine";
import type {
  AiCampaignInput,
  CalculatorInputs,
  CostBreakdown,
  DestinationInput,
  LineId,
  RateCard,
  TeamInput,
  WhatsappCategory,
  WhatsappInput,
} from "./types";
import { format, type InternalMessages, type Messages } from "../../i18n/messages";

interface Payload {
  readonly locale: string;
  readonly card: RateCard;
  readonly defaults: CalculatorInputs;
  readonly countryNames: Readonly<Record<string, string>>;
  readonly t: Messages;
  readonly internal: { readonly cost: RateCard; readonly markupBasisPoints: number; readonly t: InternalMessages } | null;
}

type Mutable<T> = { -readonly [K in keyof T]: T[K] extends readonly (infer U)[] ? Mutable<U>[] : T[K] extends object ? Mutable<T[K]> : T[K] };
type State = Mutable<CalculatorInputs>;
type ListName = "teams" | "destinations" | "aiCampaigns" | "whatsapp";

const SAVED_ORDER_SLOT = "alotempo.calculator.v2";
const LISTS: readonly ListName[] = ["teams", "destinations", "aiCampaigns", "whatsapp"];
const CATEGORIES: readonly WhatsappCategory[] = ["marketing", "utility"];

function el<K extends keyof HTMLElementTagNameMap>(tag: K, className?: string, text?: string): HTMLElementTagNameMap[K] {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

const isRecord = (v: unknown): v is Record<string, unknown> => typeof v === "object" && v !== null;
const num = (v: unknown, fallback: number): number => (typeof v === "number" && Number.isFinite(v) ? v : fallback);
const str = (v: unknown, fallback: string): string => (typeof v === "string" ? v.slice(0, 60) : fallback);

/** Rebuilds a saved order field by field, so a damaged or outdated save can never break the page. */
function sanitise(raw: unknown, defaults: CalculatorInputs, card: RateCard): State | null {
  if (!isRecord(raw)) return null;
  const countries = new Set(card.destinations.map((d) => d.country));
  const llms = new Set(card.llm.map((l) => l.id));
  const list = (v: unknown): Record<string, unknown>[] => (Array.isArray(v) ? v.filter(isRecord).slice(0, 50) : []);
  const rec = isRecord(raw["recording"]) ? raw["recording"] : {};
  return {
    teams: list(raw["teams"]).map((t) => ({
      name: str(t["name"], ""),
      agents: num(t["agents"], 0),
      hoursPerDay: num(t["hoursPerDay"], 0),
      workingDaysPerMonth: num(t["workingDaysPerMonth"], 0),
      occupancyPercent: num(t["occupancyPercent"], 0),
      averageCallMinutes: num(t["averageCallMinutes"], 0),
    })),
    destinations: list(raw["destinations"])
      .filter((d) => typeof d["country"] === "string" && countries.has(d["country"]))
      .map((d) => ({ country: d["country"] as string, sharePercent: num(d["sharePercent"], 0), numbers: num(d["numbers"], 0) })),
    mobileSharePercent: num(raw["mobileSharePercent"], defaults.mobileSharePercent),
    aiCampaigns: list(raw["aiCampaigns"]).map((c) => ({
      name: str(c["name"], ""),
      callsPerMonth: num(c["callsPerMonth"], 0),
      answerRatePercent: num(c["answerRatePercent"], 0),
      averageMinutes: num(c["averageMinutes"], 0),
      llmId: typeof c["llmId"] === "string" && llms.has(c["llmId"]) ? c["llmId"] : (card.llm[0]?.id ?? ""),
    })),
    whatsapp: list(raw["whatsapp"])
      .filter((w) => typeof w["country"] === "string" && countries.has(w["country"]))
      .map((w) => ({
        country: w["country"] as string,
        category: w["category"] === "utility" ? "utility" : "marketing",
        messagesPerMonth: num(w["messagesPerMonth"], 0),
      })),
    recording: {
      enabled: typeof rec["enabled"] === "boolean" ? rec["enabled"] : defaults.recording.enabled,
      sharePercent: num(rec["sharePercent"], defaults.recording.sharePercent),
      retentionDays: num(rec["retentionDays"], defaults.recording.retentionDays),
    },
  };
}

function load(defaults: CalculatorInputs, card: RateCard): State {
  try {
    const saved = window.localStorage.getItem(SAVED_ORDER_SLOT);
    if (saved) {
      const state = sanitise(JSON.parse(saved), defaults, card);
      if (state) return state;
    }
  } catch {
    // Storage can be unavailable (private mode, sandboxed frames); the example order is used instead.
  }
  return structuredClone(defaults) as State;
}

function save(state: State): void {
  try {
    window.localStorage.setItem(SAVED_ORDER_SLOT, JSON.stringify(state));
  } catch {
    // Remembering the order is a convenience only.
  }
}

export function mount(root: HTMLElement): void {
  const dataNode = root.querySelector<HTMLScriptElement>("script[data-calculator-data]");
  const form = root.querySelector<HTMLFormElement>("form[data-form]");
  if (!dataNode?.textContent || !form) return;
  const data = JSON.parse(dataNode.textContent) as Payload;
  const { t, locale, card, internal, countryNames } = data;
  const rates = new Map(card.destinations.map((d) => [d.country, d]));
  const collator = new Intl.Collator(locale);
  const countryName = (code: string): string => countryNames[code] ?? code;
  const allCountries = [...rates.keys()].sort((a, b) => collator.compare(countryName(a), countryName(b)));
  const msg = (key: string): string => (t as unknown as Record<string, string>)[key] ?? key;

  let state = load(data.defaults, card);

  const money = (digits: number) =>
    new Intl.NumberFormat(locale, { style: "currency", currency: card.currency, currencyDisplay: "narrowSymbol", minimumFractionDigits: digits, maximumFractionDigits: digits });
  const whole = money(0);
  const cents = money(2);
  const perMinute = money(4);
  const count = new Intl.NumberFormat(locale, { maximumFractionDigits: 0 });
  const usd = (micros: number, f: Intl.NumberFormat) => f.format(micros / 1_000_000);
  const out = (name: string) => root.querySelector<HTMLElement>(`[data-out="${name}"]`);

  // ---- Building rows -------------------------------------------------------------------------

  function field(list: ListName, index: number, key: string, label: string, value: number, opts: { unit?: string; step?: string; max?: string; hint?: string } = {}): HTMLElement {
    const id = `${list}-${index}-${key}`;
    const wrap = el("div", "field");
    const lab = el("label", undefined, label);
    lab.htmlFor = id;
    if (opts.hint) lab.append(el("small", undefined, opts.hint));
    const input = el("input");
    input.id = id;
    input.type = "number";
    input.inputMode = opts.step && opts.step.includes(".") ? "decimal" : "numeric";
    input.min = "0";
    if (opts.max) input.max = opts.max;
    input.step = opts.step ?? "1";
    input.value = String(value);
    input.dataset["list"] = list;
    input.dataset["index"] = String(index);
    input.dataset["field"] = key;
    const control = el("span", "unit");
    control.append(input);
    if (opts.unit) control.append(el("span", undefined, opts.unit));
    wrap.append(lab, control);
    return wrap;
  }

  function nameInput(list: ListName, index: number, value: string, label: string, placeholder: string): HTMLInputElement {
    const input = el("input", "name");
    input.type = "text";
    input.maxLength = 60;
    input.value = value;
    input.placeholder = placeholder;
    input.setAttribute("aria-label", label);
    input.dataset["list"] = list;
    input.dataset["index"] = String(index);
    input.dataset["field"] = "name";
    return input;
  }

  function select(list: ListName, index: number, key: string, label: string, options: readonly [string, string][], value: string): HTMLElement {
    const id = `${list}-${index}-${key}`;
    const wrap = el("div", "field");
    const lab = el("label", undefined, label);
    lab.htmlFor = id;
    const s = el("select");
    s.id = id;
    s.dataset["list"] = list;
    s.dataset["index"] = String(index);
    s.dataset["field"] = key;
    for (const [v, text] of options) {
      const o = el("option", undefined, text);
      o.value = v;
      o.selected = v === value;
      s.append(o);
    }
    wrap.append(lab, s);
    return wrap;
  }

  function removeButton(list: ListName, index: number, name: string): HTMLButtonElement {
    const b = el("button", "remove", t.remove);
    b.type = "button";
    b.dataset["action"] = "remove";
    b.dataset["list"] = list;
    b.dataset["index"] = String(index);
    b.setAttribute("aria-label", format(t.removeItem, { name }));
    return b;
  }

  function item(head: HTMLElement[], fields: HTMLElement[], note?: string): HTMLLIElement {
    const li = el("li", "item");
    const h = el("div", "item-head");
    h.append(...head);
    const grid = el("div", "fields");
    grid.append(...fields);
    li.append(h, grid);
    if (note) li.append(el("p", "hint", note));
    return li;
  }

  const teamName = (team: TeamInput, i: number) => team.name.trim() || format(t.teamDefaultName, { n: String(i + 1) });
  const aiName = (c: AiCampaignInput, i: number) => c.name.trim() || format(t.aiDefaultName, { n: String(i + 1) });

  const builders: Record<ListName, () => HTMLLIElement[]> = {
    teams: () =>
      state.teams.map((team, i) =>
        item(
          [nameInput("teams", i, team.name, t.teamName, format(t.teamDefaultName, { n: String(i + 1) })), removeButton("teams", i, teamName(team, i))],
          [
            field("teams", i, "agents", t.agents, team.agents),
            field("teams", i, "hoursPerDay", t.hoursPerDay, team.hoursPerDay, { unit: t.hoursUnit, step: "0.5", max: "24" }),
            field("teams", i, "workingDaysPerMonth", t.workingDays, team.workingDaysPerMonth, { unit: t.daysUnit, max: "31" }),
            field("teams", i, "occupancyPercent", t.occupancy, team.occupancyPercent, { unit: t.percentUnit, step: "5", max: "100", hint: t.occupancyHint }),
            field("teams", i, "averageCallMinutes", t.averageCall, team.averageCallMinutes, { unit: t.minutesUnit, step: "0.5" }),
          ],
        ),
      ),
    destinations: () => {
      const used = new Set(state.destinations.map((d) => d.country));
      return state.destinations.map((d, i) => {
        const options = allCountries.filter((c) => c === d.country || !used.has(c)).map((c): [string, string] => [c, countryName(c)]);
        const rate = rates.get(d.country);
        const fields = [field("destinations", i, "sharePercent", t.share, d.sharePercent, { unit: t.percentUnit, max: "100" })];
        if (rate?.numberMonthlyMicros !== null) fields.push(field("destinations", i, "numbers", t.numbers, d.numbers));
        const country = select("destinations", i, "country", t.colCountry, options, d.country);
        country.classList.add("country");
        return item([country, removeButton("destinations", i, countryName(d.country))], fields, rate?.numberMonthlyMicros === null ? t.noLocalNumber : undefined);
      });
    },
    aiCampaigns: () =>
      state.aiCampaigns.map((c, i) =>
        item(
          [nameInput("aiCampaigns", i, c.name, t.aiName, format(t.aiDefaultName, { n: String(i + 1) })), removeButton("aiCampaigns", i, aiName(c, i))],
          [
            field("aiCampaigns", i, "callsPerMonth", t.aiCalls, c.callsPerMonth, { step: "100" }),
            field("aiCampaigns", i, "answerRatePercent", t.aiAnswerRate, c.answerRatePercent, { unit: t.percentUnit, step: "5", max: "100" }),
            field("aiCampaigns", i, "averageMinutes", t.aiAverage, c.averageMinutes, { unit: t.minutesUnit, step: "0.5" }),
            select("aiCampaigns", i, "llmId", t.aiModel, card.llm.map((l): [string, string] => [l.id, msg(`llm_${l.id}`)]), c.llmId),
          ],
        ),
      ),
    whatsapp: () =>
      state.whatsapp.map((w, i) => {
        const country = select("whatsapp", i, "country", t.colCountry, allCountries.map((c): [string, string] => [c, countryName(c)]), w.country);
        country.classList.add("country");
        return item(
          [country, removeButton("whatsapp", i, `${countryName(w.country)} ${msg(`category_${w.category}`)}`)],
          [
            select("whatsapp", i, "category", t.category, CATEGORIES.map((c): [string, string] => [c, msg(`category_${c}`)]), w.category),
            field("whatsapp", i, "messagesPerMonth", t.messagesPerMonth, w.messagesPerMonth, { step: "100" }),
          ],
        );
      }),
  };

  const empties: Record<ListName, string> = { teams: t.emptyTeams, destinations: t.emptyDestinations, aiCampaigns: t.emptyAi, whatsapp: t.emptyWhatsapp };

  function renderList(list: ListName): void {
    const container = root.querySelector<HTMLElement>(`[data-list-items="${list}"]`);
    if (!container) return;
    const rows = builders[list]();
    container.replaceChildren(...(rows.length > 0 ? rows : [el("li", "empty", empties[list])]));
    const add = root.querySelector<HTMLButtonElement>(`[data-action="add"][data-list="${list}"]`);
    if (add && list === "destinations") add.disabled = state.destinations.length >= allCountries.length;
  }

  function renderAll(): void {
    for (const list of LISTS) renderList(list);
    const mobile = root.querySelector<HTMLInputElement>("#mobileShare");
    if (mobile) mobile.value = String(state.mobileSharePercent);
    const recEnabled = root.querySelector<HTMLInputElement>("#recEnabled");
    if (recEnabled) recEnabled.checked = state.recording.enabled;
    const recShare = root.querySelector<HTMLInputElement>("#recShare");
    if (recShare) recShare.value = String(state.recording.sharePercent);
    const recRetention = root.querySelector<HTMLInputElement>("#recRetention");
    if (recRetention) recRetention.value = String(state.recording.retentionDays);
  }

  // ---- Results -------------------------------------------------------------------------------

  function label(id: LineId): string {
    return msg(`line_${id}`);
  }

  function renderResults(price: CostBreakdown, cost: CostBreakdown | null): void {
    const set = (name: string, text: string) => {
      const node = out(name);
      if (node) node.textContent = text;
    };
    set("total", whole.format(price.totalMicros / 1_000_000));
    set("perAgent", price.metrics.agents > 0 ? usd(price.metrics.perAgentMonthlyMicros, whole) : "–");
    set("perAiMinute", price.metrics.aiMinutes > 0 ? usd(price.metrics.perAiMinuteMicros, cents) : "–");
    set("perAiCall", price.metrics.perAiCallMicros > 0 ? usd(price.metrics.perAiCallMicros, cents) : "–");
    for (const node of root.querySelectorAll<HTMLElement>("[data-rec-input]")) {
      node.toggleAttribute("data-disabled", !state.recording.enabled);
      for (const f of node.querySelectorAll("input")) f.disabled = !state.recording.enabled;
    }

    const mix = out("mixTotal");
    if (mix) {
      const warn = price.needsDestination;
      mix.classList.toggle("warn", warn);
      mix.textContent = warn
        ? t.needsDestination
        : state.destinations.length > 0 && Math.abs(price.mixTotalPercent - 100) > 1e-9
          ? format(t.mixTotal, { value: count.format(price.mixTotalPercent) })
          : "";
    }

    const lines = out("lines");
    if (lines) {
      const max = Math.max(1, ...price.lines.map((l) => l.monthlyMicros));
      lines.replaceChildren(
        ...price.lines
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
          }),
      );
    }

    const rows = out("internalRows");
    if (rows && cost && internal) {
      const tr = (name: string, c: number, p: number, strong = false) => {
        const row = el("tr", strong ? "strong" : undefined);
        const th = el("th", undefined, name);
        th.scope = "row";
        row.append(th, el("td", undefined, usd(c, whole)), el("td", undefined, usd(p, whole)), el("td", undefined, usd(p - c, whole)));
        return row;
      };
      const body = price.lines.map((l) => tr(label(l.id), cost.lines.find((x) => x.id === l.id)?.monthlyMicros ?? 0, l.monthlyMicros));
      body.push(tr(internal.t.totalRow, cost.totalMicros, price.totalMicros, true));
      rows.replaceChildren(...body);
    }

    const usage = out("usage");
    if (usage) {
      const items: string[] = [];
      if (price.metrics.humanMinutes > 0) {
        items.push(format(t.usageHumanMinutes, { value: count.format(price.metrics.humanMinutes), agents: count.format(price.metrics.agents) }));
      }
      if (price.metrics.carrierMinuteMicros > 0) items.push(format(t.blendedMinute, { value: usd(price.metrics.carrierMinuteMicros, perMinute) }));
      if (price.metrics.aiMinutes > 0) {
        items.push(format(t.usageAiMinutes, { value: count.format(price.metrics.aiMinutes), calls: count.format(price.metrics.aiConnectedCalls) }));
      }
      if (price.metrics.recordingStorageGb > 0) items.push(format(t.usageStorage, { value: count.format(price.metrics.recordingStorageGb) }));
      usage.replaceChildren(...items.map((text) => el("li", undefined, text)));
    }
  }

  function update(): void {
    save(state);
    renderResults(calculate(card, state), internal ? calculate(internal.cost, state) : null);
  }

  // ---- Events --------------------------------------------------------------------------------

  function onField(target: EventTarget | null, commit: boolean): void {
    if (!(target instanceof HTMLInputElement || target instanceof HTMLSelectElement)) return;
    if (target.id === "mobileShare") state.mobileSharePercent = Number(target.value);
    else if (target.id === "recEnabled" && target instanceof HTMLInputElement) state.recording.enabled = target.checked;
    else if (target.id === "recShare") state.recording.sharePercent = Number(target.value);
    else if (target.id === "recRetention") state.recording.retentionDays = Number(target.value);
    else {
      const list = target.dataset["list"] as ListName | undefined;
      const index = Number(target.dataset["index"]);
      const key = target.dataset["field"];
      if (!list || !LISTS.includes(list) || !key) return;
      const row = state[list][index] as unknown as Record<string, unknown> | undefined;
      if (!row || !(key in row)) return;
      row[key] = typeof row[key] === "number" ? (target.value === "" ? 0 : Number(target.value)) : target.value;
      // A changed country or category changes other rows' options and labels.
      if (commit && (key === "country" || key === "category")) renderList(list);
    }
    update();
  }

  form.addEventListener("input", (e) => onField(e.target, false));
  form.addEventListener("change", (e) => onField(e.target, true));
  form.addEventListener("submit", (e) => e.preventDefault());

  const newRow: Record<ListName, () => TeamInput | DestinationInput | AiCampaignInput | WhatsappInput | null> = {
    teams: () => ({ name: "", agents: 10, hoursPerDay: 8, workingDaysPerMonth: 22, occupancyPercent: 70, averageCallMinutes: 3 }),
    destinations: () => {
      const used = new Set(state.destinations.map((d) => d.country));
      const next = allCountries.find((c) => !used.has(c));
      return next ? { country: next, sharePercent: 10, numbers: 0 } : null;
    },
    aiCampaigns: () => ({ name: "", callsPerMonth: 1000, answerRatePercent: 45, averageMinutes: 2, llmId: card.llm[0]?.id ?? "" }),
    whatsapp: () => ({ country: state.destinations[0]?.country ?? allCountries[0] ?? "", category: "marketing", messagesPerMonth: 1000 }),
  };

  root.addEventListener("click", (e) => {
    const button = e.target instanceof Element ? e.target.closest<HTMLButtonElement>("button[data-action]") : null;
    if (!button) return;
    const action = button.dataset["action"];
    if (action === "reset") {
      state = structuredClone(data.defaults) as State;
      renderAll();
      update();
      return;
    }
    const list = button.dataset["list"] as ListName | undefined;
    if (!list || !LISTS.includes(list)) return;
    if (action === "add") {
      const row = newRow[list]();
      if (!row) return;
      (state[list] as unknown[]).push(row);
      renderList(list);
      update();
      const items = root.querySelectorAll<HTMLElement>(`[data-list-items="${list}"] .item`);
      items[items.length - 1]?.querySelector<HTMLElement>("input, select")?.focus();
    } else if (action === "remove") {
      const fieldset = button.closest("fieldset");
      const index = Number(button.dataset["index"]);
      (state[list] as unknown[]).splice(index, 1);
      renderList(list);
      update();
      fieldset?.querySelector<HTMLElement>(`[data-action="add"]`)?.focus();
    }
  });

  renderAll();
  update();
}
