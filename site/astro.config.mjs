// @ts-check
import { defineConfig } from "astro/config";

// Public marketing site for alotempo.com (ADR-0033). Static output only:
// no server runtime, no third-party scripts, fonts self-hosted (ADR-0019).
export default defineConfig({
  site: "https://alotempo.com",
  output: "static",
  trailingSlash: "always",
  build: { format: "directory" },
  devToolbar: { enabled: false },
});
