import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { BASE_URL, getChromium, waitForTheme } from "./lib/playwright.mjs";
import { discoverPostPath } from "./lib/routes.mjs";

const firefox = process.env.LG_FIREFOX;
const engine = firefox ? (await import(firefox)).firefox : await getChromium();
const browser = await engine.launch({
  headless: !process.env.LG_HEADED,
  ...(!firefox && {
    executablePath: process.env.CHROMIUM_PATH ?? "/usr/bin/chromium",
    args: ["--no-sandbox", "--disable-dev-shm-usage", "--ozone-platform=x11"],
  }),
});

const errors = [];
async function open(page, body) {
  page.setDefaultTimeout(6000);
  page.on("pageerror", e => errors.push(e.message));
  page.on("console", msg => { if (msg.type() === "error") errors.push(msg.text()); });
  if (body) {
    const url = BASE_URL + "/?lg-test=share";
    await page.route(url, route => route.fulfill({ contentType: "text/html", body }));
    await page.goto(url);
  } else {
    await page.goto(BASE_URL);
    await page.goto(BASE_URL + await discoverPostPath(page));
  }
  await waitForTheme(page);
}

async function anchored(trigger, above) {
  const result = await trigger.evaluate(async btn => {
    const menu = document.getElementById(btn.getAttribute("aria-controls"));
    await Promise.all(menu.getAnimations().map(animation => animation.finished));
    const r = btn.getBoundingClientRect();
    const m = menu.getBoundingClientRect();
    const top = m.bottom < r.top;
    return {
      above: top, expanded: btn.getAttribute("aria-expanded"),
      anchored: Math.abs((top ? r.top - m.bottom : m.top - r.bottom) - 8) < 3 && m.left < r.right && m.right > r.left,
      fits: m.left >= 0 && m.top >= 0 && m.right <= innerWidth && m.bottom <= innerHeight && m.width <= 230,
      focused: menu.contains(document.activeElement),
    };
  });
  assert.deepEqual(result, { above, expanded: "true", anchored: true, fits: true, focused: true });
}

async function closed(trigger) {
  await trigger.page().waitForFunction(() => !document.querySelector("#lg-share.is-open"));
  assert.equal(await trigger.getAttribute("aria-expanded"), "false");
  assert.ok(await trigger.evaluate(btn => btn === document.activeElement), "return focus to opener");
}

try {
  const page = await browser.newPage({ viewport: { width: 1280, height: 800 } });
  await page.addInitScript(() => {
    Object.defineProperty(navigator, "clipboard", { value: { writeText: async text => { window.copied = text; } } });
    navigator.share = data => new Promise((resolve, reject) => {
      window.shared = data;
      window.dispatchEvent(new Event("blur"));
      window.finishShare = cancel => {
        if (cancel) reject(new DOMException("Cancelled", "AbortError"));
        else resolve();
        window.dispatchEvent(new Event("focus"));
      };
    });
  });
  await open(page);
  const menu = page.locator("#lg-share");
  const article = page.locator(".lg-article__share-btn");
  const footer = page.locator(".lg-footer [data-share-open]");
  const copy = page.locator("[data-share-copy]");
  const more = page.locator("[data-share-native]");
  const url = await menu.getAttribute("data-share-url");
  const title = await menu.getAttribute("data-share-title");
  assert.equal(await page.evaluate(() => window.LiquidGlassTheme.cursorMode), "ipados");
  await page.evaluate(() => {
    window.shareMotion = [];
    document.querySelector("#lg-share").addEventListener("animationend", e => window.shareMotion.push(e.animationName));
    // Sample paints, including frames between OS events and the next mouse movement.
    window.missing = [];
    window.native = () => !document.documentElement.classList.contains("lg-cursor-hidden");
    function sample() {
      if (!window.native()) {
        const dot = document.querySelector(".lg-cursor.is-visible:popover-open");
        const r = dot?.getBoundingClientRect();
        if (!r?.width || !r.height || r.right <= 0 || r.bottom <= 0 || r.left >= innerWidth || r.top >= innerHeight ||
            !dot.checkVisibility({ opacityProperty: true, visibilityProperty: true })) {
          window.missing.push(document.activeElement?.outerHTML.slice(0, 90));
        }
      }
      requestAnimationFrame(sample);
    }
    sample();
  });
  const native = async () => assert.ok(await page.evaluate(() => window.native()), "native pointer restored");
  const move = async x => {
    await page.mouse.move(x, 310);
    await page.waitForFunction(() => !window.native());
  };
  await article.evaluate(btn => btn.scrollIntoView({ block: "start", behavior: "instant" }));
  await article.evaluate(() => scrollBy({ top: -140, behavior: "instant" }));
  await article.click();
  await anchored(article, false);
  assert.ok(await menu.evaluate(el => el.matches(":popover-open")));
  assert.ok(await copy.evaluate(el => el === document.activeElement));
  await page.keyboard.press("ArrowUp");
  const rows = menu.locator('[role="menuitem"]:visible');
  assert.ok(await rows.last().evaluate(el => el === document.activeElement));
  await page.keyboard.press("ArrowDown");
  await page.keyboard.press("ArrowDown");
  assert.ok(await page.evaluate(() => document.activeElement.hostname === "x.com"));
  for (const domain of ["x.com", "t.me"]) {
    const link = new URL(await menu.locator(`a[href*="${domain}"]`).getAttribute("href"));
    assert.equal(link.searchParams.get("url"), url);
    assert.equal(link.searchParams.get("text"), title);
  }
  await page.keyboard.press("Home");
  await page.keyboard.press("Enter");
  await copy.locator(".lg-bubble").waitFor();
  assert.equal(await page.evaluate(() => window.copied), url);
  await page.keyboard.press("Escape");
  await closed(article);
  await page.waitForFunction(() => window.shareMotion.includes("lg-share-out"));
  assert.ok(await page.evaluate(() => window.shareMotion.includes("lg-share-in")));
  await native();

  await footer.click();
  await anchored(footer, true);
  await page.mouse.click(4, 310);
  await closed(footer);
  await footer.press("ArrowUp");
  await anchored(footer, true);
  assert.ok(await rows.last().evaluate(el => el === document.activeElement));
  await footer.click();
  await closed(footer);

  for (const cancel of [false, true]) {
    await footer.click();
    await more.hover();
    await page.waitForSelector(".lg-cursor.is-snapped:popover-open");
    await more.click();
    await closed(footer);
    await native();
    assert.deepEqual(await page.evaluate(() => window.shared), { title, url });
    await page.evaluate(cancel => {
      if (cancel) {
        document.documentElement.dispatchEvent(new PointerEvent("pointerleave"));
        document.dispatchEvent(new Event("visibilitychange"));
        window.dispatchEvent(new KeyboardEvent("keydown", { key: "Tab", metaKey: true }));
      }
      window.finishShare(cancel);
    }, cancel);
    await native();
    await move(15);
    await page.evaluate(() => {
      window.dispatchEvent(new Event("blur"));
      window.dispatchEvent(new Event("focus"));
    });
    await native();
  }

  const dialog = page.locator("#lg-lightbox");
  await move(20);
  await page.evaluate(() => document.documentElement.dispatchEvent(new PointerEvent("pointerleave")));
  await native();
  await move(21);
  await page.evaluate(() => {
    Object.defineProperty(document, "hidden", { configurable: true, value: true });
    document.dispatchEvent(new Event("visibilitychange"));
    delete document.hidden;
    document.dispatchEvent(new Event("visibilitychange"));
  });
  await native();
  await move(22);
  await dialog.evaluate(el => el.showModal());
  await page.evaluate(() => {
    window.dispatchEvent(new Event("blur"));
    window.dispatchEvent(new Event("focus"));
  });
  await native();
  await move(25);
  await page.keyboard.press("Escape");
  await dialog.waitFor({ state: "hidden" });
  await native();
  await move(8);
  await page.waitForFunction(() => window.native(), null, { timeout: 5000 });
  assert.deepEqual(await page.evaluate(() => window.missing), []);
  await page.close();

  // Render a request-local support fixture without changing the blog's options.
  const body = execFileSync("docker", [
    "compose", "--profile", "cli", "run", "--rm", "-T", "wpcli", "eval", `
      global $wp_query;
      $_SERVER['SERVER_NAME'] = wp_parse_url(home_url(), PHP_URL_HOST);
      $wp_query = new WP_Query(['p' => get_posts(['numberposts' => 1, 'fields' => 'ids'])[0]]);
      add_filter('pre_option_liquid_glass_donate_url', fn() => 'https://example.org/support');
      add_filter('pre_option_liquid_glass_donate_qrcode', fn() => get_template_directory_uri() . '/assets/img/drop.svg');
      add_filter('pre_option_liquid_glass_donate_note', fn() => 'Thanks!');
      require get_single_template();`,
  ], { encoding: "utf8" });
  const mobile = await browser.newPage({
    viewport: { width: 360, height: 640 }, hasTouch: true, isMobile: !firefox, reducedMotion: "reduce",
  });
  await mobile.addInitScript(() => Object.defineProperty(navigator, "share", { value: undefined }));
  await open(mobile, body);
  // Exercise the JS coordinates even on browsers with CSS anchor positioning.
  await mobile.evaluate(() => {
    for (const sheet of document.styleSheets) {
      if (sheet.href && new URL(sheet.href).origin !== location.origin) continue;
      for (const rule of [...sheet.cssRules]) {
        if (rule instanceof CSSSupportsRule && rule.conditionText.includes("anchor(bottom)")) {
          sheet.deleteRule([...sheet.cssRules].indexOf(rule));
        }
      }
    }
  });
  const button = mobile.locator(".lg-footer [data-share-open]");
  await button.tap();
  await anchored(button, true);
  assert.ok(await mobile.locator("[data-share-native]").isHidden());
  await mobile.locator('[aria-controls="lg-share-support"]').tap();
  const support = mobile.locator("#lg-share-support");
  assert.equal(await support.locator("p").textContent(), "Thanks!");
  await mobile.waitForFunction(() => document.querySelector("#lg-share-support img").naturalWidth > 0);
  assert.equal(await support.locator("a").getAttribute("href"), "https://example.org/support");
  await anchored(button, true);
  await mobile.touchscreen.tap(4, 310);
  await closed(button);
  assert.deepEqual(errors, []);
  console.log("share:", engine.name(), browser.version(), "placement, keyboard, copy, share, cursor and mobile support OK");
} finally {
  await browser.close();
}
