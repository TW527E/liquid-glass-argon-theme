import "@tw527e/liquid-glass/style.css";
import "@tw527e/liquid-glass/components.css";
import "./theme.css";
import { createLiquidGlass, type LiquidGlass } from "@tw527e/liquid-glass";
import { initBackground } from "./background";
import { initRouter } from "./router";
import { initFun, launchDrop, type FunConfig } from "./fun";
import {
  initCodeCopy,
  initDialogs,
  initEmoji,
  initCommentCounter,
  initFoldable,
  initLightbox,
  initReadingProgress,
  initSubtitle,
  initToc,
  type FeatureI18n,
  type SubtitleConfig,
} from "./features";

interface ThemeConfig {
  ajaxUrl?: string;
  upvoteNonce?: string;
  cursorMode?: "overlay" | "ipados" | "off";
  defaultTone?: "system" | "false" | "alwayson";
  subtitle?: SubtitleConfig;
  fun?: FunConfig;
  i18n?: FeatureI18n & {
    schemeAuto?: string;
    schemeLight?: string;
    schemeDark?: string;
  };
}

declare global {
  interface Window {
    __liquidGlass?: LiquidGlass;
    LiquidGlassTheme?: ThemeConfig;
  }
}

type ThemeMode = "auto" | "light" | "dark";

const THEME_STORAGE_KEY = "lg-theme";
const LITE_STORAGE_KEY = "lg-lite";
const THEME_CYCLE: readonly ThemeMode[] = ["auto", "light", "dark"];

let listeners: AbortController | null = null;

function readSavedTheme(): ThemeMode {
  try {
    const v = localStorage.getItem(THEME_STORAGE_KEY);
    if (v === "light" || v === "dark") return v;
  } catch {
    // ignore storage failures (private browsing)
  }
  return "auto";
}

function applyThemeMode(mode: ThemeMode, cfg: ThemeConfig): void {
  const defaultTone = cfg.defaultTone;
  const html = document.documentElement;
  if (mode === "light" || mode === "dark") {
    html.dataset.theme = mode;
    try {
      localStorage.setItem(THEME_STORAGE_KEY, mode);
    } catch {
      // ignore
    }
  } else {
    try {
      localStorage.removeItem(THEME_STORAGE_KEY);
    } catch {
      // ignore
    }
    if (defaultTone === "alwayson") {
      html.dataset.theme = "dark";
    } else if (defaultTone === "false") {
      html.dataset.theme = "light";
    } else {
      delete html.dataset.theme;
    }
  }

  document.querySelectorAll<HTMLButtonElement>("[data-theme-toggle]").forEach((btn) => {
    btn.dataset.themeMode = mode;
    const t = cfg.i18n ?? {};
    const label =
      mode === "auto"
        ? (t.schemeAuto ?? "Color scheme: Auto")
        : mode === "light"
          ? (t.schemeLight ?? "Color scheme: Light")
          : (t.schemeDark ?? "Color scheme: Dark");
    btn.setAttribute("aria-label", label);
  });
}

function readSavedLite(): boolean {
  try {
    return localStorage.getItem(LITE_STORAGE_KEY) === "1";
  } catch {
    return false;
  }
}

function syncLiteButtons(lite: boolean): void {
  document.querySelectorAll<HTMLButtonElement>("[data-lite-toggle]").forEach((btn) => {
    btn.setAttribute("aria-pressed", lite ? "true" : "false");
    btn.classList.toggle("is-active", lite);
  });
}

// The toolbar stays put in background view (its image button turns into "return"), so only
// the rest of the header is hidden with the page.
const BG_HIDDEN_REGIONS =
  ".lg-brand, .lg-nav, .lg-toolbar [data-search-focus], .lg-toolbar [data-drawer-open], .lg-hero, .lg-shell, .lg-footer, .lg-reading-progress";
let bgViewTrigger: HTMLElement | null = null;

function setBgView(active: boolean, trigger?: HTMLElement): void {
  const html = document.documentElement;
  const wasActive = html.classList.contains("is-bg-view");
  html.classList.toggle("is-bg-view", active);
  // Hidden page chrome must not stay in the tab order or the accessibility tree.
  document.querySelectorAll<HTMLElement>(BG_HIDDEN_REGIONS).forEach((el) => {
    el.inert = active;
  });
  document.querySelectorAll<HTMLButtonElement>("[data-bg-view]").forEach((btn) => {
    btn.setAttribute("aria-pressed", active ? "true" : "false");
    btn.classList.toggle("is-active", active);
    const label = active ? btn.dataset.labelOn : btn.dataset.labelOff;
    if (label) {
      btn.setAttribute("aria-label", label);
      btn.title = label;
    }
  });
  document.querySelectorAll<HTMLElement>("[data-bg-tools]").forEach((el) => {
    el.hidden = !active;
  });
  if (active && !wasActive) {
    bgViewTrigger = trigger ?? (document.activeElement as HTMLElement | null);
    // Keep focus on the toggle itself: it stays in place and now returns to the page.
    if (!trigger) document.querySelector<HTMLElement>(".lg-toolbar [data-bg-view]")?.focus();
  } else if (!active && wasActive) {
    bgViewTrigger?.focus({ preventScroll: true });
    bgViewTrigger = null;
  }
}

let liveRegion: HTMLElement | null = null;

/** Polite screen-reader announcement shared by the page features. */
export function announce(text: string): void {
  if (!liveRegion || !liveRegion.isConnected) {
    liveRegion = document.createElement("div");
    liveRegion.className = "lg-sr-only";
    liveRegion.setAttribute("aria-live", "polite");
    liveRegion.setAttribute("role", "status");
    document.body.append(liveRegion);
  }
  liveRegion.textContent = "";
  window.setTimeout(() => {
    if (liveRegion) liveRegion.textContent = text;
  }, 60);
}

let pageListeners: AbortController | null = null;
let currentTheme: ThemeMode = "auto";
let isLite = false;
let shuffleBackground: (() => void) | null = null;

function syncFxMotion(lite: boolean): void {
  const coarse = window.matchMedia("(pointer: coarse)").matches;
  document.documentElement.classList.toggle("lg-fx-motion", coarse && !lite);
}

/** Once per document: the glass instance, the wallpaper, and listeners that outlive a page swap. */
function initTheme(): void {
  teardownTheme();

  const cfg = window.LiquidGlassTheme ?? {};
  const controller = new AbortController();
  const { signal } = controller;
  listeners = controller;

  currentTheme = readSavedTheme();
  applyThemeMode(currentTheme, cfg);

  try {
    const conn = (navigator as Navigator & { connection?: { saveData?: boolean } }).connection;
    if (conn?.saveData) document.documentElement.classList.add("lg-save-data");
  } catch {
    // ignore
  }

  const bgRoot = document.querySelector<HTMLElement>(".lg-bg");
  const maps = bgRoot?.dataset.maps || undefined;

  const cursorMode = cfg.cursorMode ?? "overlay";
  const cursorOption =
    cursorMode === "off"
      ? false
      : {
          hideNative: cursorMode === "ipados",
          ignore: "[data-lg-cursor='off'], #wpadminbar, #wpadminbar *",
        };

  const glass = createLiquidGlass({
    background: bgRoot ?? undefined,
    maps,
    cursor: cursorOption,
  });
  window.__liquidGlass = glass;

  shuffleBackground = initBackground(signal);

  isLite = readSavedLite();
  if (isLite) glass.setLite(true);

  document.addEventListener(
    "keydown",
    (e) => {
      if (e.key === "Escape" && document.documentElement.classList.contains("is-bg-view")) {
        setBgView(false);
      }
    },
    { signal },
  );

  initPage();
}

/** Everything bound to the page's own elements; run again after a same-document navigation. */
function initPage(): void {
  pageListeners?.abort();
  const controller = new AbortController();
  const { signal } = controller;
  pageListeners = controller;

  const cfg = window.LiquidGlassTheme ?? {};
  const glass = window.__liquidGlass;
  if (!glass) return;
  applyThemeMode(currentTheme, cfg);

  const heroInner = document.querySelector<HTMLElement>(".lg-hero__inner");
  if (heroInner && !heroInner.classList.contains("lg-glass")) {
    heroInner.classList.add("lg-glass", "lg-glass--clear");
    heroInner.setAttribute("data-refract", "");
    glass.refresh();
  }

  document.querySelectorAll<HTMLButtonElement>("[data-bg-shuffle]").forEach((btn) => {
    btn.hidden = !shuffleBackground;
    btn.addEventListener("click", () => shuffleBackground?.(), { signal });
  });

  syncLiteButtons(isLite);
  syncFxMotion(isLite);

  // Theme Auto / Light / Dark cycler
  document.querySelectorAll<HTMLButtonElement>("[data-theme-toggle]").forEach((btn) => {
    btn.addEventListener(
      "click",
      () => {
        const nextIdx = (THEME_CYCLE.indexOf(currentTheme) + 1) % THEME_CYCLE.length;
        currentTheme = THEME_CYCLE[nextIdx];
        applyThemeMode(currentTheme, cfg);
        if (cfg.fun?.theme) btn.classList.add("has-orbit");
        glass.refresh();
      },
      { signal },
    );
  });

  // Lite mode toggle
  document.querySelectorAll<HTMLButtonElement>("[data-lite-toggle]").forEach((btn) => {
    btn.addEventListener(
      "click",
      () => {
        isLite = !isLite;
        glass.setLite(isLite);
        syncLiteButtons(isLite);
        syncFxMotion(isLite);
        try {
          if (isLite) localStorage.setItem(LITE_STORAGE_KEY, "1");
          else localStorage.removeItem(LITE_STORAGE_KEY);
        } catch {
          // ignore
        }
      },
      { signal },
    );
  });

  // Focus search input smoothly
  document.querySelectorAll<HTMLButtonElement>("[data-search-focus]").forEach((btn) => {
    btn.addEventListener(
      "click",
      () => {
        const input = document.querySelector<HTMLInputElement>(".lg-search-form__input");
        if (!input) return;
        const reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        input.scrollIntoView({ behavior: reduced ? "auto" : "smooth", block: "center" });
        input.focus({ preventScroll: true });
      },
      { signal },
    );
  });

  // View background mode
  document.querySelectorAll<HTMLButtonElement>("[data-bg-view]").forEach((btn) => {
    btn.addEventListener(
      "click",
      () => {
        setBgView(!document.documentElement.classList.contains("is-bg-view"), btn);
      },
      { signal },
    );
  });

  // Back to top
  document.querySelectorAll<HTMLButtonElement>("[data-back-to-top]").forEach((btn) => {
    btn.addEventListener(
      "click",
      () => {
        const reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
        if (cfg.fun?.launch) launchDrop(btn);
        window.scrollTo({ top: 0, behavior: reduced ? "auto" : "smooth" });
      },
      { signal },
    );
  });

  // Page features
  const i18n = cfg.i18n ?? {};
  initDialogs(signal, i18n, () => glass.refresh());
  initLightbox(signal, i18n);
  initCodeCopy(signal, i18n);
  initToc(signal, i18n);
  initReadingProgress(signal, cfg.fun?.reading);
  initFoldable(signal, i18n);
  initEmoji(signal);
  initCommentCounter(signal);
  initSubtitle(signal, cfg.subtitle);
  if (cfg.fun) initFun(cfg.fun, signal);

  // Shuoshuo AJAX upvote (one vote per post per browser)
  const voted = readVoted();
  const labelUpvote = (btn: HTMLButtonElement, count: number): void => {
    const tpl = btn.dataset.labelTemplate;
    if (tpl) btn.setAttribute("aria-label", tpl.replace("%d", String(count)));
  };
  document.querySelectorAll<HTMLButtonElement>("[data-upvote-post]").forEach((btn) => {
    btn.setAttribute("aria-pressed", "false");
    if (btn.dataset.upvotePost && voted.has(btn.dataset.upvotePost)) {
      btn.classList.add("is-upvoted");
      btn.setAttribute("aria-pressed", "true");
    }
    btn.addEventListener(
      "click",
      async () => {
        const postId = btn.dataset.upvotePost;
        if (!postId || !cfg.ajaxUrl || !cfg.upvoteNonce || btn.classList.contains("is-upvoted")) return;
        btn.disabled = true;
        try {
          const body = new URLSearchParams({
            action: "lg_upvote_shuoshuo",
            nonce: cfg.upvoteNonce,
            post_id: postId,
          });
          const res = await fetch(cfg.ajaxUrl, {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
            body,
          });
          const json = res.ok
            ? ((await res.json()) as { success?: boolean; data?: { count?: number } })
            : null;
          if (json?.success && typeof json.data?.count === "number") {
            const countEl = btn.querySelector<HTMLElement>(".lg-upvote-btn__count");
            if (countEl) countEl.textContent = String(json.data.count);
            btn.classList.remove("is-error");
            btn.classList.add("is-upvoted");
            btn.setAttribute("aria-pressed", "true");
            labelUpvote(btn, json.data.count);
            announce(btn.getAttribute("aria-label") ?? String(json.data.count));
            voted.add(postId);
            saveVoted(voted);
          } else {
            throw new Error("upvote failed");
          }
        } catch {
          btn.classList.add("is-error");
          announce(btn.dataset.errorText ?? "Could not record your like. Please try again.");
          window.setTimeout(() => btn.classList.remove("is-error"), 2400);
        } finally {
          btn.disabled = false;
        }
      },
      { signal },
    );
  });
}

const VOTED_STORAGE_KEY = "lg-upvoted";

function readVoted(): Set<string> {
  try {
    const raw = JSON.parse(localStorage.getItem(VOTED_STORAGE_KEY) ?? "[]") as unknown;
    return new Set(Array.isArray(raw) ? raw.map(String) : []);
  } catch {
    return new Set();
  }
}

function saveVoted(set: Set<string>): void {
  try {
    localStorage.setItem(VOTED_STORAGE_KEY, JSON.stringify([...set].slice(-500)));
  } catch {
    // ignore
  }
}

/** Before a same-document navigation replaces the page. */
function teardownPage(): void {
  setBgView(false);
  pageListeners?.abort();
  pageListeners = null;
}

function teardownTheme(): void {
  teardownPage();
  listeners?.abort();
  listeners = null;
  window.__liquidGlass?.destroy();
  window.__liquidGlass = undefined;
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", initTheme, { once: true });
} else {
  initTheme();
}

const GLASS_SELECTOR = ".lg-glass, [data-lg-refract], [data-refract]";

function glassIn(root: HTMLElement): HTMLElement[] {
  return [root, ...root.querySelectorAll<HTMLElement>(GLASS_SELECTOR)].filter((el) => el.matches(GLASS_SELECTOR));
}

/** Visible composite glass has its displacement map and wallpaper copies ready. */
function glassReady(): boolean {
  for (const layer of document.querySelectorAll<HTMLElement>(".lg-refract--composite")) {
    const card = layer.parentElement;
    if (!card) continue;
    const rect = card.getBoundingClientRect();
    if (!rect.height || rect.top >= innerHeight || rect.bottom <= 0) continue;
    if (!card.hasAttribute("data-refract-ready")) return false;
    for (const img of layer.querySelectorAll("img")) {
      if (!img.complete || !img.naturalWidth) return false;
    }
  }
  return true;
}

initRouter({
  beforeSwap(page) {
    teardownPage();
    const glass = window.__liquidGlass;
    if (glass) for (const el of glassIn(page)) glass.remove(el);
  },
  afterSwap(page) {
    const glass = window.__liquidGlass;
    if (!glass) return;
    for (const el of glassIn(page)) glass.add(el);
    initPage();
    glass.refresh();
  },
  ready() {
    const deadline = performance.now() + 650;
    return new Promise((resolve) => {
      const check = (): void => {
        if (performance.now() >= deadline || glassReady()) resolve();
        else requestAnimationFrame(check);
      };
      requestAnimationFrame(check);
    });
  },
});

window.addEventListener("pagehide", teardownTheme);
// Restored from the back/forward cache: listeners were aborted on pagehide, so bind everything again.
// Feature inits are idempotent: generated controls use delegated listeners and the TOC keeps its anchor.
window.addEventListener("pageshow", (e) => {
  if (e.persisted) initTheme();
});
