#!/usr/bin/env node
import { launchBrowser, openPage, BASE_URL, waitForTheme } from "./lib/playwright.mjs";
import { discoverPostPath } from "./lib/routes.mjs";

const missing = "/?p=2147483647"; // Also reaches the theme under plain permalinks.
const paths = ["/", "/?s=liquid", missing];

async function discoverRoutes(page) {
  await page.goto(BASE_URL, { waitUntil: "networkidle" });
  const post = await discoverPostPath(page);
  const pageLink = await page.locator('a[href*="/page/"], a[href*="?page_id"]').first().getAttribute("href").catch(() => null);
  // discoverPostPath falls back to /?p=1, which 404s on a site with no posts.
  const postOk = (await page.request.get(new URL(post, BASE_URL).href).catch(() => null))?.ok();
  const routes = postOk ? [...paths, post] : paths;
  if (pageLink) routes.push(new URL(pageLink, BASE_URL).pathname + new URL(pageLink, BASE_URL).search);
  return [...new Set(routes)];
}

async function checkPath(browser, path) {
  const { page } = await openPage(browser);
  const errors = [];
  page.on("pageerror", (e) => errors.push(`pageerror: ${e.message}`));
  page.on("console", (msg) => {
    if (msg.type() !== "error") return;
    // The 404 route's own document response is expected; Chromium logs it as a console error.
    if (path === missing && msg.location().url === new URL(path, BASE_URL).href && msg.text().includes("404")) return;
    errors.push(`console: ${msg.text()}`);
  });
  const response = await page.goto(new URL(path, BASE_URL).href, { waitUntil: "networkidle" });
  await waitForTheme(page);
  if (path === missing && (response.status() !== 404 || !(await page.locator(".lg-404").isVisible()))) {
    throw new Error("Missing post did not reach the theme's 404 template");
  }
  await page.waitForTimeout(400);
  await page.close();
  if (errors.length) throw new Error(`${path}: ${errors.join(" | ")}`);
  console.log("no-console-errors:", path);
}

const browser = await launchBrowser();
try {
  const probe = await openPage(browser);
  const routes = await discoverRoutes(probe.page);
  await probe.page.close();
  await probe.context.close();
  for (const route of routes) {
    await checkPath(browser, route);
  }
} finally {
  await browser.close();
}
