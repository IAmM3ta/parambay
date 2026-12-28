import fs from "node:fs";
import path from "node:path";
import { pathToFileURL } from "node:url";

/**
 * Scopes every style rule in the compiled WordPress stylesheet under .parambay-app
 * so the plugin cannot restyle a host theme. @keyframes frames and @font-face are left alone.
 */

const SCOPE = ".parambay-app";

function findBlockEnd(css, openIdx) {
  let depth = 0;
  for (let i = openIdx; i < css.length; i++) {
    const c = css[i];
    if (c === "/" && css[i + 1] === "*") {
      const end = css.indexOf("*/", i + 2);
      i = end === -1 ? css.length : end + 1;
      continue;
    }
    if (c === '"' || c === "'") {
      for (i++; i < css.length && css[i] !== c; i++) if (css[i] === "\\") i++;
      continue;
    }
    if (c === "{") depth++;
    else if (c === "}") {
      depth--;
      if (depth === 0) return i;
    }
  }
  return css.length - 1;
}

function findOpen(css, start) {
  for (let i = start; i < css.length; i++) {
    const c = css[i];
    if (c === "/" && css[i + 1] === "*") {
      const end = css.indexOf("*/", i + 2);
      i = end === -1 ? css.length : end + 1;
      continue;
    }
    if (c === '"' || c === "'") {
      for (i++; i < css.length && css[i] !== c; i++) if (css[i] === "\\") i++;
      continue;
    }
    if (c === "{" || c === ";") return { idx: i, ch: c };
  }
  return { idx: css.length, ch: "" };
}

export function splitSelectors(list) {
  const out = [];
  let depth = 0;
  let cur = "";
  for (let i = 0; i < list.length; i++) {
    const c = list[i];
    if (c === "(" || c === "[") depth++;
    if (c === ")" || c === "]") depth--;
    if (c === "," && depth === 0) {
      out.push(cur);
      cur = "";
    } else cur += c;
  }
  out.push(cur);
  return out;
}

export function isScoped(selector) {
  return /\.parambay-app(?![\w-])/.test(selector);
}

export function scopeSelector(selector) {
  const lead = selector.match(/^\s*/)[0];
  const trail = selector.match(/\s*$/)[0];
  let s = selector.trim();
  if (!s) return selector;
  if (isScoped(s)) return selector;
  // Document-level roots become the app root itself.
  const rootMatch = s.match(/^(:root|html|body)(?![\w-])(.*)$/s);
  if (rootMatch) {
    const rest = rootMatch[2];
    if (rest === "" ) return lead + SCOPE + trail;
    if (/^[\s>+~]/.test(rest)) return lead + SCOPE + rest + trail;
    // e.g. body.foo or html[data-x] or :root:hover
    return lead + SCOPE + rest + trail;
  }
  if (/^\.parambay-app--[\w-]+/.test(s)) return lead + SCOPE + s + trail;
  // .app-shell sits on the same element as .parambay-app, so compound instead of descending.
  if (/^\.app-shell(?![\w-])/.test(s)) return lead + SCOPE + s + trail;
  if (s === "*") return lead + SCOPE + "," + SCOPE + " *" + trail;
  return lead + SCOPE + " " + s + trail;
}

function scopeBlock(css) {
  let out = "";
  let pos = 0;
  while (pos < css.length) {
    const next = findOpen(css, pos);
    if (next.ch === "") {
      out += css.slice(pos);
      break;
    }
    if (next.ch === ";") {
      out += css.slice(pos, next.idx + 1);
      pos = next.idx + 1;
      continue;
    }
    const prelude = css.slice(pos, next.idx);
    const end = findBlockEnd(css, next.idx);
    const inner = css.slice(next.idx + 1, end);
    const trimmed = prelude.replace(/\/\*[\s\S]*?\*\//g, "").trim().toLowerCase();
    if (/^@(-w+-)?keyframes\b/.test(trimmed) || trimmed.startsWith("@font-face")) {
      out += prelude + "{" + inner + "}";
    } else if (/^@(media|supports|layer|container|scope)\b/.test(trimmed)) {
      out += prelude + "{" + scopeBlock(inner) + "}";
    } else if (trimmed.startsWith("@")) {
      out += prelude + "{" + inner + "}";
    } else {
      const scoped = splitSelectors(prelude)
        .map((sel) => scopeSelector(sel))
        .join(",");
      out += scoped + "{" + inner + "}";
    }
    pos = end + 1;
  }
  return out;
}

export function scopeCss(css) {
  return scopeBlock(css);
}

/** Returns every style selector (outside @keyframes/@font-face) lacking .parambay-app. */
export function findUnscoped(css) {
  const bad = [];
  let total = 0;
  const walk = (block) => {
    let pos = 0;
    while (pos < block.length) {
      const next = findOpen(block, pos);
      if (next.ch === "") break;
      if (next.ch === ";") {
        pos = next.idx + 1;
        continue;
      }
      const prelude = block.slice(pos, next.idx);
      const end = findBlockEnd(block, next.idx);
      const inner = block.slice(next.idx + 1, end);
      const trimmed = prelude.replace(/\/\*[\s\S]*?\*\//g, "").trim().toLowerCase();
      if (/^@(-w+-)?keyframes\b/.test(trimmed) || trimmed.startsWith("@font-face")) {
        // skip
      } else if (/^@(media|supports|layer|container|scope)\b/.test(trimmed)) {
        walk(inner);
      } else if (trimmed.startsWith("@")) {
        // other at-rules carry no selectors
      } else {
        for (const sel of splitSelectors(prelude.replace(/\/\*[\s\S]*?\*\//g, ""))) {
          if (!sel.trim()) continue;
          total++;
          if (!isScoped(sel)) bad.push(sel.trim());
        }
      }
      pos = end + 1;
    }
  };
  walk(css);
  return { bad, total };
}

const isMain = process.argv[1] && import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href;
if (isMain) {
  const mode = process.argv[2] || "scope";
  const file = path.resolve(process.argv[3] || "wordpress-plugin/parambay/assets/parambay.css");
  if (!fs.existsSync(file)) {
    console.error("CSS scope: missing " + file);
    process.exit(1);
  }
  if (mode === "scope") {
    const before = fs.readFileSync(file, "utf8");
    const after = scopeCss(before);
    fs.writeFileSync(file, after);
    const { bad, total } = findUnscoped(after);
    console.log(`CSS scope: ${total} selectors checked, ${bad.length} unscoped after scoping (${path.relative(process.cwd(), file)})`);
    if (bad.length) {
      console.error(bad.slice(0, 20).join("\n"));
      process.exit(1);
    }
  } else if (mode === "verify") {
    const { bad, total } = findUnscoped(fs.readFileSync(file, "utf8"));
    if (bad.length) {
      console.error(`CSS scope check FAILED: ${bad.length} of ${total} selectors lack .parambay-app:`);
      console.error(bad.slice(0, 40).join("\n"));
      process.exit(1);
    }
    console.log(`CSS scope check passed: 0 of ${total} selectors lack .parambay-app (${path.relative(process.cwd(), file)})`);
  } else {
    console.error("Usage: node scripts/scope-wp-css.mjs [scope|verify] [file]");
    process.exit(1);
  }
}
