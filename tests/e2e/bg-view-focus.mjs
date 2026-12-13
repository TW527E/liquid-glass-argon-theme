#!/usr/bin/env node
import { launchBrowser, openPage, BASE_URL, waitForTheme } from "./lib/playwright.mjs";

const browser = await launchBrowser();
try {
  const { page } = await openPage(browser);
  await page.goto(BASE_URL, { waitUntil: "networkidle" });
  await waitForTheme(page);

  const viewBtn = page.locator(".lg-toolbar [data-bg-view]");
  const shuffleBtn = page.locator(".lg-toolbar [data-bg-shuffle]");
  if (!(await shuffleBtn.isVisible())) throw new Error("shuffle button not shown in the toolbar");
  await page.mouse.wheel(0, 600);
  await page.waitForTimeout(200);
  await page.evaluate(() => window.scrollTo(0, 0));
  const before = await viewBtn.boundingBox();
  await viewBtn.click();
  await page.waitForFunction(() => document.documentElement.classList.contains("is-bg-view"));
  const pressed = await viewBtn.getAttribute("aria-pressed");
  if (pressed !== "true") throw new Error("bg view button not pressed");

  await page.waitForTimeout(450);
  const during = await viewBtn.boundingBox();
  if (!before || !during || Math.abs(before.x - during.x) > 1 || Math.abs(before.y - during.y) > 1) {
    throw new Error(`bg view button moved: ${JSON.stringify(before)} -> ${JSON.stringify(during)}`);
  }
  if (!(await shuffleBtn.isVisible())) throw new Error("shuffle button hidden in background view");
  const focus = await page.evaluate(() => document.activeElement?.matches("[data-bg-view]") ?? false);
  if (!focus) throw new Error("bg view toggle lost focus");

  // Pinned while scrolled: the toggle is still on screen.
  await page.evaluate(() => window.scrollTo(0, 800));
  const scrolled = await viewBtn.boundingBox();
  if (!scrolled || scrolled.y < 0 || scrolled.y > 120) throw new Error(`toggle not pinned when scrolled: ${JSON.stringify(scrolled)}`);
  await viewBtn.click();
  await page.waitForFunction(() => !document.documentElement.classList.contains("is-bg-view"));
  await page.evaluate(() => window.scrollTo(0, 0));
  await viewBtn.click();
  await page.waitForFunction(() => document.documentElement.classList.contains("is-bg-view"));

  await page.keyboard.press("Escape");
  await page.waitForFunction(() => !document.documentElement.classList.contains("is-bg-view"));
  const after = await viewBtn.getAttribute("aria-pressed");
  if (after !== "false") throw new Error("bg view not closed on Escape");

  console.log("bg-view-focus: OK");
} finally {
  await browser.close();
}