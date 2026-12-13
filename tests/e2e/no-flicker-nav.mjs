#!/usr/bin/env node
import { launchBrowser, openPage, BASE_URL, waitForTheme } from "./lib/playwright.mjs";
import { installBgSampler, readBgFrames, assertNoNavFlicker } from "./lib/bg-sampler.mjs";
import { discoverPostPath } from "./lib/routes.mjs";

async function sampleNav(page) {
  await installBgSampler(page, 60);
  await page.goto(BASE_URL, { waitUntil: "commit" });
  await waitForTheme(page);
  const first = await readBgFrames(page);
  assertNoNavFlicker(first, { allowBootZeros: 3 });

  const target = await discoverPostPath(page);
  await installBgSampler(page, 60);
  await page.goto(new URL(target, BASE_URL).href, { waitUntil: "commit" });
  await waitForTheme(page);
  const second = await readBgFrames(page);
  assertNoNavFlicker(second, { allowBootZeros: 2 });

  await page.goBack({ waitUntil: "commit" });
  await waitForTheme(page);
  const back = await page.evaluate(() => {
    const img = document.querySelector(".lg-bg__img");
    return img ? Number.parseFloat(getComputedStyle(img).opacity) : 0;
  });
  if (back < 0.99) throw new Error(`back navigation opacity ${back}`);

  await page.goForward({ waitUntil: "commit" });
  await waitForTheme(page);
  const fwd = await page.evaluate(() => {
    const img = document.querySelector(".lg-bg__img");
    return img ? Number.parseFloat(getComputedStyle(img).opacity) : 0;
  });
  if (fwd < 0.99) throw new Error(`forward navigation opacity ${fwd}`);

  console.log("no-flicker-nav: OK", { target, first: first.length, second: second.length });
}

const browser = await launchBrowser();
try {
  const { page } = await openPage(browser);
  await sampleNav(page);
} finally {
  await browser.close();
}