/**
 * Website strings, English source with Turkish translation (rulebook 10).
 * Keep keys identical across languages; the type below enforces it.
 */
export const languages = ["en", "tr"] as const;
export type Lang = (typeof languages)[number];

export const locales: Record<Lang, string> = { en: "en-GB", tr: "tr-TR" };

const en = {
  metaTitle: "Cost calculator · alotempo",
  metaDescription:
    "Estimate the monthly cost of running your call centre on alotempo: agents, carrier minutes by country, AI voice agents, WhatsApp, recordings and the platform itself.",
  langName: "English",
  otherLang: "Türkçe",
  skip: "Skip to the calculator",
  title: "What your call centre will cost on alotempo",
  lede: "Move the numbers to match your team. Every price is what you pay, per month, in US dollars, with conservative assumptions so the real bill lands at or below this estimate.",
  checked: "Prices checked {date}",
  totalLabel: "Estimated monthly total",
  perAgent: "per agent, without AI calls",
  perAiMinute: "per AI call minute",
  perAiCall: "per AI call attempt",
  excludes: "Excludes VAT and other taxes. An estimate, not a quote.",
  // Sections
  teamHeading: "Your team",
  agents: "Agents",
  hoursPerDay: "Hours per agent per day",
  workingDays: "Working days per month",
  occupancy: "Time on calls",
  occupancyHint: "Share of logged-in time spent talking. 70 % is typical for outbound teams.",
  averageCall: "Average call length",
  minutesUnit: "min",
  percentUnit: "%",
  daysUnit: "days",
  hoursUnit: "h",
  destinationsHeading: "Who you call",
  destinationsLede: "Share of call minutes and WhatsApp messages per country.",
  mobileShare: "Calls to mobile phones",
  mixTotal: "Total {value} %. We scale the mix to 100 %.",
  mixOk: "Total 100 %",
  numbersHeading: "Local phone numbers",
  numbersLede: "Numbers rented in each country to show a local caller ID.",
  noLocalNumber: "Not available",
  aiHeading: "AI voice agent calls",
  aiLede: "Outbound calls made by an AI voice agent that introduces itself as AI and hands over to a person when needed.",
  aiEnabled: "Include AI calls",
  aiCalls: "Calls attempted per month",
  aiAnswerRate: "Answered",
  aiAnswerRateHint: "Only answered calls are charged.",
  aiAverage: "Average answered call length",
  aiModel: "Language model",
  llm_fast: "Fast (recommended for scripted calls)",
  llm_advanced: "Advanced (complex conversations)",
  whatsappHeading: "WhatsApp",
  whatsappLede: "Template messages you start. Replies inside the 24-hour customer service window are free.",
  waMarketing: "Marketing templates per month",
  waUtility: "Utility templates per month",
  recordingHeading: "Call recording",
  recordingLede: "Off by default. Encrypted, stored in the EU, deleted automatically after the retention period.",
  recordingEnabled: "Record calls",
  recordingShare: "Calls recorded",
  recordingRetention: "Keep recordings for",
  breakdownHeading: "Monthly breakdown",
  line_platform: "Platform: hosting, security, backups and monitoring",
  line_humanVoice: "Agent call minutes",
  line_phoneNumbers: "Local phone numbers",
  line_aiAgent: "AI voice agent (voice and language model)",
  line_aiCarrier: "AI call minutes",
  line_whatsapp: "WhatsApp template messages",
  line_recordings: "Call recording storage",
  usageHeading: "What this covers",
  usageHumanMinutes: "{value} agent call minutes",
  usageAiMinutes: "{value} AI call minutes from {calls} answered calls",
  usageStorage: "{value} GB of recordings kept",
  blendedMinute: "{value} per agent call minute on average for your mix",
  ratesHeading: "Prices by country",
  ratesLede: "Per minute for calls, per month for numbers, per message for WhatsApp templates. Calls are billed per started minute.",
  colCountry: "Country",
  colLandline: "Landline",
  colMobile: "Mobile",
  colNumber: "Local number",
  colWaMarketing: "WhatsApp marketing",
  colWaUtility: "WhatsApp utility",
  assumptionsHeading: "How we estimate",
  assumptions: [
    "Agent minutes come from your team: agents × hours × working days × time on calls.",
    "Carriers bill every started minute, so we add half a minute to every call.",
    "AI calls are charged only when answered: the voice agent, the language model and the carrier minutes.",
    "The platform runs in the EU (Frankfurt) across two data centres, with a separate test environment, security monitoring and backups.",
    "Recordings are kept for the period you choose and then deleted automatically.",
  ],
  notIncludedHeading: "Not included",
  notIncluded: [
    "VAT and other taxes.",
    "Inbound calls, and calls to premium or special-service numbers (quoted on request).",
    "WhatsApp voice calling, which is not offered in the Gulf countries.",
    "Hardware and headsets.",
  ],
  sourcesHeading: "Price sources",
  sourcesLede: "Carrier, AI and cloud list prices as published by each provider on the date above.",
  footer: "alotempo is built and operated by SellTickets Ltd.",
} as const;

export type Messages = { readonly [K in keyof typeof en]: (typeof en)[K] extends readonly string[] ? readonly string[] : string };

const tr: Messages = {
  metaTitle: "Maliyet hesaplayıcı · alotempo",
  metaDescription:
    "Çağrı merkezinizi alotempo üzerinde çalıştırmanın aylık maliyetini hesaplayın: temsilciler, ülkelere göre operatör dakikaları, yapay zekâ sesli asistanlar, WhatsApp, kayıtlar ve platformun kendisi.",
  langName: "Türkçe",
  otherLang: "English",
  skip: "Hesaplayıcıya geç",
  title: "Çağrı merkeziniz alotempo'da ne kadara mal olur",
  lede: "Rakamları ekibinize göre değiştirin. Tüm fiyatlar ödeyeceğiniz aylık tutardır, ABD doları cinsindendir ve temkinli varsayımlara dayanır; gerçek faturanız bu tahminin altında ya da ona eşit olur.",
  checked: "Fiyatlar {date} tarihinde kontrol edildi",
  totalLabel: "Tahmini aylık toplam",
  perAgent: "temsilci başına, yapay zekâ aramaları hariç",
  perAiMinute: "yapay zekâ arama dakikası başına",
  perAiCall: "yapay zekâ arama denemesi başına",
  excludes: "KDV ve diğer vergiler hariçtir. Bir tahmindir, teklif değildir.",
  teamHeading: "Ekibiniz",
  agents: "Temsilci sayısı",
  hoursPerDay: "Temsilci başına günlük saat",
  workingDays: "Aylık iş günü",
  occupancy: "Görüşmede geçen süre",
  occupancyHint: "Oturum süresinin konuşarak geçen payı. Giden arama ekiplerinde %70 olağandır.",
  averageCall: "Ortalama görüşme süresi",
  minutesUnit: "dk",
  percentUnit: "%",
  daysUnit: "gün",
  hoursUnit: "sa",
  destinationsHeading: "Kimi arıyorsunuz",
  destinationsLede: "Ülkelere göre arama dakikası ve WhatsApp mesajı payı.",
  mobileShare: "Cep telefonlarına yapılan aramalar",
  mixTotal: "Toplam %{value}. Dağılımı %100'e ölçekliyoruz.",
  mixOk: "Toplam %100",
  numbersHeading: "Yerel telefon numaraları",
  numbersLede: "Yerel arayan numarası göstermek için her ülkede kiralanan numaralar.",
  noLocalNumber: "Mevcut değil",
  aiHeading: "Yapay zekâ sesli asistan aramaları",
  aiLede: "Kendini yapay zekâ olarak tanıtan ve gerektiğinde görüşmeyi bir temsilciye aktaran sesli asistanın yaptığı giden aramalar.",
  aiEnabled: "Yapay zekâ aramalarını dahil et",
  aiCalls: "Aylık arama denemesi",
  aiAnswerRate: "Cevaplanan",
  aiAnswerRateHint: "Yalnızca cevaplanan aramalar ücretlendirilir.",
  aiAverage: "Cevaplanan aramanın ortalama süresi",
  aiModel: "Dil modeli",
  llm_fast: "Hızlı (senaryolu aramalar için önerilir)",
  llm_advanced: "Gelişmiş (karmaşık görüşmeler)",
  whatsappHeading: "WhatsApp",
  whatsappLede: "Sizin başlattığınız şablon mesajlar. 24 saatlik müşteri hizmetleri penceresindeki yanıtlar ücretsizdir.",
  waMarketing: "Aylık pazarlama şablonu",
  waUtility: "Aylık bilgilendirme şablonu",
  recordingHeading: "Çağrı kaydı",
  recordingLede: "Varsayılan olarak kapalıdır. Şifrelenir, AB'de saklanır ve saklama süresi sonunda otomatik olarak silinir.",
  recordingEnabled: "Görüşmeleri kaydet",
  recordingShare: "Kaydedilen görüşmeler",
  recordingRetention: "Kayıtların saklanma süresi",
  breakdownHeading: "Aylık döküm",
  line_platform: "Platform: barındırma, güvenlik, yedekleme ve izleme",
  line_humanVoice: "Temsilci arama dakikaları",
  line_phoneNumbers: "Yerel telefon numaraları",
  line_aiAgent: "Yapay zekâ sesli asistan (ses ve dil modeli)",
  line_aiCarrier: "Yapay zekâ arama dakikaları",
  line_whatsapp: "WhatsApp şablon mesajları",
  line_recordings: "Çağrı kaydı depolama",
  usageHeading: "Bu tutarın kapsamı",
  usageHumanMinutes: "{value} temsilci arama dakikası",
  usageAiMinutes: "{calls} cevaplanan aramadan {value} yapay zekâ arama dakikası",
  usageStorage: "{value} GB saklanan kayıt",
  blendedMinute: "Arama dağılımınız için temsilci arama dakikası başına ortalama {value}",
  ratesHeading: "Ülkelere göre fiyatlar",
  ratesLede: "Aramalar dakika başına, numaralar aylık, WhatsApp şablonları mesaj başına. Aramalar başlayan her dakika üzerinden ücretlendirilir.",
  colCountry: "Ülke",
  colLandline: "Sabit hat",
  colMobile: "Cep",
  colNumber: "Yerel numara",
  colWaMarketing: "WhatsApp pazarlama",
  colWaUtility: "WhatsApp bilgilendirme",
  assumptionsHeading: "Nasıl hesaplıyoruz",
  assumptions: [
    "Temsilci dakikaları ekibinizden gelir: temsilci × saat × iş günü × görüşmede geçen süre.",
    "Operatörler başlayan her dakikayı ücretlendirir; bu yüzden her aramaya yarım dakika ekliyoruz.",
    "Yapay zekâ aramaları yalnızca cevaplandığında ücretlendirilir: sesli asistan, dil modeli ve operatör dakikaları.",
    "Platform AB'de (Frankfurt) iki veri merkezinde çalışır; ayrı bir test ortamı, güvenlik izleme ve yedekleme içerir.",
    "Kayıtlar seçtiğiniz süre boyunca saklanır, ardından otomatik olarak silinir.",
  ],
  notIncludedHeading: "Dahil olmayanlar",
  notIncluded: [
    "KDV ve diğer vergiler.",
    "Gelen aramalar ile özel servis ve katma değerli numaralara yapılan aramalar (talep üzerine fiyatlandırılır).",
    "Körfez ülkelerinde sunulmayan WhatsApp sesli arama.",
    "Donanım ve kulaklıklar.",
  ],
  sourcesHeading: "Fiyat kaynakları",
  sourcesLede: "Operatör, yapay zekâ ve bulut liste fiyatları, yukarıdaki tarihte her sağlayıcının yayımladığı şekliyle.",
  footer: "alotempo, SellTickets Ltd tarafından geliştirilir ve işletilir.",
};

export const messages: Record<Lang, Messages> = { en, tr };

/**
 * Strings for the internal cost model only. Kept apart from `messages` so that the
 * public build never ships them (scripts/assert-public-build.mjs checks this).
 */
export interface InternalMessages {
  readonly internalBanner: string;
  readonly colCost: string;
  readonly colPrice: string;
  readonly colMargin: string;
  readonly totalRow: string;
  readonly markup: string;
}

export const internalMessages: Record<Lang, InternalMessages> = {
  en: {
    internalBanner: "Internal view. Do not share: shows vendor cost and margin.",
    colCost: "Cost",
    colPrice: "Price",
    colMargin: "Margin",
    totalRow: "Total",
    markup: "Markup {value} %",
  },
  tr: {
    internalBanner: "Dahili görünüm. Paylaşmayın: tedarikçi maliyetini ve marjı gösterir.",
    colCost: "Maliyet",
    colPrice: "Fiyat",
    colMargin: "Marj",
    totalRow: "Toplam",
    markup: "Kâr payı %{value}",
  },
};

export function isLang(value: string | undefined): value is Lang {
  return value !== undefined && (languages as readonly string[]).includes(value);
}

/** Replaces {name} placeholders. Values are plain text; callers insert the result with textContent. */
export function format(template: string, values: Readonly<Record<string, string>>): string {
  return template.replace(/\{(\w+)\}/g, (match, key: string) => values[key] ?? match);
}
