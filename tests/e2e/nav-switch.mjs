import assert from "node:assert/strict";
import { spawn } from "node:child_process";
import { once } from "node:events";
import { mkdtempSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { BASE_URL } from "./lib/playwright.mjs";

// Attach to the tab, not directly to the page. A page debugger disables Chromium prerendering.
const profile = mkdtempSync(join(tmpdir(), "lg-nav-"));
const browser = spawn(process.env.CHROMIUM_PATH ?? "/usr/bin/chromium", [
  "--headless", "--no-sandbox", "--no-first-run", "--disable-dev-shm-usage",
  "--enable-gpu", "--ignore-gpu-blocklist", "--use-angle=vulkan", "--enable-features=Vulkan",
  "--remote-debugging-port=0", "--user-data-dir=" + profile, "--window-size=1280,900", "about:blank",
]);
const timeout = setTimeout(() => browser.kill(), 30_000);
try {
  const endpoint = await new Promise((resolve, reject) => {
    browser.once("error", reject);
    browser.once("exit", () => reject(new Error("Chromium stopped during launch")));
    browser.stderr.on("data", (chunk) => {
      const match = String(chunk).match(/DevTools listening on (ws:\/\/\S+)/);
      if (match) resolve(match[1]);
    });
  });
  const socket = new WebSocket(endpoint);
  await once(socket, "open");
  let id = 0, page, prerender;
  const pending = new Map();
  const send = (sessionId, method, params = {}) => new Promise((resolve, reject) => {
    pending.set(++id, { resolve, reject });
    socket.send(JSON.stringify({ id, sessionId, method, params }));
  });
  const evaluate = async (target, expression) => {
    const response = await send(target, "Runtime.evaluate", { expression, returnByValue: true, awaitPromise: true });
    assert.ok(!response.exceptionDetails, response.exceptionDetails?.exception?.description);
    return response.result.value;
  };
  const ready = Promise.withResolvers();
  const loaded = Promise.withResolvers();
  socket.onmessage = ({ data }) => {
    const { id, method, params, result, error } = JSON.parse(data);
    if (id) {
      if (error) pending.get(id).reject(new Error(error.message));
      else pending.get(id).resolve(result);
      pending.delete(id);
    } else if (method === "Target.attachedToTarget" && params.targetInfo.type === "page") {
      if (params.targetInfo.subtype === "prerender") prerender = params.sessionId;
      else page = params.sessionId;
    } else if (method === "Page.domContentEventFired") {
      loaded.resolve();
    } else if (method === "Preload.prerenderStatusUpdated") {
      if (params.status === "Ready") ready.resolve(params.key.url);
      if (params.status === "Failure") ready.reject(new Error(params.prerenderStatus));
    }
  };
  const { targetInfos } = await send(undefined, "Target.getTargets", { filter: [{ type: "tab" }] });
  const { sessionId } = await send(undefined, "Target.attachToTarget", { targetId: targetInfos[0].targetId, flatten: true });
  await send(sessionId, "Target.setAutoAttach", { autoAttach: true, waitForDebuggerOnStart: false, flatten: true });
  await send(page, "Preload.enable");
  await send(page, "Page.enable");
  await send(page, "Page.navigate", { url: BASE_URL });
  await loaded.promise;
  const { href, x, y } = await evaluate(page, `(async () => {
    await document.fonts.ready;
    if (getComputedStyle(document.querySelector(".lg-bg")).viewTransitionName !== "none") {
      throw new Error("A separate wallpaper snapshot obscures the page");
    }
    const link = [...document.querySelectorAll('.lg-nav a')].find(a => a.origin === location.origin && a.href !== location.href);
    const rect = link.getBoundingClientRect();
    return {href: link.href, x: rect.x + rect.width/2, y: rect.y + rect.height/2};
  })()`);
  await send(page, "Input.dispatchMouseEvent", { type: "mouseMoved", x, y });
  assert.equal(await ready.promise, href);
  const pre = await evaluate(prerender, `(() => {
    window.transitionFrames = new Promise(resolve => addEventListener("pagereveal", async e => {
      if (!e.viewTransition) return resolve([]);
      await e.viewTransition.ready;
      const frames = [];
      const tick = () => {
        const layers = [...document.querySelectorAll('.lg-refract--composite')].filter(layer => {
          const r = layer.parentElement.getBoundingClientRect();
          return r.height && r.top < innerHeight && r.bottom > 0;
        });
        const opacity = Number(getComputedStyle(document.documentElement, '::view-transition-new(root)').opacity);
        const glass = layers.length && layers.every(layer => layer.parentElement.hasAttribute("data-refract-ready")
          && [...layer.querySelectorAll("img")].every(img => img.complete && img.naturalWidth));
        frames.push({opacity, glass, background: getComputedStyle(document.querySelector(".lg-bg__img")).opacity});
        if (opacity < 1) requestAnimationFrame(tick);
        else resolve(e.viewTransition.finished.then(() => frames));
      };
      tick();
    }));
    return document.prerendering;
  })()`);
  assert.equal(pre, true);
  for (const type of ["mousePressed", "mouseReleased"]) {
    await send(page, "Input.dispatchMouseEvent", { type, x, y, button: "left", clickCount: 1 });
  }
  const frames = await evaluate(prerender, "transitionFrames");
  const activation = await evaluate(prerender, 'performance.getEntriesByType("navigation")[0].activationStart');
  assert.ok(activation > 0);
  assert.ok(frames.some(f => f.opacity > 0 && f.opacity < 1), "No cross-document fade");
  assert.ok(frames.every(f => !f.opacity || (f.glass && f.background === "1")), JSON.stringify(frames));
  // Standalone Chromium can report (hover: none) despite dispatching actual mouse events.
  const point = await evaluate(prerender, `(() => {
    const r = document.querySelector(".lg-profile__avatar").getBoundingClientRect();
    return { x: r.left + r.width / 2, y: r.top + r.height / 2 };
  })()`);
  await send(prerender, "Input.dispatchMouseEvent", { type: "mouseMoved", ...point });
  const angle = await evaluate(prerender, `(async () => {
    const avatar = document.querySelector(".lg-profile__avatar");
    await new Promise(requestAnimationFrame);
    await Promise.all(avatar.getAnimations().map(animation => animation.finished));
    const m = new DOMMatrix(getComputedStyle(avatar).transform);
    return Math.round(Math.atan2(m.b, m.a) * 180 / Math.PI);
  })()`);
  assert.equal(angle, -6, "Avatar did not tilt after prerender activation");
  console.log("nav-switch: prerender, view transition and glass OK", { href, activation, frames: frames.length });
  socket.close();
} finally {
  clearTimeout(timeout);
  if (browser.exitCode === null && !browser.signalCode) {
    browser.kill();
    await once(browser, "exit");
  }
  rmSync(profile, { recursive: true, force: true, maxRetries: 3 });
}
