#!/usr/bin/env node
import { launchBrowser, openPage, BASE_URL, waitForTheme } from "./lib/playwright.mjs";

async function pickFor(page) {
  return page.evaluate(() => {
    const boot = window.LGBG;
    const item = boot?.current;
    return {
      src: item?.src ?? "",
      tone: item?.tone ?? null,
      device: item?.device ?? null,
      theme: boot?.tone?.() ?? null,
      layout: boot?.device?.() ?? null,
      suits: boot?.suits?.(item) ?? null,
    };
  });
}

async function runCase(label, options) {
  const browser = await launchBrowser();
  try {
    const { page } = await openPage(browser, options);
    await page.addInitScript((theme) => {
      try {
        if (theme === "light" || theme === "dark") localStorage.setItem("lg-theme", theme);
        else localStorage.removeItem("lg-theme");
      } catch {
        /* ignore */
      }
    }, options.theme ?? null);
    await page.goto(BASE_URL, { waitUntil: "networkidle" });
    await waitForTheme(page);
    const row = await pickFor(page);
    if (!row.suits) throw new Error(`${label}: stored pick does not suit current theme/device: ${JSON.stringify(row)}`);
    if (row.tone && row.theme && row.tone !== row.theme) {
      const hasAlt = await page.evaluate(() => window.LGBG?.hasTone(window.LGBG.tone()));
      if (hasAlt) throw new Error(`${label}: wrong-tone image with alternatives: ${JSON.stringify(row)}`);
    }
    if (row.device && row.layout && row.device !== row.layout) {
      throw new Error(`${label}: device mismatch: ${JSON.stringify(row)}`);
    }
    console.log(`tone-device ${label}:`, row.src.slice(-40), row);
    return row;
  } finally {
    await browser.close();
  }
}

await runCase("desktop-dark", { theme: "dark", viewport: { width: 1280, height: 800 } });
await runCase("desktop-light", { theme: "light", viewport: { width: 1280, height: 800 } });
await runCase("mobile-dark", { theme: "dark", isMobile: true, viewport: { width: 390, height: 844 } });
await runCase("mobile-light", { theme: "light", isMobile: true, viewport: { width: 390, height: 844 } });