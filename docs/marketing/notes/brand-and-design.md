# Brand and design · Marka ve tasarım

### Designed for Turkish and English alike
TR: Türkçe ve İngilizce için eşit özenle tasarlandı
- Status: decided
- Why it matters: the alotempo typeface renders every Turkish character (İ, ı, Ş, ş, Ğ, ğ) and Turkish capitalisation correctly, so Turkish screens and documents look as polished as English ones.
- Evidence: ADR-0029, brand/README.md
- Since: 2026-12-12

### No third-party font tracking
TR: Üçüncü taraf yazı tipi takibi yok
- Status: decided
- Why it matters: fonts are served from alotempo itself, not from an outside font service, so opening the site or the app sends no visitor data to another company.
- Evidence: ADR-0019, ADR-0029
- Since: 2026-12-12

### Motion that respects your settings
TR: Ayarlarınıza saygı duyan hareket
- Status: decided
- Why it matters: the alotempo logo animation turns itself off for anyone who has asked their device to reduce motion, part of designing for accessibility from the start.
- Evidence: ADR-0029 (WCAG 2.2, criterion 2.3.3)
- Since: 2026-12-12
