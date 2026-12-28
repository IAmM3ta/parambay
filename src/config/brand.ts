/**
 * Centralized brand, slug, and runtime identifiers.
 * Updating this module + the WordPress plugin header swaps the product name cleanly.
 */
export const BRAND = {
  name: "ParamBay",
  slug: "parambay",
  tagline: "Parametric 3D Architectural Configurator",
  cssRootClass: "parambay-app",
  wpEmbedSelector: ".parambay-embed-root",
  wpConfigGlobal: "ParamBayWpConfig",
  shortcodeName: "parambay_configurator",
  restNamespace: "parambay/v1",
  restLeadsPath: "/wp-json/parambay/v1/leads",
  storageKeys: {
    attribution: "parambay_attribution_v1",
    leads: "parambay_demo_leads_v1",
  },
} as const;
