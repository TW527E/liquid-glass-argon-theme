/** Injects a per-frame opacity sampler for `.lg-bg__img`. */
export async function installBgSampler(page, maxFrames = 80) {
  await page.addInitScript((limit) => {
    window.__lgBgFrames = [];
    const tick = () => {
      const img = document.querySelector(".lg-bg__img");
      if (img) {
        window.__lgBgFrames.push({
          opacity: Number.parseFloat(getComputedStyle(img).opacity),
          loaded: img.classList.contains("is-loaded"),
        });
      }
      if (window.__lgBgFrames.length < limit) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  }, maxFrames);
}

export async function readBgFrames(page) {
  return page.evaluate(() => window.__lgBgFrames ?? []);
}

export function summarizeOpacityFrames(frames) {
  const opacity0 = frames.filter((f) => f.opacity < 0.05).length;
  const midFade = frames.filter((f) => f.opacity > 0.05 && f.opacity < 0.95).length;
  const full = frames.filter((f) => f.opacity >= 0.95).length;
  return { total: frames.length, opacity0, midFade, full };
}

/** Navigation should keep the backdrop at full opacity after the boot frame. */
export function assertNoNavFlicker(frames, { allowBootZeros = 2 } = {}) {
  const summary = summarizeOpacityFrames(frames);
  if (summary.midFade > 0) {
    throw new Error(`mid-fade frames detected: ${JSON.stringify(summary)}`);
  }
  const tail = frames.slice(Math.min(allowBootZeros, frames.length));
  const bad = tail.find((f) => f.opacity < 0.99);
  if (bad) {
    throw new Error(`opacity dip after boot: ${JSON.stringify({ summary, bad })}`);
  }
  return summary;
}