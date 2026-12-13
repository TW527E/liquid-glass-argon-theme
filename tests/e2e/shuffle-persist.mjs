#!/usr/bin/env node
import { launchBrowser, openPage, BASE_URL, waitForTheme } from "./lib/playwright.mjs";

const browser = await launchBrowser();
try {
  const { page } = await openPage(browser);
  await page.goto(BASE_URL, { waitUntil: "networkidle" });
  await waitForTheme(page);

  const before = await page.evaluate(() => window.LGBG?.current?.src ?? "");
  await page.locator("[data-bg-view]").first().click();
  const shuffle = page.locator("[data-bg-shuffle]");
  if (await shuffle.count()) {
    await shuffle.click({ force: true });
    await page.waitForFunction(
      (prev) => window.LGBG?.current?.src && window.LGBG.current.src !== prev,
      before,
      { timeout: 15_000 },
    );
  } else {
    throw new Error("shuffle button missing");
  }

  const afterShuffle = await page.evaluate(() => {
    const key = "lg-bg:" + (window.LGBG?.config?.hash ?? "");
    const raw = sessionStorage.getItem(key);
    return { src: window.LGBG?.current?.src ?? "", raw };
  });

  await page.reload({ waitUntil: "networkidle" });
  await waitForTheme(page);
  const afterReload = await page.evaluate(() => window.LGBG?.current?.src ?? "");

  if (!afterShuffle.src) throw new Error("no src after shuffle");
  if (afterReload !== afterShuffle.src) {
    throw new Error(`shuffle did not persist: reload=${afterReload} expected=${afterShuffle.src}`);
  }
  console.log("shuffle-persist: OK", { before, after: afterShuffle.src });
} finally {
  await browser.close();
}