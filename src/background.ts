import { showBackground } from "@tw527e/liquid-glass";

/**
 * Background lifecycle after the inline boot (assets/js/bg-boot.js) has chosen the first image:
 * finish the first load, ask the remote link when configured, follow theme and layout changes,
 * and shuffle on request. The choice is stored so the next page shows it with no fade.
 */

export interface BgImage {
  src: string;
  tone?: "light" | "dark";
  device?: "mobile" | "desktop";
  weight?: number;
  title?: string;
  link?: string;
  persist?: boolean;
  remote?: boolean;
  /** Average colour, painted on <html> before the image so a navigation never flashes the browser's base colour. */
  avg?: string;
}

interface BgBoot {
  config: { mode: "list" | "remote"; remote: string; timeout: number; list: BgImage[]; fallback?: string; rotate?: string };
  current: BgImage | null;
  instant: boolean;
  tone(): "light" | "dark";
  device(): "mobile" | "desktop";
  fits(i: BgImage): boolean;
  hasTone(t: string): boolean;
  suits(i: BgImage | null): boolean;
  pick(exclude?: string | string[]): BgImage | null;
  read(): BgImage | null;
  save(i: BgImage | null): void;
  clear(): void;
  media: MediaQueryList;
}

declare global {
  interface Window {
    LGBG?: BgBoot;
  }
}

const BG_EVENT = "lg:background";

function reducedMotion(): boolean {
  return window.matchMedia("(prefers-reduced-motion: reduce)").matches;
}

function fadeMs(): number {
  return reducedMotion() ? 0 : 300;
}

function firstLoad(img: HTMLImageElement): Promise<boolean> {
  if (img.complete) return Promise.resolve(img.naturalWidth > 0);
  return new Promise((resolve) => {
    img.addEventListener("load", () => resolve(img.naturalWidth > 0), { once: true });
    img.addEventListener("error", () => resolve(false), { once: true });
  });
}

async function fetchRemote(boot: BgBoot): Promise<BgImage | null> {
  const { remote, timeout } = boot.config;
  if (!remote) return null;
  const ctrl = new AbortController();
  const timer = window.setTimeout(() => ctrl.abort(), timeout + 1500);
  try {
    const res = await fetch(remote, { signal: ctrl.signal, credentials: "same-origin" });
    if (!res.ok) return null;
    const json = (await res.json()) as { success?: boolean; data?: BgImage };
    return json.success && json.data?.src ? { ...json.data, remote: true } : null;
  } catch {
    return null;
  } finally {
    clearTimeout(timer);
  }
}

/** Cover-cropped brightness where the glass panels sit (matches bg-manager.js, kept light). */
function sampleBrightness(img: HTMLImageElement): number | null {
  const w = img.naturalWidth;
  const h = img.naturalHeight;
  if (!w || !h) return null;
  const phone = h > w * 1.1;
  const cw = phone ? 36 : 64;
  const ch = phone ? 64 : 36;
  const aspect = cw / ch;
  let sw = w;
  let sh = h;
  let sx = 0;
  let sy = 0;
  if (w / h > aspect) {
    sw = h * aspect;
    sx = (w - sw) / 2;
  } else {
    sh = w / aspect;
    sy = (h - sh) / 2;
  }
  try {
    const canvas = document.createElement("canvas");
    canvas.width = cw;
    canvas.height = ch;
    const ctx = canvas.getContext("2d", { willReadFrequently: true });
    if (!ctx) return null;
    ctx.drawImage(img, sx, sy, sw, sh, 0, 0, cw, ch);
    const d = ctx.getImageData(0, 0, cw, ch).data;
    let sum = 0;
    let total = 0;
    for (let y = 0; y < ch; y++) {
      for (let x = 0; x < cw; x++) {
        const fx = (x + 0.5) / cw;
        const fy = (y + 0.5) / ch;
        let wt = 0.15;
        if (phone) {
          if (fy <= 0.1) wt = 2;
          else if (fx >= 0.04 && fx <= 0.96 && fy >= 0.16 && fy <= 0.92) wt = 4;
        } else if (fy >= 0.015 && fy <= 0.09 && fx >= 0.06 && fx <= 0.94) wt = 2;
        else if (fx >= 0.06 && fx <= 0.26 && fy >= 0.18 && fy <= 0.92) wt = 3;
        else if (fx >= 0.28 && fx <= 0.94 && fy >= 0.18 && fy <= 0.78) wt = 4;
        const i = (y * cw + x) * 4;
        sum += wt * (0.2126 * d[i] + 0.7152 * d[i + 1] + 0.0722 * d[i + 2]);
        total += wt;
      }
    }
    return sum / total / 255;
  } catch {
    return null;
  }
}

function toneFromBrightness(b: number | null): "light" | "dark" | undefined {
  if (b === null) return undefined;
  return b < 0.42 ? "dark" : "light";
}

/** The image's average colour as #rrggbb, or null when it cannot be read (e.g. a tainted canvas). */
function averageColor(img: HTMLImageElement): string | null {
  if (!img.naturalWidth || !img.naturalHeight) return null;
  try {
    const canvas = document.createElement("canvas");
    canvas.width = canvas.height = 1;
    const ctx = canvas.getContext("2d", { willReadFrequently: true });
    if (!ctx) return null;
    ctx.drawImage(img, 0, 0, 1, 1);
    const [r, g, b] = ctx.getImageData(0, 0, 1, 1).data;
    return "#" + [r, g, b].map((v) => v.toString(16).padStart(2, "0")).join("");
  } catch {
    return null;
  }
}

/** Paint the wallpaper's colour under everything and remember it for the next page. */
function withColor(item: BgImage, img: HTMLImageElement): BgImage {
  const avg = averageColor(img) ?? item.avg;
  if (avg) document.documentElement.style.backgroundColor = avg;
  return avg && avg !== item.avg ? { ...item, avg } : item;
}

function applyRemoteTone(item: BgImage, img: HTMLImageElement): BgImage {
  if (!item.remote || item.tone) return item;
  const tone = toneFromBrightness(sampleBrightness(img));
  if (!tone) return item;
  return { ...item, tone };
}

function syncCredit(item: BgImage | null): void {
  document.querySelectorAll<HTMLAnchorElement | HTMLElement>("[data-bg-credit]").forEach((el) => {
    const title = item?.title ?? "";
    el.hidden = !title;
    el.textContent = title;
    if (el instanceof HTMLAnchorElement) {
      if (item?.link) el.href = item.link;
      else el.removeAttribute("href");
    }
  });
}

function bucketKey(rotate: string | undefined): string {
  const d = new Date();
  if (rotate === "hourly") return `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}-${d.getHours()}`;
  if (rotate === "daily") return `${d.getFullYear()}-${d.getMonth()}-${d.getDate()}`;
  return "s";
}

/** 0 on the first run; later runs are back/forward cache restores (pageshow persisted). */
let runs = 0;

/** Set up the background. Returns the shuffle action for the UI. */
export function initBackground(signal: AbortSignal): (() => void) | null {
  const maybeBoot = window.LGBG;
  const img = document.querySelector<HTMLImageElement>(".lg-bg__img");
  if (!maybeBoot || !img) return null;
  const boot: BgBoot = maybeBoot;
  const html = document.documentElement;
  const restored = runs++ > 0;

  let current = boot.current;
  /** The image being swapped in, so decisions made mid-fade use where we are heading. */
  let target: BgImage | null = null;
  let busy = false;
  let showGen = 0;
  const failed: string[] = [];
  let bucket = bucketKey(boot.config.rotate);
  syncCredit(current);

  const settle = (): void => {
    html.classList.remove("lg-bg-wait");
  };

  const persistLoaded = (item: BgImage): BgImage => {
    const withTone = withColor(item.remote ? applyRemoteTone(item, img) : item, img);
    current = withTone;
    boot.current = withTone;
    boot.save(withTone);
    return withTone;
  };

  /** Swap to item with a fade. Saves it only once it has actually loaded. */
  const show = async (item: BgImage | null): Promise<boolean> => {
    if (!item || signal.aborted) return false;
    const gen = ++showGen;
    target = item;
    const instantBefore = html.classList.contains("lg-bg-instant");
    if (!reducedMotion()) html.classList.remove("lg-bg-instant");
    html.classList.remove("lg-bg-intro");
    const ok = await showBackground(img, item.src, { timeoutMs: 10000, fadeMs: fadeMs() });
    if (signal.aborted || gen !== showGen) return false;
    if (target === item) target = null;
    if (ok) {
      const saved = persistLoaded(applyRemoteTone(item, img));
      syncCredit(saved);
      settle();
      if (reducedMotion()) html.classList.add("lg-bg-instant");
      recheck();
    } else if (!failed.includes(item.src)) {
      failed.push(item.src);
    }
    if (!instantBefore && !reducedMotion()) {
      window.setTimeout(() => html.classList.remove("lg-bg-instant"), 1200);
    }
    return ok;
  };

  /** Try list picks, skipping images that failed, then the fallback image. */
  const showFromList = async (exclude: string[] = []): Promise<boolean> => {
    for (let tries = 0; tries < 4; tries++) {
      const item = boot.pick([...exclude, ...failed]);
      if (!item) break;
      if (await show(item)) return true;
      if (signal.aborted) return false;
    }
    const fallback = boot.config.fallback;
    if (fallback && !failed.includes(fallback) && current?.src !== fallback) {
      return show({ src: fallback, persist: false });
    }
    return false;
  };

  /** The remote link first, then the configured list. */
  const next = async (exclude?: string): Promise<void> => {
    if (busy) return;
    busy = true;
    try {
      if (boot.config.mode === "remote") {
        const remote = await fetchRemote(boot);
        if (remote && remote.src !== exclude && (await show(remote))) return;
      }
      await showFromList(exclude ? [exclude] : []);
    } finally {
      busy = false;
    }
  };

  // Follow the colour scheme and the mobile/desktop breakpoint like tw527e.zip:
  // only swap when the image no longer fits and a better one exists.
  function recheck(): void {
    if (busy || signal.aborted) return;
    const ref = target ?? current;
    if (!ref || boot.suits(ref)) return;
    if (ref.remote) {
      void next(ref.src);
      return;
    }
    const item = boot.pick(failed);
    if (item && item.src !== ref.src) void show(item);
  }

  const onBroken = (): void => {
    if (img.getAttribute("src")) failed.push(img.getAttribute("src") as string);
    img.classList.remove("is-loaded");
    html.classList.remove("lg-bg-instant", "lg-bg-intro");
    settle();
    boot.clear();
    syncCredit(null);
    current = null;
    boot.current = null;
    void (boot.config.mode === "remote" ? next() : showFromList());
  };

  const finishBootPaint = (item: BgImage | null): void => {
    if (!item || item.remote) return;
    const toned = withColor(applyRemoteTone(item, img), img);
    if (toned !== item) persistLoaded(toned);
  };

  if (restored && img.getAttribute("src") && img.complete && img.naturalWidth > 0) {
    // Restored from the back/forward cache: the page may be showing an older choice.
    settle();
    const stored = boot.read();
    if (stored && stored.src !== img.getAttribute("src")) void show(stored);
    else {
      finishBootPaint(current);
      recheck();
    }
  } else if (img.getAttribute("src")) {
    // First image: the boot script already set src (and showed it instantly if it was stored).
    void firstLoad(img).then((ok) => {
      if (signal.aborted) return;
      if (!ok) return onBroken();
      if (!img.classList.contains("is-loaded")) img.classList.add("is-loaded");
      settle();
      html.classList.remove("lg-bg-intro");
      finishBootPaint(current);
      document.dispatchEvent(new CustomEvent(BG_EVENT));
      // Glass copies load the same (cached) image a moment later; keep their fades off until then.
      if (!reducedMotion()) {
        window.setTimeout(() => html.classList.remove("lg-bg-instant"), 1200);
      }
      if (current?.remote) {
        const toned = applyRemoteTone(current, img);
        if (toned.tone) persistLoaded(toned);
      }
      recheck();
    });
  } else {
    void next();
  }

  const themeObserver = new MutationObserver(recheck);
  themeObserver.observe(html, { attributes: true, attributeFilter: ["data-theme"] });
  signal.addEventListener("abort", () => themeObserver.disconnect(), { once: true });
  const scheme = window.matchMedia("(prefers-color-scheme: dark)");
  scheme.addEventListener("change", recheck, { signal });
  boot.media.addEventListener("change", recheck, { signal });

  img.addEventListener(
    "error",
    () => {
      if (signal.aborted) return;
      if (img.classList.contains("is-loaded")) onBroken();
    },
    { signal },
  );

  const bucketTimer = window.setInterval(() => {
    if (signal.aborted) return;
    const rotate = boot.config.rotate;
    if (rotate !== "hourly" && rotate !== "daily") return;
    const nextBucket = bucketKey(rotate);
    if (nextBucket === bucket) return;
    bucket = nextBucket;
    if (busy) return;
    const fresh = boot.read();
    if (fresh) return;
    const picked = boot.pick(failed);
    if (picked) void show(picked);
  }, 60_000);
  signal.addEventListener("abort", () => clearInterval(bucketTimer), { once: true });

  return () => void next((target ?? current)?.src);
}