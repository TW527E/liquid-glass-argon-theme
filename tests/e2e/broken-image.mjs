#!/usr/bin/env node
import { launchBrowser, openPage, BASE_URL, waitForTheme } from "./lib/playwright.mjs";

const browser = await launchBrowser();
try {
  const { page } = await openPage(browser);
  await page.goto(BASE_URL, { waitUntil: "networkidle" });
  await waitForTheme(page);

  await page.evaluate(() => {
    const key = "lg-bg:" + window.LGBG.config.hash;
    const bogus = {
      src: "http://127.0.0.1:8080/wp-content/uploads/tw527e-bg/__lg-e2e-missing__.webp",
      tone: "dark",
      device: "desktop",
      b: "s",
    };
    sessionStorage.setItem(key, JSON.stringify(bogus));
  });

  await page.reload({ waitUntil: "networkidle" });
  await page.waitForFunction(() => {
    const img = document.querySelector(".lg-bg__img");
    return img?.classList.contains("is-loaded") && img.naturalWidth > 0;
  }, undefined, { timeout: 20_000 });

  const row = await page.evaluate(() => ({
    src: document.querySelector(".lg-bg__img")?.currentSrc ?? "",
    ok: document.querySelector(".lg-bg__img")?.naturalWidth > 0,
    containsBogus: (window.LGBG?.current?.src ?? "").includes("__lg-e2e-missing__"),
  }));

  if (row.containsBogus || !row.ok) {
    throw new Error(`broken image recovery failed: ${JSON.stringify(row)}`);
  }
  console.log("broken-image: OK", row.src.slice(-48));
} finally {
  await browser.close();
}