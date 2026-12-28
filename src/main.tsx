import React from "react";
import ReactDOM from "react-dom/client";
import App from "./App";
import { BRAND } from "./config/brand";
import type {
  ParamBayTheme,
  StructureType,
  WpRuntimeConfig,
} from "./types/parambay";
import "./styles.css";

declare global {
  interface Window {
    ParamBayWpConfig?: WpRuntimeConfig;
  }
}

export function mountParamBayEmbeds(): number {
  const embedNodes = document.querySelectorAll<HTMLElement>(
    BRAND.wpEmbedSelector
  );
  if (embedNodes.length > 0) {
    const wpConfig = window[BRAND.wpConfigGlobal] as
      | WpRuntimeConfig
      | undefined;
    let mounted = 0;

    embedNodes.forEach((node) => {
      if (node.dataset.parambayMounted === "true") return;
      node.dataset.parambayMounted = "true";

      const presetAttr = node.dataset.preset as StructureType | undefined;
      const titleAttr = node.dataset.title || undefined;
      const accentAttr = node.dataset.accent || undefined;
      const themeAttr: ParamBayTheme =
        node.dataset.theme === "light" ? "light" : "dark";

      ReactDOM.createRoot(node).render(
        <React.StrictMode>
          <App
            mode="wordpress"
            initialPreset={presetAttr}
            title={titleAttr}
            accentColor={accentAttr}
            theme={themeAttr}
            wpConfig={wpConfig}
          />
        </React.StrictMode>
      );
      mounted += 1;
    });

    return mounted;
  }

  const standaloneRoot = document.getElementById("root");
  if (standaloneRoot && standaloneRoot.dataset.parambayMounted !== "true") {
    standaloneRoot.dataset.parambayMounted = "true";
    ReactDOM.createRoot(standaloneRoot).render(
      <React.StrictMode>
        <App
          mode="standalone"
          theme={
            standaloneRoot.dataset.theme === "light" ||
            new URLSearchParams(window.location.search).get("theme") === "light"
              ? "light"
              : "dark"
          }
        />
      </React.StrictMode>
    );
    return 1;
  }

  return 0;
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", () => {
    mountParamBayEmbeds();
  });
} else {
  mountParamBayEmbeds();
}
