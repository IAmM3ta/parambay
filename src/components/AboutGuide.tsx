import React, { useState } from "react";
import type { ActiveTab } from "../types/parambay";
import { BRAND } from "../config/brand";

interface AboutGuideProps {
  onNavigate: (tab: ActiveTab) => void;
}

const GITHUB_URL = "https://github.com/IAmM3ta/parambay";
const MORPHOS_URL = "https://m0rphos.vercel.app";
const SHORTCODE = `[${BRAND.shortcodeName} preset="canopy"]`;
const CONTACT_EMAIL = "m3tamix@gmail.com";
const INQUIRY_MAILTO =
  "mailto:m3tamix@gmail.com?subject=ParamBay%20Custom%203D%20Configurator%20Inquiry";
const AGENCY_MAILTO =
  "mailto:m3tamix@gmail.com?subject=ParamBay%20Agency%20White-Label%20Inquiry";

const OFFERS = [
  {
    id: "custom",
    kicker: "For fabricators & manufacturers",
    title: "Custom Product Module Buildout",
    price: "$3,500 - $12,000",
    unit: "one-time",
    body: "Your catalog, modeled as a parametric Three.js product module and installed on your WordPress site.",
    items: [
      "Custom parametric Three.js geometry for your product line",
      "Your pricing matrix, finishes, and option rules",
      "WordPress installation with local lead storage and spam protection",
      "CRM wiring to HubSpot, Salesforce, or your webhook",
    ],
    meta: "Delivered in 1-2 weeks",
  },
  {
    id: "agency",
    kicker: "For agencies",
    title: "Agency White-Label Wholesale",
    price: "$2,500 - $5,000",
    unit: "per build",
    priceAlt: "$1,000 - $2,500/mo retainer",
    body: "Built for B2B WordPress and industrial marketing agencies reselling 3D configurators under their own brand.",
    items: [
      "Wholesale per-build pricing you mark up to your clients",
      "Optional monthly retainer for modules, CRM wiring, and upkeep",
      "Your agency brand on the configurator and quote flow",
      "Direct engineering support from the builder",
    ],
    meta: "Per build or monthly retainer",
  },
  {
    id: "mit-core",
    kicker: "For evaluators & developers",
    title: "MIT Open Source Foundation",
    price: "Free",
    unit: "MIT license",
    body: "The core plugin and 3 reference architectural modules are public on GitHub, with zero vendor lock-in.",
    items: [
      "Free core WordPress plugin with shortcode embed",
      "Canopy, Curtain Wall, and Pavilion reference modules",
      "Inspect the code, self-host, and extend with your own modules",
      "Upgrade to a custom buildout whenever you are ready",
    ],
    meta: "Public repository on GitHub",
  },
] as const;

const PIPELINE = [
  {
    step: "01",
    title: "Parametric 3D Spec",
    body: "Procedural Three.js geometry and PBR finishes update as sliders move. Each configuration generates a spec code, a heuristic material estimate, and an illustrative ROM budget range.",
    tags: ["Three.js", "PBR", "Spec code"],
  },
  {
    step: "02",
    title: "Attribution Capture",
    body: "URL UTM parameters, click IDs (GCLID, FBCLID, MSCLKID), and document.referrer are read on arrival and persisted in sessionStorage so attribution survives tab switches and page reloads.",
    tags: ["utm_*", "gclid", "sessionStorage"],
  },
  {
    step: "03",
    title: "Configurable Lead Scoring",
    body: "A transparent 0-100 heuristic score across five weighted factors classifies each request as Hot, Warm, or Nurture. Thresholds, budget tiers, and factor weights are injectable per client.",
    tags: ["0-100", "5 factors", "Injectable"],
  },
  {
    step: "04",
    title: "CRM Payload & WP Dispatch",
    body: "In this standalone demo, CRM payloads are previewed locally in the browser and saved in localStorage. Inside WordPress, the plugin posts quotes to /wp-json/parambay/v1/leads for server-side dispatch.",
    tags: ["HubSpot", "Salesforce", "WP REST"],
  },
] as const;

const SCORE_FACTORS = [
  { label: "Estimated Scope", short: "Scope", max: 30 },
  { label: "Project Timeline", short: "Timeline", max: 25 },
  { label: "Corporate Domain", short: "Domain", max: 20 },
  { label: "Acquisition Intent", short: "Intent", max: 15 },
  { label: "Brief Completeness", short: "Brief", max: 10 },
] as const;

const DEPLOY_STEPS = [
  {
    n: "1",
    title: "Build & upload the plugin",
    body: "Run npm run package:wp (or upload wordpress-plugin/parambay/ with compiled assets/) into wp-content/plugins/ and activate it. All CSS is scoped under .parambay-app so host themes stay intact.",
  },
  {
    n: "2",
    title: "Configure CRM settings",
    body: "Open Settings -> ParamBay in wp-admin, choose the active CRM adapter (HubSpot, Salesforce, or Webhook), enter the endpoint or API token, and pick the default product preset.",
  },
  {
    n: "3",
    title: "Embed one or more shortcodes",
    body: "Paste the shortcode into any page or post. Multiple shortcodes on one page mount independently, each reading its own data-preset attribute while sharing the admin-configured CRM route.",
  },
] as const;

const CopyButton: React.FC<{ text: string; label?: string }> = ({
  text,
  label = "Copy",
}) => {
  const [copied, setCopied] = useState(false);
  const handleCopy = async () => {
    try {
      await navigator.clipboard.writeText(text);
    } catch {
      const ta = document.createElement("textarea");
      ta.value = text;
      ta.setAttribute("readonly", "");
      ta.style.position = "fixed";
      ta.style.opacity = "0";
      document.body.appendChild(ta);
      ta.select();
      document.execCommand("copy");
      document.body.removeChild(ta);
    }
    setCopied(true);
    window.setTimeout(() => setCopied(false), 1800);
  };
  return (
    <button
      type="button"
      className={copied ? "about-copy-btn copied" : "about-copy-btn"}
      onClick={handleCopy}
      aria-live="polite"
    >
      {copied ? "Copied" : label}
    </button>
  );
};

const K: React.FC<{ children: React.ReactNode }> = ({ children }) => (
  <span className="tok-key">{children}</span>
);
const S: React.FC<{ children: React.ReactNode }> = ({ children }) => (
  <span className="tok-str">{children}</span>
);
const C: React.FC<{ children: React.ReactNode }> = ({ children }) => (
  <span className="tok-com">{children}</span>
);
const F: React.FC<{ children: React.ReactNode }> = ({ children }) => (
  <span className="tok-fn">{children}</span>
);

export const AboutGuide: React.FC<AboutGuideProps> = ({ onNavigate }) => {
  return (
    <main className="about-view" aria-label="About ParamBay">
      <div className="about-inner">
        {/* Hero */}
        <section className="about-hero">
          <p className="about-eyebrow mono">
            Architecture &amp; Deployment Guide
          </p>
          <h1 className="about-headline">
            Parametric 3D quoting built for B2B WordPress teams.
          </h1>
          <p className="about-thesis">
            Architectural and manufacturing buyers often arrive from paid search
            with a specific structure in mind, then hit a static photo gallery
            and a blank contact form. {BRAND.name} pairs a live 3D configurator
            with an illustrative ROM budget range, session-persisted campaign
            attribution, and a scoped WordPress shortcode plugin. In this public
            demo, quote submissions stay in your browser; in WordPress, they
            post to the plugin REST endpoint.
          </p>
          <div className="about-cta-row">
            <button
              type="button"
              className="about-btn about-btn-primary"
              onClick={() => onNavigate("configure")}
            >
              Launch 3D Configurator <span aria-hidden="true">-&gt;</span>
            </button>
            <a className="about-btn about-btn-secondary" href="#commercial-deployment">
              Commercial Deployment <span aria-hidden="true">-&gt;</span>
            </a>
            <a
              className="about-btn about-btn-secondary"
              href={GITHUB_URL}
              target="_blank"
              rel="noreferrer"
            >
              View Source on GitHub <span aria-hidden="true">↗</span>
            </a>
          </div>
          <dl className="about-meta-strip">
            <div>
              <dt className="mono">Frontend</dt>
              <dd>React, TypeScript, Three.js</dd>
            </div>
            <div>
              <dt className="mono">CMS</dt>
              <dd>WordPress shortcode plugin (P1 hardened)</dd>
            </div>
            <div>
              <dt className="mono">CRM</dt>
              <dd>HubSpot, Salesforce, Webhook adapters</dd>
            </div>
            <div>
              <dt className="mono">License</dt>
              <dd>MIT (open source repository)</dd>
            </div>
          </dl>
        </section>

        {/* Pipeline */}
        <section className="about-section" aria-labelledby="about-pipeline">
          <div className="about-section-head">
            <span className="about-section-index mono">§ 01</span>
            <h2 id="about-pipeline" className="about-section-title">
              End-to-end pipeline
            </h2>
            <p className="about-section-lede">
              The 3D specification, campaign attribution, and lead score stay
              bundled together from the configurator through quote submission.
            </p>
          </div>

          <ol className="pipeline-grid">
            {PIPELINE.map((stage, i) => (
              <li key={stage.step} className="pipeline-card">
                <div className="pipeline-top">
                  <span className="pipeline-step mono">{stage.step}</span>
                  {i < PIPELINE.length - 1 && (
                    <span className="pipeline-arrow" aria-hidden="true">
                      -&gt;
                    </span>
                  )}
                </div>
                <h3 className="pipeline-title">{stage.title}</h3>
                <p className="pipeline-body">{stage.body}</p>
                <div className="pipeline-tags">
                  {stage.tags.map((t) => (
                    <span key={t} className="pipeline-tag mono">
                      {t}
                    </span>
                  ))}
                </div>
              </li>
            ))}
          </ol>

          <div className="score-strip">
            <div className="score-strip-label">
              <span className="mono">Lead score: 100 pts</span>
              <span>Hot &gt;= 75 · Warm &gt;= 50 · Nurture &lt; 50</span>
            </div>
            <div
              className="score-bars"
              role="img"
              aria-label="Lead score factor weights"
            >
              {SCORE_FACTORS.map((f) => (
                <div
                  key={f.label}
                  className="score-bar-cell"
                  style={{ flexGrow: f.max }}
                >
                  <div className="score-bar-fill" />
                  <span className="score-bar-name">
                    <span className="score-bar-long">{f.label}</span>
                    <span className="score-bar-short">{f.short}</span>
                  </span>
                  <span className="score-bar-pts mono">{f.max}</span>
                </div>
              ))}
            </div>
          </div>
        </section>

        {/* Architecture */}
        <section className="about-section" aria-labelledby="about-arch">
          <div className="about-section-head">
            <span className="about-section-index mono">§ 02</span>
            <h2 id="about-arch" className="about-section-title">
              Modular, object-oriented architecture
            </h2>
            <p className="about-section-lede">
              Products, CRMs, and scoring rules sit behind abstract contracts
              and registries. A studio selling shelving, signage, awnings, or
              machinery swaps the modules while keeping the core intact.
            </p>
          </div>

          <div className="arch-grid">
            <article className="arch-card arch-card-wide">
              <div className="arch-card-head">
                <span className="arch-kicker mono">Product Modules</span>
                <h3 className="arch-title">
                  <code>BaseProductModule</code> + <code>ProductRegistry</code>
                </h3>
              </div>
              <p className="arch-body">
                Canopy, Curtain Wall, and Pavilion are self-contained classes
                inheriting default dimension bounds from{" "}
                <code>BaseProductModule</code> (overrideable per subclass), with
                their own pricing rates, <code>estimate()</code> logic, and{" "}
                <code>buildGeometry()</code> Three.js output. The viewport and
                configuration panel query <code>ProductRegistry</code>{" "}
                dynamically so new product lines plug in cleanly.
              </p>
              <div className="code-block">
                <div className="code-block-bar">
                  <span className="mono">src/modules/ShelvingModule.ts</span>
                  <span className="mono">TypeScript</span>
                </div>
                <pre className="mono">
                  <code>
                    <K>class</K> <F>ShelvingModule</F> <K>extends</K>{" "}
                    BaseProductModule {"{"}
                    {"\n"}  <K>readonly</K> id = <S>"shelving"</S>;
                    {"\n"}  <K>readonly</K> label = <S>"Modular Shelving"</S>;
                    {"\n"}  <K>readonly</K> specPrefix = <S>"SHELF"</S>;
                    {"\n"}  <C>{"// rates, bounds, estimate(), buildGeometry()"}</C>
                    {"\n"}{"}"}
                    {"\n"}
                    {"\n"}
                    <C>{"// Register it: viewport and UI read from registry"}</C>
                    {"\n"}productRegistry.<F>register</F>(<K>new</K>{" "}
                    <F>ShelvingModule</F>());
                  </code>
                </pre>
              </div>
              <p className="arch-note">
                Product ids are a typed union today, so a new product line also
                adds its id to <code>StructureType</code>. The registry itself
                keys modules by string.
              </p>
            </article>

            <article className="arch-card">
              <div className="arch-card-head">
                <span className="arch-kicker mono">CRM Adapters</span>
                <h3 className="arch-title">
                  <code>CrmAdapter</code> + <code>CrmAdapterRegistry</code>
                </h3>
              </div>
              <p className="arch-body">
                Each adapter is a swappable payload transformer.{" "}
                <code>HubSpotAdapter</code>, <code>SalesforceAdapter</code>, and{" "}
                <code>WebhookAdapter</code> format the same lead record into
                HubSpot v3 properties, a Salesforce REST body, or generic
                webhook JSON.
              </p>
              <ul className="arch-list">
                <li>
                  <span className="mono">HubSpotAdapter</span>
                  <span>Contacts v3 properties + attribution</span>
                </li>
                <li>
                  <span className="mono">SalesforceAdapter</span>
                  <span>Lead object via REST</span>
                </li>
                <li>
                  <span className="mono">WebhookAdapter</span>
                  <span>Normalized JSON for any endpoint</span>
                </li>
              </ul>
            </article>

            <article className="arch-card">
              <div className="arch-card-head">
                <span className="arch-kicker mono">WordPress Plugin</span>
                <h3 className="arch-title">
                  Object-oriented <code>wordpress-plugin/parambay/</code>
                </h3>
              </div>
              <p className="arch-body">
                A theme-independent plugin with compiled ES module assets,
                scoped CSS, and multi-instance shortcode mounting. Assets
                enqueue only on pages where the shortcode renders.
              </p>
              <ul className="arch-list arch-list-stack">
                <li>
                  <span className="mono">ParamBay_Plugin</span>
                  <span>Boots plugin, enqueues module assets, mounts shortcodes</span>
                </li>
                <li>
                  <span className="mono">ParamBay_Rest_Controller</span>
                  <span>
                    <span className="mono">POST {BRAND.restLeadsPath}</span>, nonce check, admin-locked CRM routing
                  </span>
                </li>
                <li>
                  <span className="mono">ParamBay_Lead_Scorer</span>
                  <span>Server-side 0-100 PHP scoring</span>
                </li>
                <li>
                  <span className="mono">ParamBay_Crm_Adapter_Interface</span>
                  <span>
                    HTTP 2xx verified via <span className="mono">wp_safe_remote_post()</span>
                  </span>
                </li>
                <li>
                  <span className="mono">ParamBay_Admin_Settings</span>
                  <span>Settings -&gt; ParamBay</span>
                </li>
              </ul>
            </article>
          </div>
        </section>

        {/* Deployment */}
        <section className="about-section" aria-labelledby="about-deploy">
          <div className="about-section-head">
            <span className="about-section-index mono">§ 03</span>
            <h2 id="about-deploy" className="about-section-title">
              Deployment &amp; shortcode quickstart
            </h2>
            <p className="about-section-lede">
              Build the WordPress bundle, configure your CRM endpoint, and drop
              the shortcode into any page.
            </p>
          </div>

          <div className="deploy-card">
            <ol className="deploy-steps">
              {DEPLOY_STEPS.map((s) => (
                <li key={s.n} className="deploy-step">
                  <span className="deploy-num mono">{s.n}</span>
                  <h3 className="deploy-title">{s.title}</h3>
                  <p className="deploy-body">{s.body}</p>
                </li>
              ))}
            </ol>
            <div className="shortcode-row">
              <span className="shortcode-label mono">Shortcode</span>
              <code className="shortcode-code mono">{SHORTCODE}</code>
              <CopyButton text={SHORTCODE} label="Copy" />
            </div>
            <p className="deploy-footnote">
              The P1 runtime ships compiled assets, scoped CSS, multi-instance
              mounting, and live REST dispatch via{" "}
              <code>wp_safe_remote_post()</code> with HTTP 2xx checks. P1
              hardening adds local WordPress database lead persistence with a
              Leads admin page and CSV export, admin email notifications,
              rate-limiting and honeypot spam controls, server-side estimate
              validation, HubSpot contact upsert, and Salesforce OAuth token
              refresh.
            </p>
          </div>
        </section>

        {/* Commercial Deployment & Licensing */}
        <section
          className="about-section commercial-section"
          id="commercial-deployment"
          aria-labelledby="about-commercial"
        >
          <div className="about-section-head">
            <span className="about-section-index mono">§ 04</span>
            <h2 id="about-commercial" className="about-section-title">
              Commercial Deployment &amp; Licensing
            </h2>
            <p className="about-section-lede">
              ParamBay is an MIT-licensed core repository with optional paid custom buildouts and agency wholesale. Custom buildouts and agency
              wholesale turn it into a production quoting system on your
              WordPress site, scoped to your catalog and CRM.
            </p>
          </div>

          <div className="offer-grid">
            {OFFERS.map((offer) => (
              <article
                key={offer.id}
                className={
                  offer.id === "custom" ? "offer-card offer-card-featured" : "offer-card"
                }
              >
                <p className="offer-kicker mono">{offer.kicker}</p>
                <h3 className="offer-title">{offer.title}</h3>
                <p className="offer-price">
                  <span className="offer-price-main">{offer.price}</span>
                  <span className="offer-price-unit mono">{offer.unit}</span>
                </p>
                {"priceAlt" in offer && (
                  <p className="offer-price-alt mono">or {offer.priceAlt}</p>
                )}
                <p className="offer-body">{offer.body}</p>
                <ul className="offer-list">
                  {offer.items.map((item) => (
                    <li key={item}>{item}</li>
                  ))}
                </ul>
                <p className="offer-meta mono">{offer.meta}</p>
                {offer.id === "mit-core" && (
                  <a
                    className="offer-link"
                    href={GITHUB_URL}
                    target="_blank"
                    rel="noreferrer"
                  >
                    github.com/IAmM3ta/parambay <span aria-hidden="true">↗</span>
                  </a>
                )}
              </article>
            ))}
          </div>

          <div className="offer-cta">
            <div className="offer-cta-copy">
              <p className="about-eyebrow mono">Start a conversation</p>
              <p className="offer-cta-title">
                Tell us about your product line, pricing rules, and CRM.
              </p>
              <p className="offer-cta-sub">
                Commercial inquiries go directly to Metta, founder and builder
                of ParamBay, at{" "}
                <a href={`mailto:${CONTACT_EMAIL}`}>{CONTACT_EMAIL}</a>.
              </p>
            </div>
            <div className="about-cta-row offer-cta-actions">
              <a className="about-btn about-btn-primary" href={INQUIRY_MAILTO}>
                Request a Custom Build <span aria-hidden="true">-&gt;</span>
              </a>
              <a className="about-btn about-btn-secondary" href={AGENCY_MAILTO}>
                Agency Wholesale Inquiry
              </a>
              <a
                className="about-btn about-btn-secondary"
                href={GITHUB_URL}
                target="_blank"
                rel="noreferrer"
              >
                View Source on GitHub <span aria-hidden="true">↗</span>
              </a>
            </div>
          </div>
        </section>

        {/* Closing CTA */}
        <section className="about-closing">
          <div>
            <p className="about-eyebrow mono">Try it</p>
            <h2 className="about-closing-title">
              Configure a structure, then inspect the local CRM payload preview.
            </h2>
          </div>
          <div className="about-cta-row">
            <button
              type="button"
              className="about-btn about-btn-primary"
              onClick={() => onNavigate("configure")}
            >
              Launch 3D Configurator <span aria-hidden="true">-&gt;</span>
            </button>
            <button
              type="button"
              className="about-btn about-btn-secondary"
              onClick={() => onNavigate("crm")}
            >
              Open CRM &amp; WP <span aria-hidden="true">-&gt;</span>
            </button>
          </div>
        </section>

        <footer className="about-footer">
          <span>
            Independent Prototype · Fictional Data · Built by Metta
            (Metta)
          </span>
          <span className="about-footer-links">
            <a href={GITHUB_URL} target="_blank" rel="noreferrer">
              GitHub ↗
            </a>
            <span aria-hidden="true">·</span>
            <a href={MORPHOS_URL} target="_blank" rel="noreferrer">
              MORPHOS ↗
            </a>
          </span>
        </footer>
      </div>
    </main>
  );
};

export default AboutGuide;
