#!/usr/bin/env node
import { launchBrowser, openPage, BASE_URL, waitForTheme } from "./lib/playwright.mjs";

const MIN_TITLE = 3;
const MIN_SUBTITLE = 4.5;

const browser = await launchBrowser();
try {
  const { page } = await openPage(browser, { viewport: { width: 1280, height: 800 } });
  await page.addInitScript(() => {
    try {
      localStorage.setItem("lg-theme", "light");
    } catch {
      /* ignore */
    }
  });
  await page.goto(BASE_URL, { waitUntil: "networkidle" });
  await waitForTheme(page);

  const lights = await page.evaluate(() => {
    const list = window.LGBG?.config?.list ?? [];
    return list.filter((i) => i.tone === "light" && i.weight > 0).map((i) => i.src).slice(0, 5);
  });
  if (lights.length < 3) throw new Error(`need at least 3 light-tone images, got ${lights.length}`);

  const results = [];
  for (const src of lights.slice(0, 3)) {
    await page.evaluate(
      (imageSrc) => {
        const boot = window.LGBG;
        if (!boot) return;
        const key = `lg-bg:${boot.config.hash}`;
        sessionStorage.setItem(
          key,
          JSON.stringify({ src: imageSrc, tone: "light", b: "s" }),
        );
      },
      src,
    );
    await page.reload({ waitUntil: "networkidle" });
    await page.waitForFunction(
      () => document.querySelector(".lg-bg__img")?.naturalWidth > 0,
      undefined,
      { timeout: 20_000 },
    );
    await page.waitForSelector(".lg-hero__inner");

    const row = await page.evaluate(() => {
      const hero = document.querySelector(".lg-hero__inner");
      const bg = document.querySelector(".lg-bg__img");
      const titleEl = document.querySelector(".lg-hero__title");
      const subEl = document.querySelector(".lg-hero__subtitle");
      if (!hero || !bg || !subEl) return null;

      const rect = hero.getBoundingClientRect();
      const canvas = document.createElement("canvas");
      const cw = 80;
      const ch = 40;
      canvas.width = cw;
      canvas.height = ch;
      const ctx = canvas.getContext("2d", { willReadFrequently: true });
      if (!ctx) return null;

      const vw = window.innerWidth;
      const vh = window.innerHeight;
      const scale = Math.max((vw * 1.08) / bg.naturalWidth, (vh * 1.08) / bg.naturalHeight);
      const drawW = bg.naturalWidth * scale;
      const drawH = bg.naturalHeight * scale;
      const ox = (vw - drawW) / 2;
      const oy = (vh - drawH) / 2;
      ctx.drawImage(bg, rect.left - ox, rect.top - oy, rect.width, rect.height, 0, 0, cw, ch);
      const data = ctx.getImageData(0, 0, cw, ch).data;
      let rs = 0;
      let gs = 0;
      let bs = 0;
      let n = 0;
      for (let i = 0; i < data.length; i += 4) {
        rs += data[i];
        gs += data[i + 1];
        bs += data[i + 2];
        n++;
      }
      const wall = [rs / n, gs / n, bs / n];
      const glass = 0.38;
      const backdrop = wall.map((c) => c * (1 - glass) + 255 * glass);

      const parseRgb = (css) => {
        const probe = document.createElement("canvas");
        probe.width = probe.height = 1;
        const pctx = probe.getContext("2d");
        pctx.fillStyle = css;
        pctx.fillRect(0, 0, 1, 1);
        const [r, g, b] = pctx.getImageData(0, 0, 1, 1).data;
        return [r, g, b];
      };
      const rel = ([r, g, b]) => {
        const f = (c) => {
          const s = c / 255;
          return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
        };
        return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b);
      };
      const ratio = (fg, bgRgb) => {
        const l1 = rel(fg);
        const l2 = rel(bgRgb);
        return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
      };

      const subFg = parseRgb(getComputedStyle(subEl).color);
      const subContrast = ratio(subFg, backdrop);
      const titleHidden = titleEl?.classList.contains("lg-sr-only");
      let titleContrast = null;
      if (titleEl && !titleHidden) {
        titleContrast = ratio(parseRgb(getComputedStyle(titleEl).color), backdrop);
      }
      return { src: bg.currentSrc || bg.src, titleContrast, subContrast, titleHidden };
    });

    if (!row) throw new Error("contrast sample failed");
    results.push(row);
    if (row.titleContrast != null && row.titleContrast < MIN_TITLE) {
      throw new Error(`title contrast ${row.titleContrast.toFixed(2)} < ${MIN_TITLE} on ${row.src}`);
    }
    if (row.subContrast < MIN_SUBTITLE) {
      throw new Error(`subtitle contrast ${row.subContrast.toFixed(2)} < ${MIN_SUBTITLE} on ${row.src}`);
    }
  }

  console.log(
    "hero-contrast: OK",
    results.map((r) => ({
      title: r.titleContrast?.toFixed(2) ?? "hidden",
      subtitle: r.subContrast.toFixed(2),
    })),
  );
} finally {
  await browser.close();
}