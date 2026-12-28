import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";

/**
 * Dedicated Vite build config for the WordPress plugin runtime.
 * Outputs fixed-filename, self-contained ES module assets directly into
 * wordpress-plugin/parambay/assets/ (parambay.js + parambay.css).
 */
export default defineConfig({
  plugins: [react()],
  base: "./",
  build: {
    outDir: new URL("./wordpress-plugin/parambay/assets", import.meta.url).pathname,
    emptyOutDir: true,
    cssCodeSplit: false,
    chunkSizeWarningLimit: 1200,
    rollupOptions: {
      input: new URL("./src/main.tsx", import.meta.url).pathname,
      output: {
        format: "es",
        inlineDynamicImports: true,
        entryFileNames: "parambay.js",
        assetFileNames: (assetInfo) => {
          if (assetInfo.name && assetInfo.name.endsWith(".css")) {
            return "parambay.css";
          }
          return "[name][extname]";
        },
      },
    },
  },
});
