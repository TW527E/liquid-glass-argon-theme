#!/usr/bin/env node
// A card's cover must fill its frame (centered crop, like the article page), not keep its
// own ratio and show only the top band.
import assert from "node:assert/strict";
import { launchBrowser, BASE_URL } from "./lib/playwright.mjs";

const browser = await launchBrowser();
try {
  for (const width of [1440, 390]) {
    const page = await browser.newPage({ viewport: { width, height: 900 } });
    await page.goto(BASE_URL, { waitUntil: "networkidle" });
    const covers = await page.evaluate(() => [...document.querySelectorAll(".lg-post-card__cover")].map((img) => {
      const r = img.getBoundingClientRect();
      const f = img.parentElement.getBoundingClientRect();
      return { post: img.closest("article")?.id, img: [r.width, r.height], frame: [f.width, f.height], fit: getComputedStyle(img).objectFit };
    }));
    assert.ok(covers.length > 0, "No covers on the home page");
    for (const c of covers) {
      assert.equal(c.fit, "cover", JSON.stringify(c));
      assert.ok(Math.abs(c.img[0] - c.frame[0]) < 1 && Math.abs(c.img[1] - c.frame[1]) < 1, `Cover overflows its frame at ${width}px: ${JSON.stringify(c)}`);
    }
    await page.close();
  }
  console.log("cover-crop: card covers fill their frames");
} finally {
  await browser.close();
}
