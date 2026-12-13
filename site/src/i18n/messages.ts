/**
 * Website strings, English source with Turkish translation (rulebook 10).
 * Keep keys identical across languages; the type below enforces it.
 * Public strings never name a supplier (owner, 2026-12-13): suppliers are SellTickets' commercial secrets.
 */
export const languages = ["en", "tr"] as const;
export type Lang = (typeof languages)[number];

export const locales: Record<Lang, string> = { en: "en-GB", tr: "tr-TR" };

const en = {
  metaTitle: "Cost calculator · alotempo",
  metaDescription:
    "Build your own alotempo plan: add teams, AI voice agent campaigns, the countries you call and WhatsApp messages, and see an approximate monthly cost.",
  otherLang: "Türkçe",
  skip: "Skip to the calculator",
  noscript: "The calculator needs JavaScript. Please turn it on, or ask us for an estimate.",
  title: "Build your plan, see your monthly cost",
  lede: "Pick only what you need, like ordering from a menu: your agent teams, AI voice agent campaigns, the countries you call, WhatsApp messages and call recording. The total updates as you go.",
  checked: "Prices updated {date}",
  totalLabel: "Approximate monthly total",
  perAgent: "per agent, without AI calls",
  perAiMinute: "per answered AI call minute",
  perAiCall: "per AI call attempt",
  disclaimer:
    "This is an approximate estimate, not a quote. Actual charges may differ, depending on real usage, call lengths, destinations and price changes. Prices are in US dollars and exclude VAT and other taxes.",
  reset: "Start again from the example",
  remove: "Remove",
  removeItem: "Remove {name}",
  teamsHeading: "Agent teams",
  teamsLede: "People who make and take calls. Add a team for each shift or working pattern.",
  addTeam: "Add a team",
  teamDefaultName: "Team {n}",
  teamName: "Team name",
  agents: "Agents",
  hoursPerDay: "Hours per day",
  workingDays: "Working days per month",
  occupancy: "Time on calls",
  occupancyHint: "Share of working time spent talking. 70 % is typical for outbound teams.",
  averageCall: "Average call length",
  emptyTeams: "No agent teams. Add one if people will make or take calls.",
  destinationsHeading: "Countries you call",
  destinationsLede: "Each country's share of your call minutes, and the local numbers you want there so people see a local caller ID.",
  addDestination: "Add a country",
  chooseCountry: "Choose a country",
  share: "Share of minutes",
  numbers: "Local numbers",
  noLocalNumber: "Local numbers not available",
  mobileShare: "Calls to mobile phones",
  mixTotal: "Shares add up to {value} %. We scale them to 100 %.",
  needsDestination: "Add at least one country so we can price your call minutes.",
  emptyDestinations: "No countries yet.",
  aiHeading: "AI voice agent campaigns",
  aiLede: "Outbound calls made by an AI voice agent that says it is an AI and hands over to a person when needed. Only answered calls are charged.",
  addAi: "Add an AI campaign",
  aiDefaultName: "AI campaign {n}",
  aiName: "Campaign name",
  aiCalls: "Calls attempted per month",
  aiAnswerRate: "Answered",
  aiAverage: "Average answered call",
  aiModel: "AI level",
  llm_fast: "Standard: scripted calls",
  llm_advanced: "Advanced: complex conversations",
  emptyAi: "No AI campaigns.",
  whatsappHeading: "WhatsApp messages",
  whatsappLede: "Template messages you send first. Replies within 24 hours of a customer's message are free.",
  addWhatsapp: "Add WhatsApp messages",
  category: "Type",
  category_marketing: "Marketing",
  category_utility: "Service update",
  messagesPerMonth: "Messages per month",
  emptyWhatsapp: "No WhatsApp messages.",
  recordingHeading: "Call recording",
  recordingLede: "Off by default. Encrypted, stored in the EU, deleted automatically after the period you choose.",
  recordingEnabled: "Record calls",
  recordingShare: "Calls recorded",
  recordingRetention: "Keep recordings for",
  minutesUnit: "min",
  percentUnit: "%",
  daysUnit: "days",
  hoursUnit: "h",
  breakdownHeading: "Your monthly estimate",
  platformIncluded: "Always included: secure EU hosting in two data centres, a separate test environment, security monitoring, backups and support.",
  line_platform: "alotempo platform",
  line_humanVoice: "Agent call minutes",
  line_phoneNumbers: "Local phone numbers",
  line_aiAgent: "AI voice agent",
  line_aiCarrier: "AI call minutes",
  line_whatsapp: "WhatsApp messages",
  line_recordings: "Call recording storage",
  usageHeading: "What this covers",
  usageHumanMinutes: "{value} agent call minutes from {agents} agents",
  usageAiMinutes: "{value} AI call minutes from {calls} answered calls",
  usageStorage: "{value} GB of recordings kept",
  blendedMinute: "{value} per agent call minute on average for your countries",
  ratesHeading: "Prices by country",
  ratesLede: "Calls per minute, numbers per month, WhatsApp per message. Calls are billed per started minute.",
  colCountry: "Country",
  colLandline: "Landline",
  colMobile: "Mobile",
  colNumber: "Local number",
  colWaMarketing: "WhatsApp marketing",
  colWaUtility: "WhatsApp service",
  notAvailable: "Not available",
  assumptionsHeading: "How we estimate",
  assumptions: [
    "Agent minutes come from each team: agents × hours × working days × time on calls.",
    "Calls are billed per started minute, so we add half a minute to every call.",
    "AI calls are charged only when answered.",
    "We price generously on purpose, so a real bill should land close to or below this estimate.",
  ],
  notIncludedHeading: "Not included",
  notIncluded: [
    "VAT and other taxes.",
    "Inbound calls, and calls to premium or special-service numbers (quoted on request).",
    "WhatsApp voice calls.",
    "Headsets and other hardware.",
  ],
  footer: "alotempo is built and operated by SellTickets Ltd.",
} as const;

export type Messages = { readonly [K in keyof typeof en]: (typeof en)[K] extends readonly string[] ? readonly string[] : string };

const tr: Messages = {
  metaTitle: "Maliyet hesaplayıcı · alotempo",
  metaDescription:
    "Kendi alotempo planınızı oluşturun: ekipler, yapay zekâ sesli asistan kampanyaları, aradığınız ülkeler ve WhatsApp mesajları ekleyin, yaklaşık aylık maliyeti görün.",
  otherLang: "English",
  skip: "Hesaplayıcıya geç",
  noscript: "Hesaplayıcı JavaScript gerektirir. Lütfen açın ya da bizden tahmin isteyin.",
  title: "Planınızı oluşturun, aylık maliyetinizi görün",
  lede: "Menüden sipariş verir gibi yalnızca ihtiyacınız olanı seçin: temsilci ekipleriniz, yapay zekâ sesli asistan kampanyalarınız, aradığınız ülkeler, WhatsApp mesajları ve çağrı kaydı. Toplam siz seçtikçe güncellenir.",
  checked: "Fiyatlar {date} tarihinde güncellendi",
  totalLabel: "Yaklaşık aylık toplam",
  perAgent: "temsilci başına, yapay zekâ aramaları hariç",
  perAiMinute: "cevaplanan yapay zekâ arama dakikası başına",
  perAiCall: "yapay zekâ arama denemesi başına",
  disclaimer:
    "Bu yaklaşık bir tahmindir, teklif değildir. Gerçek ücretler; fiili kullanıma, görüşme sürelerine, aranan ülkelere ve fiyat değişikliklerine göre farklılık gösterebilir. Fiyatlar ABD doları cinsindendir; KDV ve diğer vergiler hariçtir.",
  reset: "Örnekten yeniden başla",
  remove: "Kaldır",
  removeItem: "Kaldır: {name}",
  teamsHeading: "Temsilci ekipleri",
  teamsLede: "Arama yapan ve aramaları karşılayan kişiler. Her vardiya ya da çalışma düzeni için bir ekip ekleyin.",
  addTeam: "Ekip ekle",
  teamDefaultName: "Ekip {n}",
  teamName: "Ekip adı",
  agents: "Temsilci",
  hoursPerDay: "Günlük saat",
  workingDays: "Aylık iş günü",
  occupancy: "Görüşmede geçen süre",
  occupancyHint: "Çalışma süresinin konuşarak geçen payı. Giden arama ekiplerinde %70 olağandır.",
  averageCall: "Ortalama görüşme süresi",
  emptyTeams: "Temsilci ekibi yok. Arama yapacak ya da karşılayacak kişiler varsa bir ekip ekleyin.",
  destinationsHeading: "Aradığınız ülkeler",
  destinationsLede: "Her ülkenin arama dakikalarınızdaki payı ve aranan kişilerin yerel numara görmesi için orada istediğiniz yerel numaralar.",
  addDestination: "Ülke ekle",
  chooseCountry: "Ülke seçin",
  share: "Dakika payı",
  numbers: "Yerel numara",
  noLocalNumber: "Yerel numara sunulmuyor",
  mobileShare: "Cep telefonlarına yapılan aramalar",
  mixTotal: "Paylar toplamı %{value}. %100'e ölçekliyoruz.",
  needsDestination: "Arama dakikalarınızı fiyatlayabilmemiz için en az bir ülke ekleyin.",
  emptyDestinations: "Henüz ülke yok.",
  aiHeading: "Yapay zekâ sesli asistan kampanyaları",
  aiLede: "Yapay zekâ olduğunu söyleyen ve gerektiğinde görüşmeyi bir temsilciye aktaran sesli asistanın yaptığı giden aramalar. Yalnızca cevaplanan aramalar ücretlendirilir.",
  addAi: "Yapay zekâ kampanyası ekle",
  aiDefaultName: "Yapay zekâ kampanyası {n}",
  aiName: "Kampanya adı",
  aiCalls: "Aylık arama denemesi",
  aiAnswerRate: "Cevaplanan",
  aiAverage: "Cevaplanan aramanın ortalama süresi",
  aiModel: "Yapay zekâ düzeyi",
  llm_fast: "Standart: senaryolu aramalar",
  llm_advanced: "Gelişmiş: karmaşık görüşmeler",
  emptyAi: "Yapay zekâ kampanyası yok.",
  whatsappHeading: "WhatsApp mesajları",
  whatsappLede: "İlk sizin gönderdiğiniz şablon mesajlar. Müşterinin mesajından sonraki 24 saat içindeki yanıtlar ücretsizdir.",
  addWhatsapp: "WhatsApp mesajı ekle",
  category: "Tür",
  category_marketing: "Pazarlama",
  category_utility: "Hizmet bildirimi",
  messagesPerMonth: "Aylık mesaj",
  emptyWhatsapp: "WhatsApp mesajı yok.",
  recordingHeading: "Çağrı kaydı",
  recordingLede: "Varsayılan olarak kapalıdır. Şifrelenir, AB'de saklanır ve seçtiğiniz sürenin sonunda otomatik olarak silinir.",
  recordingEnabled: "Görüşmeleri kaydet",
  recordingShare: "Kaydedilen görüşmeler",
  recordingRetention: "Kayıtların saklanma süresi",
  minutesUnit: "dk",
  percentUnit: "%",
  daysUnit: "gün",
  hoursUnit: "sa",
  breakdownHeading: "Aylık tahmininiz",
  platformIncluded: "Her zaman dahil: iki veri merkezinde güvenli AB barındırma, ayrı test ortamı, güvenlik izleme, yedekleme ve destek.",
  line_platform: "alotempo platformu",
  line_humanVoice: "Temsilci arama dakikaları",
  line_phoneNumbers: "Yerel telefon numaraları",
  line_aiAgent: "Yapay zekâ sesli asistan",
  line_aiCarrier: "Yapay zekâ arama dakikaları",
  line_whatsapp: "WhatsApp mesajları",
  line_recordings: "Çağrı kaydı depolama",
  usageHeading: "Bu tutarın kapsamı",
  usageHumanMinutes: "{agents} temsilciden {value} arama dakikası",
  usageAiMinutes: "{calls} cevaplanan aramadan {value} yapay zekâ arama dakikası",
  usageStorage: "{value} GB saklanan kayıt",
  blendedMinute: "Ülkeleriniz için temsilci arama dakikası başına ortalama {value}",
  ratesHeading: "Ülkelere göre fiyatlar",
  ratesLede: "Aramalar dakika başına, numaralar aylık, WhatsApp mesaj başına. Aramalar başlayan her dakika üzerinden ücretlendirilir.",
  colCountry: "Ülke",
  colLandline: "Sabit hat",
  colMobile: "Cep",
  colNumber: "Yerel numara",
  colWaMarketing: "WhatsApp pazarlama",
  colWaUtility: "WhatsApp hizmet",
  notAvailable: "Sunulmuyor",
  assumptionsHeading: "Nasıl hesaplıyoruz",
  assumptions: [
    "Temsilci dakikaları her ekipten gelir: temsilci × saat × iş günü × görüşmede geçen süre.",
    "Aramalar başlayan her dakika üzerinden ücretlendirilir; bu yüzden her aramaya yarım dakika ekliyoruz.",
    "Yapay zekâ aramaları yalnızca cevaplandığında ücretlendirilir.",
    "Bilerek cömert fiyatlıyoruz; gerçek fatura bu tahmine yakın ya da altında olmalıdır.",
  ],
  notIncludedHeading: "Dahil olmayanlar",
  notIncluded: [
    "KDV ve diğer vergiler.",
    "Gelen aramalar ile özel servis ve katma değerli numaralara yapılan aramalar (talep üzerine fiyatlandırılır).",
    "WhatsApp sesli aramaları.",
    "Kulaklık ve diğer donanımlar.",
  ],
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
  readonly sourcesHeading: string;
}

export const internalMessages: Record<Lang, InternalMessages> = {
  en: {
    internalBanner: "Internal view. Do not share: shows suppliers, vendor cost and margin.",
    colCost: "Cost",
    colPrice: "Price",
    colMargin: "Margin",
    totalRow: "Total",
    markup: "Markup {value} %",
    sourcesHeading: "Supplier price sources",
  },
  tr: {
    internalBanner: "Dahili görünüm. Paylaşmayın: tedarikçileri, maliyeti ve marjı gösterir.",
    colCost: "Maliyet",
    colPrice: "Fiyat",
    colMargin: "Marj",
    totalRow: "Toplam",
    markup: "Kâr payı %{value}",
    sourcesHeading: "Tedarikçi fiyat kaynakları",
  },
};

export function isLang(value: string | undefined): value is Lang {
  return value !== undefined && (languages as readonly string[]).includes(value);
}

/** Replaces {name} placeholders. Values are plain text; callers insert the result with textContent. */
export function format(template: string, values: Readonly<Record<string, string>>): string {
  return template.replace(/\{(\w+)\}/g, (match, key: string) => values[key] ?? match);
}
