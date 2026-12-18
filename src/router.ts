/**
 * Same-document navigation between the theme's own pages.
 *
 * A full page load hands the viewport to the browser between the old and the new document,
 * and some Chromium browsers (Vivaldi) paint their own background there for a few frames.
 * Fetching the next page and swapping the page wrapper keeps the wallpaper, the glass and
 * the document alive, so there is nothing in between to flash.
 *
 * Anything this cannot handle safely falls back to a normal navigation.
 */

export interface RouterHooks {
  /** The old page is about to be removed. */
  beforeSwap(page: HTMLElement): void;
  /** The new page is in the document. */
  afterSwap(page: HTMLElement): void;
  /** Resolves when the new page's glass has painted (or a timeout passed). */
  ready(): Promise<void>;
}

const PAGE = "[data-lg-page]";
const SKIP_PATH = /^\/(?:wp-admin|wp-login\.php|wp-json|xmlrpc\.php|wp-content|wp-includes|feed)(?:[/?#]|$)|\/feed\/?$/i;
const FILE_EXT = /\.(?:jpe?g|png|gif|webp|avif|svg|ico|pdf|zip|gz|rar|7z|mp3|mp4|webm|mov|txt|xml|json|csv|docx?|xlsx?|pptx?)$/i;

interface NavState {
  lgRouter: true;
  scrollY: number;
}

let hooks: RouterHooks | null = null;
let inflight: AbortController | null = null;
let homePath = "/";
/** The document URL (without hash) whose page is currently in the DOM. */
let rendered = "";

function pageKey(url: URL | Location): string {
  return url.origin + url.pathname + url.search;
}

function reducedMotion(): boolean {
  return window.matchMedia("(prefers-reduced-motion: reduce)").matches;
}

/** Whether the URL is one of this site's HTML pages that the router may load. */
function routable(url: URL): boolean {
  if (url.origin !== location.origin) return false;
  if (!url.pathname.startsWith(homePath)) return false;
  const path = "/" + url.pathname.slice(homePath.length);
  if (SKIP_PATH.test(path) || FILE_EXT.test(url.pathname)) return false;
  const action = url.searchParams.get("action");
  if (action || url.searchParams.has("preview") || url.searchParams.has("customize_changeset_uuid")) return false;
  if (url.searchParams.has("replytocom")) return false;
  return true;
}

function samePageHash(url: URL): boolean {
  return url.hash !== "" && url.pathname === location.pathname && url.search === location.search;
}

function linkFromEvent(e: MouseEvent): HTMLAnchorElement | null {
  if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return null;
  const target = e.target instanceof Element ? e.target : null;
  const link = target?.closest<HTMLAnchorElement>("a[href]");
  if (!link || link.closest("#wpadminbar, [data-lg-no-router]")) return null;
  if (link.target && link.target !== "_self") return null;
  if (link.hasAttribute("download")) return null;
  const rel = (link.getAttribute("rel") ?? "").split(/\s+/);
  if (rel.includes("external")) return null;
  return link;
}

/** Stylesheets and style blocks the new page needs that this document does not have yet. */
function mergeHead(next: Document): Promise<unknown> {
  const loads: Promise<unknown>[] = [];
  const have = new Set(
    [...document.head.querySelectorAll<HTMLLinkElement | HTMLStyleElement>("link[rel~='stylesheet'], style")].map(
      (el) => el.id || (el instanceof HTMLLinkElement ? el.href : el.textContent),
    ),
  );
  for (const el of next.head.querySelectorAll<HTMLLinkElement | HTMLStyleElement>("link[rel~='stylesheet'], style")) {
    const key = el.id || (el instanceof HTMLLinkElement ? el.href : el.textContent);
    if (have.has(key)) continue;
    const copy = document.importNode(el, true);
    if (copy instanceof HTMLLinkElement) {
      loads.push(
        new Promise((resolve) => {
          copy.addEventListener("load", resolve, { once: true });
          copy.addEventListener("error", resolve, { once: true });
        }),
      );
    }
    document.head.append(copy);
  }
  return Promise.race([Promise.all(loads), new Promise((r) => setTimeout(r, 3000))]);
}

/** Scripts inserted with innerHTML/importNode do not run; recreate them so they do. */
function activateScripts(root: ParentNode): void {
  for (const old of root.querySelectorAll<HTMLScriptElement>("script")) {
    const type = old.type.trim().toLowerCase();
    if (type && !/^(?:text\/javascript|application\/javascript|module)$/.test(type)) continue;
    const s = document.createElement("script");
    for (const { name, value } of old.attributes) s.setAttribute(name, value);
    s.textContent = old.textContent;
    old.replaceWith(s);
  }
}

/** Footer scripts of the new page that are not loaded here yet (e.g. comment-reply on posts). */
function loadMissingScripts(next: Document): void {
  const have = new Set([...document.scripts].map((s) => s.src).filter(Boolean));
  for (const old of next.querySelectorAll<HTMLScriptElement>(`body > script, head > script`)) {
    if (old.closest(PAGE)) continue;
    const type = old.type.trim().toLowerCase();
    if (type && !/^(?:text\/javascript|application\/javascript|module)$/.test(type)) continue;
    if (old.src) {
      if (have.has(old.src)) continue;
      const s = document.createElement("script");
      for (const { name, value } of old.attributes) s.setAttribute(name, value);
      s.async = false;
      document.body.append(s);
    } else if (/-js-extra$/.test(old.id)) {
      // Per-page configuration (wp_localize_script) for scripts already loaded here.
      const s = document.createElement("script");
      s.id = old.id;
      s.textContent = old.textContent;
      document.getElementById(old.id)?.remove();
      document.body.append(s);
    }
  }
}

/** Keep the admin bar's own menus (and their listeners); only refresh page-specific items. */
function syncAdminBar(next: Document): void {
  const nextRoot = next.getElementById("wp-admin-bar-root-default");
  const root = document.getElementById("wp-admin-bar-root-default");
  if (!nextRoot || !root) return;
  const current = new Map([...root.children].map((li) => [li.id, li]));
  let anchor: Element | null = null;
  for (const li of [...nextRoot.children]) {
    const old = li.id ? current.get(li.id) : undefined;
    const fresh = document.importNode(li, true);
    if (old) {
      current.delete(li.id);
      if (!old.classList.contains("menupop") && old.outerHTML !== li.outerHTML) old.replaceWith(fresh);
      anchor = old.isConnected ? old : fresh;
    } else {
      if (anchor) anchor.after(fresh);
      else root.prepend(fresh);
      anchor = fresh;
    }
  }
  for (const stale of current.values()) {
    if (!stale.classList.contains("menupop")) stale.remove();
  }
}

function scrollToTarget(url: URL, scrollY: number | null): void {
  if (scrollY !== null) {
    window.scrollTo({ top: scrollY, behavior: "instant" });
    return;
  }
  const id = url.hash ? decodeURIComponent(url.hash.slice(1)) : "";
  const target = id ? document.getElementById(id) : null;
  if (target) target.scrollIntoView({ behavior: "instant", block: "start" });
  else window.scrollTo({ top: 0, behavior: "instant" });
}

function rememberScroll(): void {
  const state: NavState = { ...(history.state ?? {}), lgRouter: true, scrollY: window.scrollY };
  history.replaceState(state, "");
}

async function navigate(url: URL, mode: "push" | "pop" | "replace", scrollY: number | null = null): Promise<void> {
  if (!hooks) return void location.assign(url.href);
  inflight?.abort();
  const controller = new AbortController();
  inflight = controller;
  document.documentElement.classList.add("lg-navigating");

  let next: Document;
  let finalUrl: URL;
  try {
    const res = await fetch(url.href, {
      credentials: "same-origin",
      headers: { Accept: "text/html" },
      signal: controller.signal,
    });
    finalUrl = new URL(res.url || url.href);
    finalUrl.hash = url.hash;
    if (!(res.headers.get("content-type") ?? "").includes("text/html") || !routable(finalUrl)) {
      throw new Error("not a theme page");
    }
    next = new DOMParser().parseFromString(await res.text(), "text/html");
    if (!next.querySelector(PAGE)) throw new Error("no page wrapper");
    await mergeHead(next);
  } catch (error) {
    if (controller.signal.aborted) return;
    document.documentElement.classList.remove("lg-navigating");
    // Let the browser show whatever it is (a redirect to the login page, a file, an error).
    if (mode === "pop") location.reload();
    else location.assign(url.href);
    void error;
    return;
  }
  if (controller.signal.aborted) return;
  inflight = null;

  if (mode === "push") {
    rememberScroll();
    history.pushState({ lgRouter: true, scrollY: 0 } satisfies NavState, "", finalUrl.href);
  } else if (mode === "replace") {
    history.replaceState({ lgRouter: true, scrollY: 0 } satisfies NavState, "", finalUrl.href);
  }

  const swap = async (): Promise<void> => {
    const oldPage = document.querySelector<HTMLElement>(PAGE);
    const newPage = document.importNode(next.querySelector<HTMLElement>(PAGE)!, true);
    activateScripts(newPage);
    if (oldPage) {
      hooks!.beforeSwap(oldPage);
      oldPage.replaceWith(newPage);
    } else {
      document.body.prepend(newPage);
    }
    document.title = next.title;
    document.body.className = next.body.className;
    const lang = next.documentElement.getAttribute("lang");
    if (lang) document.documentElement.lang = lang;
    syncAdminBar(next);
    loadMissingScripts(next);
    rendered = pageKey(finalUrl);
    scrollToTarget(finalUrl, scrollY);
    hooks!.afterSwap(newPage);
  };

  const vt = !reducedMotion() && typeof document.startViewTransition === "function"
    ? document.startViewTransition(swap)
    : null;
  if (vt) {
    await vt.updateCallbackDone.catch(() => {});
    // Rendering is suppressed inside the update callback, so wait for the glass here instead:
    // hold the old snapshot (paused animation) until the new page's glass has painted.
    const html = document.documentElement;
    html.classList.add("lg-glass-wait");
    await vt.ready.catch(() => {});
    await hooks.ready();
    html.classList.remove("lg-glass-wait");
  } else {
    await swap();
  }
  document.documentElement.classList.remove("lg-navigating");

  const main = document.getElementById("main");
  if (main && !finalUrl.hash) main.focus({ preventScroll: true });
  document.dispatchEvent(new CustomEvent("lg:navigate", { detail: { url: finalUrl.href } }));
}

export function initRouter(h: RouterHooks): void {
  if (hooks || !document.querySelector(PAGE)) return;
  hooks = h;
  rendered = pageKey(location);
  try {
    // The site may live in a subdirectory; the brand link points at its home.
    const home = document.querySelector<HTMLAnchorElement>("a[rel~='home'][href]")?.href ?? "/";
    homePath = new URL(home, location.href).pathname.replace(/[^/]*$/, "") || "/";
  } catch {
    homePath = "/";
  }

  // Our own history entries restore their scroll position after the swap.
  history.scrollRestoration = "manual";
  if (!history.state?.lgRouter) history.replaceState({ ...(history.state ?? {}), lgRouter: true, scrollY: window.scrollY }, "");
  // A full reload or leaving the site should restore scroll the browser's way.
  window.addEventListener("pagehide", () => {
    rememberScroll();
    history.scrollRestoration = "auto";
  });
  window.addEventListener("pageshow", () => {
    history.scrollRestoration = "manual";
  });
  // Back/forward changes the entry before popstate, so record the position as the reader goes.
  let saveTimer = 0;
  window.addEventListener(
    "scroll",
    () => {
      window.clearTimeout(saveTimer);
      saveTimer = window.setTimeout(() => {
        if (!inflight && pageKey(location) === rendered) rememberScroll();
      }, 150);
    },
    { passive: true },
  );

  document.addEventListener("click", (e) => {
    const link = linkFromEvent(e);
    if (!link) return;
    const url = new URL(link.href, location.href);
    if (!routable(url) || samePageHash(url)) return;
    if (url.href === location.href) {
      e.preventDefault();
      window.scrollTo({ top: 0, behavior: reducedMotion() ? "instant" : "smooth" });
      return;
    }
    e.preventDefault();
    void navigate(url, "push");
  });

  // GET forms such as search.
  document.addEventListener("submit", (e) => {
    const form = e.target instanceof HTMLFormElement ? e.target : null;
    if (!form || e.defaultPrevented || form.method.toLowerCase() !== "get") return;
    if (form.target && form.target !== "_self") return;
    if (form.closest("#wpadminbar, [data-lg-no-router]")) return;
    const url = new URL(form.action || location.href, location.href);
    if (!routable(url)) return;
    const submitter = (e as SubmitEvent).submitter;
    const data = new FormData(form, submitter instanceof HTMLElement ? submitter : undefined);
    url.search = new URLSearchParams([...data].filter((p): p is [string, string] => typeof p[1] === "string")).toString();
    e.preventDefault();
    void navigate(url, "push");
  });

  window.addEventListener("popstate", (e) => {
    const state = e.state as NavState | null;
    const url = new URL(location.href);
    // A fragment entry within the page that is already shown: the browser scrolls by itself.
    if (pageKey(url) === rendered) return;
    void navigate(url, "pop", state?.lgRouter ? state.scrollY : null);
  });
}
