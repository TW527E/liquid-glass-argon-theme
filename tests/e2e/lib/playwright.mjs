import { access } from "node:fs/promises";
import { fileURLToPath } from "node:url";
import os from "node:os";
import path from "node:path";

const cachePw = path.join(os.homedir(), ".cache/lg-team/node_modules/playwright-core/index.mjs");

const legacyPw = path.join(
  "/tmp/claude-1000/-home-tw527e-orca-workspaces-Liquid-Glass-WordPress-Theme-cichlid",
  "4268c81d-c5cc-472b-897c-5787e27fbc5c/scratchpad/pw/node_modules/playwright-core/index.mjs",
);

async function resolveDefaultPlaywright() {
  const candidates = [cachePw, legacyPw];
  for (const candidate of candidates) {
    try {
      await access(candidate);
      return candidate;
    } catch {
      /* try next */
    }
  }
  return cachePw;
}

const defaultPw = await resolveDefaultPlaywright();

const pwPath = process.env.PLAYWRIGHT_CORE
  ? process.env.PLAYWRIGHT_CORE.endsWith(".mjs") || process.env.PLAYWRIGHT_CORE.endsWith(".js")
    ? process.env.PLAYWRIGHT_CORE
    : path.join(process.env.PLAYWRIGHT_CORE, "index.mjs")
  : defaultPw;

export const BASE_URL = process.env.LG_BASE_URL ?? "http://127.0.0.1:8080";

export async function getChromium() {
  try {
    const mod = await import(pwPath);
    return mod.chromium;
  } catch (error) {
    if (process.env.PLAYWRIGHT_CORE) throw error;
    const mod = await import(cachePw);
    return mod.chromium;
  }
}

export async function launchBrowser() {
  const chromium = await getChromium();
  const executablePath = process.env.CHROMIUM_PATH ?? "/usr/bin/chromium";
  return chromium.launch({
    executablePath,
    headless: true,
    args: ["--no-sandbox", "--disable-dev-shm-usage"],
  });
}

export async function openPage(browser, options = {}) {
  const context = await browser.newContext({
    viewport: options.viewport ?? { width: 1280, height: 800 },
    reducedMotion: options.reducedMotion ? "reduce" : undefined,
    colorScheme: options.colorScheme,
    isMobile: options.isMobile,
    hasTouch: options.isMobile,
  });
  const page = await context.newPage();
  return { context, page };
}

export async function waitForTheme(page) {
  await page.waitForSelector(".lg-bg__img", { state: "attached", timeout: 15_000 });
  await page.waitForFunction(() => window.LGBG?.current?.src, undefined, { timeout: 15_000 });
}