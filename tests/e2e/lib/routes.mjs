import { BASE_URL } from "./playwright.mjs";

/** Discover a post URL on the site without mutating WordPress data. */
export async function discoverPostPath(page) {
  const fromCard = await page
    .locator("a.lg-post-card__cover-link, a.lg-post-card__title a")
    .first()
    .getAttribute("href")
    .catch(() => null);
  if (fromCard) return new URL(fromCard, BASE_URL).pathname + new URL(fromCard, BASE_URL).search;

  const sample = await page
    .locator('a[href*="?p="]')
    .first()
    .getAttribute("href")
    .catch(() => null);
  if (sample) return new URL(sample, BASE_URL).pathname + new URL(sample, BASE_URL).search;

  return "/?p=1";
}