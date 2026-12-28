// Generates the TypeScript estimator fixture used by scripts/php-smoke-p1.php.
// Usage: node scripts/generate-smoke-estimates.mjs [output-path]
import fs from "node:fs";
import path from "node:path";
import { createServer } from "vite";

const out = path.resolve(process.argv[2] || path.join(import.meta.dirname, "..", ".smoke-estimates.json"));
const server = await createServer({ server: { middlewareMode: true }, appType: "custom", logLevel: "error" });
try {
  const { computeEstimate } = await server.ssrLoadModule("/src/lib/estimator.ts");
  const cases = [];
  for (const structure of ["canopy", "curtain-wall", "pavilion"]) {
    for (const finish of ["ruthenium", "stainless", "corten", "slate"]) {
      for (const glazing of ["low-iron", "solar-bronze", "acoustic", "frosted"]) {
        for (const loadZone of ["standard", "coastal-130", "heavy-snow"]) {
          for (const widthFt of [12, 24, 36, 48]) {
            for (const depthFt of [8, 16, 24]) {
              for (const heightFt of [9, 12, 20]) {
                const input = { structure, widthFt, depthFt, heightFt, finish, glazing, loadZone };
                const est = computeEstimate(input);
                cases.push({ input, mid: est.budgetMidUsd, sku: est.specCode });
              }
            }
          }
        }
      }
    }
  }
  fs.writeFileSync(out, JSON.stringify(cases));
  console.log(`Wrote ${cases.length} estimator cases to ${out}`);
} finally {
  await server.close();
}
