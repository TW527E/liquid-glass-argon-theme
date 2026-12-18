#!/usr/bin/env node
// Same-document navigation (src/router.ts): the theme's own links swap the page without
// unloading the document, so the browser never paints its own background in between.
import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { getChromium, BASE_URL, waitForTheme } from "./lib/playwright.mjs";

const views = (id) => {
  try {
    return Number(execFileSync("docker", ["compose", "--profile", "cli", "run", "--rm", "-T", "wpcli", "post", "meta", "get", String(id), "views"], { stdio: ["ignore", "pipe", "ignore"] }).toString().trim() || 0);
  } catch {
    return null;
  }
};

const chromium = await getChromium();
const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH ?? "/usr/bin/chromium",
  args: ["--no-sandbox", "--disable-dev-shm-usage", "--enable-gpu", "--ignore-gpu-blocklist", "--use-angle=vulkan", "--enable-features=Vulkan"],
});
try {
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  page.on("console", (m) => m.type() === "error" && errors.push(m.text()));
  await page.goto(BASE_URL, { waitUntil: "networkidle" });
  await waitForTheme(page);
  await page.evaluate(() => {
    window.__sameDocument = true;
    window.__transitions = 0;
    const start = document.startViewTransition?.bind(document);
    if (start) document.startViewTransition = (cb) => { window.__transitions++; return start(cb); };
  });
  const bgBefore = await page.evaluate(() => document.querySelector(".lg-bg__img").currentSrc);

  // A nav link: the page id comes from the menu, so the view count can be checked.
  const link = page.locator(".lg-nav a").nth(1);
  const href = await link.getAttribute("href");
  const pageId = Number(new URL(href).searchParams.get("page_id")) || null;
  const before = pageId ? views(pageId) : null;
  await link.click();
  await page.waitForURL(href);
  await page.waitForFunction(() => !document.documentElement.classList.contains("lg-navigating"));

  const after = await page.evaluate(() => ({
    same: window.__sameDocument === true,
    transitions: window.__transitions,
    title: document.title,
    current: document.querySelector(".lg-nav .current-menu-item a")?.href,
    bg: document.querySelector(".lg-bg__img").currentSrc,
    bgCount: document.querySelectorAll(".lg-bg__img").length,
    focus: document.activeElement?.id,
  }));
  assert.ok(after.same, "The document was reloaded instead of swapped");
  assert.equal(after.transitions, 1, "No view transition for the swap");
  assert.equal(after.current, href, "Nav highlight did not follow the page");
  assert.equal(after.bg, bgBefore, "Wallpaper changed during the swap");
  assert.equal(after.bgCount, 1);
  assert.equal(after.focus, "main", "Focus did not move to the new content");
  assert.notEqual(after.title, "", "Title not updated");
  // Screen-reader-only text stays out of sight in the swapped page.
  const leaked = await page.evaluate(() => [...document.querySelectorAll(".lg-sr-only")]
    .filter((el) => el.getBoundingClientRect().width > 1).map((el) => el.textContent.trim()));
  assert.deepEqual(leaked, [], "Visually hidden text is showing");

  // The swapped page's glass is live and ready.
  await page.waitForFunction(() => {
    const layers = [...document.querySelectorAll(".lg-refract--composite")].filter((l) => {
      const r = l.parentElement.getBoundingClientRect();
      return r.height && r.top < innerHeight && r.bottom > 0;
    });
    return layers.length > 0 && layers.every((l) => l.parentElement.hasAttribute("data-refract-ready"));
  }, undefined, { timeout: 5000 });
  // Old page's glass was released: every tracked surface is in the document.
  assert.ok(await page.evaluate(() => [...document.querySelectorAll("[data-lg-path]")].every((el) => el.isConnected)));

  // Page features were bound again: the avatar still tilts under the pointer.
  const avatar = page.locator(".lg-profile__avatar");
  await avatar.hover();
  const angle = await avatar.evaluate(async (el) => {
    await new Promise(requestAnimationFrame);
    await Promise.all(el.getAnimations().map((a) => a.finished));
    const m = new DOMMatrix(getComputedStyle(el).transform);
    return Math.round(Math.atan2(m.b, m.a) * 180 / Math.PI);
  });
  assert.equal(angle, -6, "Avatar did not tilt after the swap");

  if (pageId && before !== null) {
    const counted = views(pageId);
    assert.equal(counted, before + 1, "The visit was not counted exactly once");
  }

  // Back restores the previous page and its scroll position, still without a reload.
  await page.goBack();
  await page.waitForURL(BASE_URL + "/");
  await page.waitForFunction(() => !document.documentElement.classList.contains("lg-navigating"));
  const target = page.locator(".lg-post-card__title a").last();
  await target.scrollIntoViewIfNeeded();
  await page.waitForTimeout(400);
  const scrolled = await page.evaluate(() => scrollY);
  assert.ok(scrolled > 100, "The test link should be below the fold");
  await target.click();
  await page.waitForFunction(() => !document.documentElement.classList.contains("lg-navigating") && /[?&]p=/.test(location.search));
  assert.equal(await page.evaluate(() => scrollY), 0, "A new page should start at the top");
  await page.goBack();
  await page.waitForURL(BASE_URL + "/");
  await page.waitForFunction(() => !document.documentElement.classList.contains("lg-navigating"));
  const restored = await page.evaluate(() => ({ y: scrollY, same: window.__sameDocument === true }));
  assert.ok(restored.same, "Back reloaded the document");
  // The hero subtitle retypes on every visit, so the content above can be a line shorter.
  assert.ok(Math.abs(restored.y - scrolled) < 40, `Scroll not restored: ${restored.y} vs ${scrolled}`);

  // Admin, feeds and other sites are left to the browser.
  const routable = await page.evaluate(() => {
    const a = document.createElement("a");
    a.href = "/wp-login.php";
    document.querySelector("main").append(a);
    let prevented = null;
    document.addEventListener("click", (e) => { prevented = e.defaultPrevented; e.preventDefault(); }, { once: true });
    a.click();
    a.remove();
    return prevented;
  });
  assert.equal(routable, false, "The router intercepted wp-login.php");

  assert.deepEqual(errors, []);
  console.log("nav-switch: same-document swap, transition, glass, views, history OK", { href, title: after.title });
} finally {
  await browser.close();
}
