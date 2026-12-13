#!/usr/bin/env node
import { launchBrowser, openPage, BASE_URL, waitForTheme } from "./lib/playwright.mjs";

const browser = await launchBrowser();
try {
  const { page } = await openPage(browser, { viewport: { width: 1440, height: 900 } });
  await page.goto(`${BASE_URL}/?cat=1`, { waitUntil: "networkidle" });
  await waitForTheme(page);

  const row = await page.evaluate(() => {
    const stream = document.querySelector(".lg-stream");
    const cards = stream ? [...stream.querySelectorAll(":scope > .lg-post-card")] : [];
    if (!cards.length) return { empty: true };
    const card = cards[0];
    const style = getComputedStyle(card);
    const art = card.querySelector(".lg-post-card__cover-link.lg-post-card__art");
    return {
      count: cards.length,
      gridColumn: style.gridColumn,
      artDisplay: art ? getComputedStyle(art).display : "none",
    };
  });

  if (row.empty) console.log("archive-single-span: no posts in the default category, skipping the lone-card check");
  if (row.count === 1) {
    if (row.gridColumn !== "1 / -1") {
      throw new Error(`lone archive card should span full row, got grid-column: ${row.gridColumn}`);
    }
    if (row.artDisplay !== "none") {
      throw new Error(`lone archive card should hide generated art, got display: ${row.artDisplay}`);
    }
  }

  const search = await page.goto(`${BASE_URL}/?s=liquid`, { waitUntil: "networkidle" });
  await waitForTheme(page);
  const searchRow = await page.evaluate(() => {
    const cards = [...document.querySelectorAll(".lg-stream > .lg-post-card")];
    if (cards.length !== 1) return { skip: true };
    const card = cards[0];
    return {
      gridColumn: getComputedStyle(card).gridColumn,
      artDisplay: getComputedStyle(card.querySelector(".lg-post-card__cover-link.lg-post-card__art") || {}).display,
    };
  });

  if (!searchRow.skip) {
    if (searchRow.gridColumn !== "1 / -1") {
      throw new Error(`lone search card grid-column: ${searchRow.gridColumn}`);
    }
    if (searchRow.artDisplay !== "none") {
      throw new Error(`lone search card art visible`);
    }
  }

  console.log("archive-single-span: OK", row);
} finally {
  await browser.close();
}