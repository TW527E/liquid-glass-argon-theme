import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { BASE_URL, getChromium, openPage, waitForTheme } from "./lib/playwright.mjs";

// Render real templates with per-request options. No persistent settings or post edits.
function render(disabled, lost = false) {
  return execFileSync("docker", [
    "compose", "--profile", "cli", "run", "--rm", "-T", "wpcli", "eval", `
    global $wp_query;
    $_SERVER['SERVER_NAME'] = wp_parse_url(home_url(), PHP_URL_HOST);
    ${disabled ? 'add_filter("pre_option_liquid_glass_fun_enabled", fn() => "false");' : ""}
    ${lost ? `
      $wp_query->set_404();
      require get_404_template();
    ` : `
      $id = get_posts(['numberposts' => 1, 'fields' => 'ids'])[0];
      $wp_query = new WP_Query(['p' => $id]);
      add_filter('the_content', fn() => '<pre><code>glass</code></pre>' . str_repeat('<p>Reading</p>', 40));
      require get_single_template();
    `}`,
  ], { encoding: "utf8" });
}

const article = render(false);
const off = render(true);
const off404 = render(true, true);
const missing = BASE_URL + "/?p=2147483647";
const chromium = await getChromium();
const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH ?? "/usr/bin/chromium",
  headless: !process.env.LG_HEADED,
  args: ["--no-sandbox", "--disable-dev-shm-usage", "--ozone-platform=x11"],
});

try {
  for (const mode of ["normal", "reduce", "off", "touch"]) {
    const disabled = mode === "off", reduced = mode === "reduce", touch = mode === "touch";
    const { context, page } = await openPage(browser, {
      reducedMotion: reduced, isMobile: touch, viewport: touch ? { width: 390, height: 844 } : undefined,
    });
    const errors = [];
    page.on("pageerror", error => errors.push(error.message));
    page.on("console", msg => {
      if (msg.type() !== "error") return;
      if (msg.location().url === missing && msg.text().includes("404")) return;
      errors.push(msg.location().url + " " + msg.text());
    });
    await page.clock.install();
    const articleUrl = BASE_URL + "/?lg-test=article";
    await page.route(articleUrl, route => route.fulfill({ contentType: "text/html", body: disabled ? off : article }));
    if (disabled) {
      await page.route(missing, route => route.fulfill({ status: 404, contentType: "text/html", body: off404 }));
      // This Compose site has no WordPress icon or fallback /favicon.ico.
      await page.route("**/favicon.ico", route => route.fulfill({ status: 204 }));
    }
    await page.goto(articleUrl);
    await waitForTheme(page);
    const count = selector => page.locator(selector).count();
    assert.equal(await count('link[rel="icon"][href$="/drop.svg"]'), disabled ? 0 : 1);
    const scroll = fraction => page.locator(".lg-article").evaluate((el, value) => {
      window.scrollTo({ top: el.getBoundingClientRect().top + scrollY + (el.offsetHeight - innerHeight) * value, behavior: "instant" });
    }, fraction);
    await scroll(.5);
    await page.waitForFunction(() => Math.abs(new DOMMatrix(getComputedStyle(document.querySelector("[data-reading-progress]")).transform).a - .5) < .01);
    const buddy = page.locator(".lg-reader");
    assert.equal(await buddy.isVisible(), !disabled && !reduced);
    if (await buddy.isVisible()) assert.ok(await buddy.evaluate(el => Math.abs(el.getBoundingClientRect().x + 11 - el.parentElement.clientWidth / 2) < 2));
    await scroll(1.01);
    await page.waitForFunction(() => document.querySelector("[data-reading-progress]").style.transform === "scaleX(1)");
    assert.equal(await count(".lg-reading-progress .lg-bubble"), disabled ? 0 : 1);
    await page.locator("[data-back-to-top]").click();
    assert.equal(await count(".lg-liftoff"), disabled ? 0 : 1);
    if (!disabled) assert.equal(await page.locator(".lg-liftoff").evaluate(el => getComputedStyle(el).animationName), reduced ? "lg-vanish" : "lg-launch");
    await page.waitForFunction(() => scrollY === 0);
    await page.clock.fastForward(2500);
    assert.equal(await count(".lg-liftoff, .lg-bubble"), 0);

    const avatar = page.locator(".lg-profile__avatar");
    const tilt = () => avatar.evaluate(async el => {
      await Promise.all(el.getAnimations().map(animation => animation.finished));
      const style = getComputedStyle(el);
      const m = new DOMMatrix(style.transform);
      return [Math.round(Math.atan2(m.b, m.a) * 180 / Math.PI), +Math.hypot(m.a, m.b).toFixed(2), style.translate];
    });
    const link = page.locator(".lg-profile__avatar-link");
    const url = await link.getAttribute("href");
    // Sample during the input event so even a slow test runner sees the short-lived burst.
    await avatar.evaluate(el => {
      el.closest(".lg-profile__portrait").addEventListener("click", () => {
        window.surprise = {
          bits: document.querySelectorAll(".lg-confetti i").length,
          spin: el.getAnimations().some(a => a.effect.getKeyframes().some(k => k.rotate)),
          line: document.querySelector(".lg-profile__portrait .lg-bubble")?.textContent,
        };
      });
    });
    let requests = 0;
    await context.route(url, route => { requests++; return route.fulfill({ status: 204 }); });
    await page.clock.fastForward(46_000);
    assert.equal(await count(".lg-profile__portrait.is-asleep"), disabled ? 0 : 1);
    if (touch) {
      await avatar.evaluate(el => el.scrollIntoView({ behavior: "instant", block: "center" }));
      const rect = await avatar.boundingBox();
      const cdp = await context.newCDPSession(page);
      await cdp.send("Input.dispatchTouchEvent", { type: "touchStart", touchPoints: [{ x: rect.x + 42, y: rect.y + 42 }] });
      await page.waitForSelector(".lg-profile__portrait.is-pressed");
      assert.deepEqual(await tilt(), [-6, 1.04, "none"]);
      await cdp.send("Input.dispatchTouchEvent", { type: "touchCancel", touchPoints: [] });
      await cdp.detach();
      for (let i = 0; i < 3; i++) await page.touchscreen.tap(rect.x + 42, rect.y + 42);
    } else {
      await avatar.hover();
      if (!disabled && !reduced) await page.waitForSelector(".lg-cursor.is-snapped.is-wide", { state: "attached" });
      assert.deepEqual(await tilt(), disabled ? [0, 1, "none"] : [-6, 1.04, "none"]);
      if (!disabled) {
        await page.locator(".lg-profile__button").hover();
        assert.deepEqual(await tilt(), [-6, 1.04, "none"]);
        await avatar.click({ clickCount: 3 });
      } else {
        await avatar.click();
        await page.waitForFunction(() => document.readyState === "complete");
      }
    }
    assert.equal(await count(".lg-profile__portrait.is-asleep"), 0);
    const surprise = await page.evaluate(() => window.surprise);
    assert.equal(!!surprise.line, !disabled);
    assert.equal(surprise.bits, disabled || reduced ? 0 : 12);
    assert.equal(surprise.spin, !disabled && !reduced);
    if (!disabled) {
      await link.press("Space");
      assert.notEqual(await page.locator(".lg-profile__portrait .lg-bubble").textContent(), surprise.line);
    }
    await page.clock.fastForward(2500);
    assert.equal(await count(".lg-bubble, .lg-confetti"), 0);
    assert.equal(requests, disabled ? 1 : 0);
    if (!disabled) {
      const navigation = page.waitForResponse(url);
      await avatar.click();
      await page.clock.fastForward(350);
      await navigation;
      assert.equal(requests, 1);
    }

    await page.evaluate(() => window.scrollTo({ top: 0, behavior: "instant" }));
    const toggle = page.locator("[data-theme-toggle]");
    await toggle.press("Enter");
    assert.equal(await toggle.getAttribute("data-theme-mode"), "light");
    const icon = toggle.locator(".lg-theme-btn__icon--light");
    assert.equal(await icon.evaluate(el => getComputedStyle(el).animationName), disabled ? "none" : reduced ? "lg-vanish" : "lg-orbit");
    await page.locator(".lg-code__copy").first().click();
    await page.waitForSelector(".lg-code__copy.is-done");
    assert.equal(await count(".lg-code .lg-bubble"), disabled ? 0 : 1);
    await page.locator("[data-share-open]").first().click();
    await page.locator("[data-share-copy]").click();
    if (disabled) await page.waitForFunction(() => document.querySelector("[data-share-copy-label]").textContent === window.LiquidGlassTheme.i18n.copied);
    else await page.waitForSelector("[data-share-copy] .lg-bubble");
    assert.equal(await count(".lg-share .lg-bubble"), disabled ? 0 : 1);
    await page.keyboard.press("Escape");
    await page.clock.fastForward(2600);

    assert.equal((await page.goto(missing)).status(), 404);
    await waitForTheme(page);
    assert.equal(await count(".lg-lost"), disabled ? 0 : 1);
    if (!disabled) await page.locator(".lg-lost").press("Enter");
    assert.equal(await count(".lg-404 .lg-bubble"), disabled ? 0 : 1);
    assert.equal(await count(".lg-404 .lg-confetti"), disabled || reduced ? 0 : 1);
    assert.deepEqual(errors, []);
    console.log("fun:", mode, "avatar, nap, reading, copy, theme, launch, 404 and icon OK");
    await context.close();
  }
} finally {
  await browser.close();
}
