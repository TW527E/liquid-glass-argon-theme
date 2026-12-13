/*
 * Page-level interactive features driven by data-* hooks in the PHP templates.
 * Every init function takes an AbortSignal so the whole set can be torn down on pagehide.
 */

export interface SubtitleConfig {
  mode?: "static" | "custom" | "shuoshuo" | "hitokoto" | "api";
  initial?: string;
  quotes?: string[];
  apiUrl?: string;
  typewriter?: boolean;
}

export interface FeatureI18n {
  copy?: string;
  copied?: string;
  expand?: string;
  collapse?: string;
  close?: string;
}

export const reducedMotion = (): boolean => window.matchMedia("(prefers-reduced-motion: reduce)").matches;

function on<K extends keyof HTMLElementEventMap>(
  el: EventTarget,
  type: K | string,
  fn: (e: Event) => void,
  signal: AbortSignal,
  opts: AddEventListenerOptions = {},
): void {
  el.addEventListener(type, fn, { ...opts, signal });
}

async function copyText(text: string): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(text);
    return true;
  } catch {
    const ta = document.createElement("textarea");
    ta.value = text;
    ta.setAttribute("readonly", "");
    ta.style.cssText = "position:fixed;top:-1000px;opacity:0";
    document.body.append(ta);
    ta.select();
    let ok = false;
    try {
      ok = document.execCommand("copy");
    } catch {
      ok = false;
    }
    ta.remove();
    return ok;
  }
}

export function bubble(host: HTMLElement, text: string): void {
  host.querySelector(":scope > .lg-bubble")?.remove();
  const note = document.createElement("span");
  note.className = "lg-bubble";
  note.setAttribute("role", "status");
  host.append(note);
  note.textContent = text;
  if (note.getBoundingClientRect().top < 0) note.classList.add("is-below");
  window.setTimeout(() => note.remove(), 2400);
}

function flashLabel(el: HTMLElement, text: string, restore: string, ms = 1600): void {
  const message = window.LiquidGlassTheme?.fun?.copy;
  const host = el.closest<HTMLElement>(".lg-code, [data-share-copy]");
  if (message && host) {
    bubble(host, message);
    return;
  }
  el.textContent = text;
  window.setTimeout(() => {
    el.textContent = restore;
  }, ms);
}

/* ---------- Share menu, nav drawer and lightbox ---------- */

function openDialog(dialog: HTMLDialogElement | null, onOpen?: () => void): void {
  if (!dialog || dialog.open) return;
  dialog.showModal();
  dialog.classList.add("is-open");
  onOpen?.();
}

function closeDialog(dialog: HTMLDialogElement | null): void {
  if (!dialog || !dialog.open) return;
  dialog.classList.remove("is-open");
  if (reducedMotion()) {
    dialog.close();
    return;
  }
  window.setTimeout(() => dialog.close(), 180);
}

/** Close a modal dialog when its backdrop (the dialog element box itself) is clicked. */
function bindBackdropClose(dialog: HTMLDialogElement, signal: AbortSignal): void {
  on(
    dialog,
    "click",
    (e) => {
      if (e.target === dialog) closeDialog(dialog);
    },
    signal,
  );
  on(
    dialog,
    "cancel",
    (e) => {
      e.preventDefault();
      closeDialog(dialog);
    },
    signal,
  );
}

function initShare(menu: HTMLElement, signal: AbortSignal, i18n: FeatureI18n, refresh: () => void): void {
  const url = menu.dataset.shareUrl || location.href;
  const title = menu.dataset.shareTitle || document.title;
  const popover = typeof menu.showPopover === "function";
  const support = menu.querySelector<HTMLElement>("#lg-share-support");
  const expand = menu.querySelector<HTMLElement>('[aria-controls="lg-share-support"]');
  const rows = () => [...menu.querySelectorAll<HTMLElement>('[role="menuitem"]')].filter(row => !row.closest("[hidden]"));
  let trigger: HTMLElement | null = null;

  function place() {
    if (!trigger) return;
    const r = trigger.getBoundingClientRect();
    const below = innerHeight - r.bottom;
    if (r.bottom < 0 || r.top > innerHeight) return close();
    const above = r.top > below;
    menu.classList.toggle("is-above", above);
    menu.style.setProperty("--room", `${Math.max(r.top, below) - 20}px`);
    // Also keep the last coordinates for the exit transition after the anchor is released.
    menu.style.setProperty("--x", `${r.left + r.width / 2}px`);
    menu.style.setProperty("--edge", `${above ? innerHeight - r.top : r.bottom}px`);
  }

  function reset() {
    if (!trigger) return;
    trigger.setAttribute("aria-expanded", "false");
    menu.classList.remove("is-open");
    if (!signal.aborted && !reducedMotion()) menu.classList.add("is-closing");
    if (menu.contains(document.activeElement) || document.activeElement === document.body) {
      trigger.focus({ preventScroll: true });
    }
    menu.inert = true;
    trigger = null;
  }

  function close() {
    if (!trigger) return;
    if (popover && menu.matches(":popover-open")) menu.hidePopover();
    reset();
  }

  function open(btn: HTMLElement, last = false) {
    if (trigger) close();
    trigger = btn;
    btn.setAttribute("aria-expanded", "true");
    if (support) support.hidden = true;
    expand?.setAttribute("aria-expanded", "false");
    menu.querySelector(".lg-bubble")?.remove();
    menu.classList.remove("is-closing");
    menu.classList.add("is-open");
    menu.inert = false;
    place();
    if (!trigger) return;
    if (popover) menu.showPopover({ source: btn });
    menu.scrollTop = last ? menu.scrollHeight : 0;
    rows().at(last ? -1 : 0)?.focus({ preventScroll: true });
    refresh();
  }

  document.querySelectorAll<HTMLElement>("[data-share-open]").forEach(btn => {
    on(btn, "click", e => {
      e.preventDefault();
      if (trigger === btn) close();
      else open(btn);
    }, signal);
    on(btn, "keydown", e => {
      const { key } = e as KeyboardEvent;
      if (key !== "ArrowUp" && key !== "ArrowDown") return;
      e.preventDefault();
      open(btn, key === "ArrowUp");
    }, signal);
  });
  // On touch, Firefox dispatches mousedown after light dismissal and can clear focus again.
  on(menu, "toggle", e => {
    if ((e as ToggleEvent).newState === "closed") reset();
  }, signal);
  on(menu, "animationend", e => {
    if ((e as AnimationEvent).animationName === "lg-share-out") menu.classList.remove("is-closing");
  }, signal);
  if (!popover) {
    menu.removeAttribute("popover");
    on(document, "click", e => {
      if (trigger && !e.composedPath().includes(trigger) && !e.composedPath().includes(menu)) close();
    }, signal);
  }
  on(window, "resize", place, signal);
  on(window, "scroll", place, signal, { passive: true });
  signal.addEventListener("abort", close, { once: true });
  on(menu, "keydown", e => {
    const { key } = e as KeyboardEvent;
    if (key === "Tab" || key === "Escape") return close();
    const items = rows();
    const index = items.indexOf(document.activeElement as HTMLElement);
    if (key === " " && items[index] instanceof HTMLAnchorElement) {
      e.preventDefault();
      items[index].click();
    }
    if (!["ArrowDown", "ArrowUp", "Home", "End"].includes(key)) return;
    e.preventDefault();
    const next = key === "Home" ? 0 : key === "End" ? -1 : (index + (key === "ArrowDown" ? 1 : -1)) % items.length;
    items.at(next)?.focus();
  }, signal);
  menu.querySelectorAll("a").forEach(link => on(link, "click", close, signal));

  if (support && expand) {
    on(expand, "click", () => {
      support.hidden = !support.hidden;
      expand.setAttribute("aria-expanded", String(!support.hidden));
      if (!support.hidden) menu.scrollTop = expand.offsetTop - 6;
      refresh();
    }, signal);
  }
  const copy = menu.querySelector<HTMLElement>("[data-share-copy]");
  const label = menu.querySelector<HTMLElement>("[data-share-copy-label]");
  if (copy && label) {
    const original = label.textContent ?? "";
    on(copy, "click", async () => {
      if (await copyText(url)) flashLabel(label, i18n.copied ?? "Copied", original);
    }, signal);
  }
  const native = menu.querySelector<HTMLElement>("[data-share-native]");
  if (native && typeof navigator.share === "function") {
    native.hidden = false;
    on(native, "click", () => {
      navigator.share({ title, url }).catch(() => {});
      close();
    }, signal);
  }
}

export function initDialogs(signal: AbortSignal, i18n: FeatureI18n, refresh: () => void): void {
  const share = document.getElementById("lg-share");
  if (share) initShare(share, signal, i18n, refresh);
  const drawer = document.getElementById("lg-nav-drawer") as HTMLDialogElement | null;
  if (drawer) {
    bindBackdropClose(drawer, signal);
    document.querySelectorAll<HTMLElement>("[data-drawer-open]").forEach((btn) => {
      on(btn, "click", () => openDialog(drawer, refresh), signal);
    });
    drawer.querySelectorAll<HTMLElement>("[data-drawer-close]").forEach((btn) => {
      on(btn, "click", () => closeDialog(drawer), signal);
    });
    // Close when the viewport grows past the mobile breakpoint.
    const mq = window.matchMedia("(min-width: 960px)");
    on(mq, "change", () => mq.matches && closeDialog(drawer), signal);
  }
}

/* ---------- Image lightbox ---------- */

const IMAGE_HREF = /\.(avif|webp|png|jpe?g|gif|bmp|svg)(\?.*)?$/i;
const LIGHTBOX_SKIP = ".lg-sc-friend, .lg-sc-github, .wp-smiley, .emoji, .lg-post-card__cover-link";

/** The lightbox trigger for a prose image: its image link if any, otherwise the image itself. */
function lightboxTarget(img: HTMLImageElement): HTMLElement | null {
  if (img.closest(LIGHTBOX_SKIP)) return null;
  const link = img.closest("a");
  if (link) return IMAGE_HREF.test(link.getAttribute("href") ?? "") ? link : null;
  return img;
}

export function initLightbox(signal: AbortSignal, i18n: FeatureI18n & { viewImage?: string } = {}): void {
  document.querySelectorAll<HTMLElement>(
    ".lg-shuoshuo-card img, .lg-hero img, .home .lg-article__cover, .home .lg-prose img",
  ).forEach((image) => {
    if (image.closest(`${LIGHTBOX_SKIP}, .lg-refract, [data-lg-cursor]`)) return;
    image.dataset.lgCursor = image.classList.contains("lg-shuoshuo-card__avatar") ? "highlight" : "lift";
  });

  const box = document.getElementById("lg-lightbox") as HTMLDialogElement | null;
  if (!box) return;
  const img = box.querySelector<HTMLImageElement>("[data-lightbox-img]");
  const caption = box.querySelector<HTMLElement>("[data-lightbox-caption]");
  if (!img || !caption) return;

  let returnFocus: HTMLElement | null = null;

  bindBackdropClose(box, signal);
  box.querySelectorAll<HTMLElement>("[data-lightbox-close]").forEach((btn) => {
    on(btn, "click", () => closeDialog(box), signal);
  });
  on(
    box.querySelector(".lg-lightbox__figure") ?? box,
    "click",
    (e) => {
      if (e.target !== img) closeDialog(box);
    },
    signal,
  );
  on(
    box,
    "close",
    () => {
      img.removeAttribute("src");
      returnFocus?.focus({ preventScroll: true });
      returnFocus = null;
    },
    signal,
  );

  // Bare images get keyboard access; linked images are already focusable through their link.
  document.querySelectorAll<HTMLImageElement>(".lg-prose img").forEach((el) => {
    if (lightboxTarget(el) !== el) return;
    el.tabIndex = 0;
    el.setAttribute("role", "button");
    const name = el.alt.trim();
    el.setAttribute("aria-label", name ? `${i18n.viewImage ?? "View image"}: ${name}` : (i18n.viewImage ?? "View image"));
  });

  const open = (el: HTMLImageElement, trigger: HTMLElement): void => {
    const link = trigger instanceof HTMLAnchorElement ? trigger : null;
    const full = link?.href || el.currentSrc || el.src;
    const figcap = el.closest("figure")?.querySelector("figcaption")?.textContent?.trim();
    const text = figcap || el.alt.trim();
    img.src = full;
    img.alt = el.alt;
    caption.textContent = text;
    caption.hidden = text === "";
    returnFocus = trigger;
    openDialog(box);
  };

  const resolve = (target: EventTarget | null): [HTMLImageElement, HTMLElement] | null => {
    const t = target as Element | null;
    const el =
      t?.closest?.<HTMLImageElement>(".lg-prose img") ??
      t?.closest?.(".lg-prose a")?.querySelector<HTMLImageElement>("img") ??
      null;
    if (!el) return null;
    if (el.naturalWidth > 0 && el.naturalWidth < 48) return null;
    const trigger = lightboxTarget(el);
    return trigger ? [el, trigger] : null;
  };

  on(
    document,
    "click",
    (e) => {
      const hit = resolve(e.target);
      if (!hit) return;
      e.preventDefault();
      open(...hit);
    },
    signal,
  );

  on(
    document,
    "keydown",
    (e) => {
      const ke = e as KeyboardEvent;
      if (ke.key !== "Enter" && ke.key !== " ") return;
      const t = ke.target as Element | null;
      if (!(t instanceof HTMLImageElement) || t.getAttribute("role") !== "button") return;
      const hit = resolve(t);
      if (!hit) return;
      e.preventDefault();
      open(...hit);
    },
    signal,
  );
}

/* ---------- Prose: code copy buttons ---------- */

export function initCodeCopy(signal: AbortSignal, i18n: FeatureI18n): void {
  const copyLabel = i18n.copy ?? "Copy";
  const copiedLabel = i18n.copied ?? "Copied";

  // Generated once per document; survives a back/forward-cache restore untouched.
  document.querySelectorAll<HTMLPreElement>(".lg-prose pre").forEach((pre) => {
    if (pre.parentElement?.classList.contains("lg-code")) return;
    const wrap = document.createElement("div");
    wrap.className = "lg-code";
    pre.replaceWith(wrap);
    wrap.append(pre);

    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "lg-code__copy";
    btn.textContent = copyLabel;
    btn.dataset.lgCursor = "highlight";
    wrap.append(btn);
  });

  // Delegated, so a fresh init after bfcache restore rebinds every existing button.
  on(
    document,
    "click",
    async (e) => {
      const btn = (e.target as Element | null)?.closest?.<HTMLButtonElement>(".lg-code__copy");
      const pre = btn?.parentElement?.querySelector("pre");
      if (!btn || !pre) return;
      const text = (pre.querySelector("code") ?? pre).textContent ?? "";
      if (await copyText(text.replace(/\n$/, ""))) {
        btn.classList.add("is-done");
        flashLabel(btn, copiedLabel, copyLabel);
        window.setTimeout(() => btn.classList.remove("is-done"), 1600);
      }
    },
    signal,
  );
}

/* ---------- Table of contents with scroll-spy ---------- */

function slugify(text: string): string {
  const s = text
    .trim()
    .toLowerCase()
    .replace(/[\s　]+/g, "-")
    .replace(/[^\p{L}\p{N}_-]+/gu, "")
    .replace(/-+/g, "-")
    .replace(/^-|-$/g, "");
  return s || "section";
}

export function initToc(signal: AbortSignal, i18n: FeatureI18n & { tocToggle?: string } = {}): void {
  const toc = document.querySelector<HTMLElement>("[data-lg-toc]");
  const list = toc?.querySelector<HTMLOListElement>("[data-lg-toc-list]");
  const prose = document.querySelector<HTMLElement>("[data-lg-prose]");
  if (!toc || !list || !prose) return;

  const headings = Array.from(prose.querySelectorAll<HTMLHeadingElement>("h2, h3")).filter(
    (h) => (h.textContent ?? "").trim() !== "",
  );
  if (headings.length < 2) {
    toc.hidden = true;
    return;
  }

  const used = new Set<string>();
  const links = new Map<Element, HTMLAnchorElement>();
  list.replaceChildren();
  if (!list.id) list.id = "lg-toc-list";

  headings.forEach((h) => {
    if (!h.id) {
      const base = slugify(h.textContent ?? "");
      let id = base;
      let n = 2;
      while (used.has(id) || document.getElementById(id)) id = `${base}-${n++}`;
      h.id = id;
    }
    used.add(h.id);

    const li = document.createElement("li");
    li.className = `lg-toc__item lg-toc__item--${h.tagName.toLowerCase()}`;
    const a = document.createElement("a");
    a.className = "lg-toc__link";
    a.href = `#${encodeURIComponent(h.id)}`;
    a.textContent = (h.textContent ?? "").trim();
    a.dataset.lgCursor = "highlight";
    a.dataset.lgCursorMagnet = "0";
    li.append(a);
    list.append(li);
    links.set(h, a);
  });
  toc.hidden = false;

  // Phone layout: the TOC sits above the article as a collapsible outline.
  let toggle = toc.querySelector<HTMLButtonElement>(".lg-toc__toggle");
  if (!toggle) {
    toggle = document.createElement("button");
    toggle.type = "button";
    toggle.className = "lg-toc__toggle";
    toggle.setAttribute("aria-controls", list.id);
    toggle.dataset.lgCursor = "highlight";
    const head = toc.querySelector(".lg-toc__head");
    if (head) {
      head.append(toggle);
      const title = head.querySelector(".lg-sidebar-nav__title");
      if (title) toggle.setAttribute("aria-label", `${title.textContent?.trim() ?? ""} ${i18n.tocToggle ?? ""}`.trim());
    }
  }
  const setExpanded = (open: boolean): void => {
    toc.classList.toggle("is-expanded", open);
    toggle?.setAttribute("aria-expanded", open ? "true" : "false");
    requestAnimationFrame(() => window.__liquidGlass?.refresh());
  };
  setExpanded(false);
  if (toggle) on(toggle, "click", () => setExpanded(!toc.classList.contains("is-expanded")), signal);
  on(
    list,
    "click",
    (e) => {
      if ((e.target as Element).closest("a") && toc.closest("[data-lg-toc-slot]")) setExpanded(false);
    },
    signal,
  );

  placeToc(toc, signal);

  let active: HTMLAnchorElement | null = null;
  const setActive = (a: HTMLAnchorElement | null): void => {
    if (a === active) return;
    active?.classList.remove("is-active");
    active?.removeAttribute("aria-current");
    active = a;
    if (!a) return;
    a.classList.add("is-active");
    a.setAttribute("aria-current", "location");
    // Keep the active entry visible inside a scrollable TOC without moving the page.
    if (list.clientHeight > 0) {
      const top = a.offsetTop - list.clientHeight / 2;
      list.scrollTo({ top, behavior: reducedMotion() ? "auto" : "smooth" });
    }
  };

  const update = (): void => {
    const line = window.innerHeight * 0.28;
    let current: Element | null = null;
    for (const h of headings) {
      if (h.getBoundingClientRect().top - line <= 0) current = h;
      else break;
    }
    setActive(links.get(current ?? headings[0]) ?? null);
  };

  let ticking = false;
  on(
    window,
    "scroll",
    () => {
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(() => {
        ticking = false;
        update();
      });
    },
    signal,
    { passive: true },
  );
  update();
}

// Module state survives a back/forward-cache restore, so the sidebar home of the TOC is never lost.
let tocHome: Comment | null = null;
const MOBILE_MQ = "(max-width: 959px)";

/**
 * Three homes for one TOC element: the right rail when the reading layout shows it,
 * the sidebar on mid-size screens, and a collapsible slot above the article on phones.
 */
function placeToc(toc: HTMLElement, signal: AbortSignal): void {
  const rail = document.querySelector<HTMLElement>("[data-lg-toc-rail]");
  const slot = document.querySelector<HTMLElement>("[data-lg-toc-slot]");
  const reading = rail?.closest<HTMLElement>(".lg-reading");

  if (!tocHome) {
    tocHome = document.createComment("lg-toc-home");
    toc.before(tocHome);
  }
  reading?.classList.add("has-rail");
  const mq = window.matchMedia(MOBILE_MQ);

  // Re-measure glass layers once the moved card has been laid out in its new place.
  const refreshGlass = (): void => {
    requestAnimationFrame(() => requestAnimationFrame(() => window.__liquidGlass?.refresh()));
  };
  const move = (parent: HTMLElement | null): void => {
    if (!parent || toc.parentElement === parent) return;
    parent.append(toc);
    refreshGlass();
  };

  const place = (): void => {
    if (mq.matches && slot) {
      move(slot);
    } else if (rail && getComputedStyle(rail).display !== "none") {
      move(rail);
    } else if (tocHome?.parentNode && toc.previousSibling !== tocHome) {
      tocHome.after(toc);
      toc.classList.remove("is-expanded");
      refreshGlass();
    }
  };

  if (reading) {
    const ro = new ResizeObserver(place);
    ro.observe(reading);
    signal.addEventListener("abort", () => ro.disconnect(), { once: true });
  }
  on(mq, "change", place, signal);
  place();
}

/* ---------- Reading progress line ---------- */

export function initReadingProgress(signal: AbortSignal, message?: string): void {
  const bar = document.querySelector<HTMLElement>("[data-reading-progress]");
  if (!bar) return;
  const target = document.querySelector<HTMLElement>(".lg-article") ?? document.documentElement;
  const track = bar.parentElement!;
  const buddy = message && target !== document.documentElement ? document.createElement("span") : null;
  if (buddy) {
    buddy.className = "lg-drop lg-reader";
    track.append(buddy);
    signal.addEventListener("abort", () => buddy.remove(), { once: true });
  }
  let previous = 1;

  const update = (): void => {
    const rect = target.getBoundingClientRect();
    const total = rect.height - window.innerHeight;
    const p = total <= 0 ? 1 : Math.min(1, Math.max(0, -rect.top / total));
    if (buddy) {
      buddy.style.transform = `translateX(${(track.clientWidth - 26) * p}px)`;
      if (message && previous < 1 && p === 1 && total > 0 && window.scrollY > 0) {
        bubble(track, message);
        message = undefined;
      }
      previous = p;
    }
    bar.style.transform = `scaleX(${p})`;
  };

  let ticking = false;
  const schedule = (): void => {
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(() => {
      ticking = false;
      if (!signal.aborted) update();
    });
  };
  on(window, "scroll", schedule, signal, { passive: true });
  on(window, "resize", schedule, signal, { passive: true });
  update();
}

/* ---------- Foldable long shuoshuo bodies ---------- */

const FOLD_HEIGHT = 280;
const FOCUSABLE = "a[href], button, input, select, textarea, iframe, video[controls], audio[controls], [tabindex]";

/** While folded, interactive elements below the visible fold leave the tab order. */
function syncFoldFocus(body: HTMLElement, folded: boolean): void {
  body.querySelectorAll<HTMLElement>(FOCUSABLE).forEach((el) => {
    if (folded) {
      if (el.offsetTop + el.offsetHeight <= FOLD_HEIGHT * 0.7) return;
      if (el.dataset.lgFoldTab === undefined) el.dataset.lgFoldTab = el.getAttribute("tabindex") ?? "";
      el.tabIndex = -1;
    } else if (el.dataset.lgFoldTab !== undefined) {
      const prev = el.dataset.lgFoldTab;
      if (prev === "") el.removeAttribute("tabindex");
      else el.setAttribute("tabindex", prev);
      delete el.dataset.lgFoldTab;
    }
  });
}

export function initFoldable(signal: AbortSignal, i18n: FeatureI18n): void {
  const expand = i18n.expand ?? "Show more";
  const collapse = i18n.collapse ?? "Show less";

  document.querySelectorAll<HTMLElement>("[data-lg-foldable]").forEach((body, idx) => {
    if (body.dataset.lgFoldReady) return;
    if (body.scrollHeight <= FOLD_HEIGHT + 80) return;
    body.dataset.lgFoldReady = "1";
    if (!body.id) body.id = `lg-fold-${idx}`;
    body.style.position = "relative";
    body.classList.add("is-folded");

    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "lg-pill lg-fold-toggle";
    btn.setAttribute("aria-controls", body.id);
    btn.setAttribute("aria-expanded", "false");
    btn.textContent = expand;
    btn.dataset.lgCursor = "highlight";
    body.after(btn);
    syncFoldFocus(body, true);
  });

  // Delegated so the toggles keep working after a back/forward-cache restore.
  on(
    document,
    "click",
    (e) => {
      const btn = (e.target as Element | null)?.closest?.<HTMLButtonElement>(".lg-fold-toggle");
      const id = btn?.getAttribute("aria-controls");
      const body = id ? document.getElementById(id) : null;
      if (!btn || !body) return;
      const folded = body.classList.toggle("is-folded");
      btn.setAttribute("aria-expanded", folded ? "false" : "true");
      btn.textContent = folded ? expand : collapse;
      syncFoldFocus(body, folded);
      if (folded) {
        const card = body.closest("article") ?? body;
        if (card.getBoundingClientRect().top < 0) {
          card.scrollIntoView({ behavior: reducedMotion() ? "auto" : "smooth", block: "start" });
        }
      }
    },
    signal,
  );
}

/* ---------- Comment length counter ---------- */

/**
 * Counts characters the way the server does (code points, so an emoji counts as one),
 * shows "n / max", and blocks submitting an over-long comment with a native validity message.
 */
export function initCommentCounter(signal: AbortSignal): void {
  const field = document.getElementById("comment") as HTMLTextAreaElement | null;
  const out = document.querySelector<HTMLElement>("[data-comment-count]");
  const max = Number(field?.dataset.maxchars ?? 0);
  if (!field || !out || !(max > 0)) return;
  const fmt = new Intl.NumberFormat(document.documentElement.lang || undefined);
  const tooLong = out.dataset.tooLong ?? "";

  const update = (): void => {
    const n = Array.from(field.value).length;
    out.textContent = `${fmt.format(n)} / ${fmt.format(max)}`;
    out.toggleAttribute("data-near", n > max * 0.9);
    field.setCustomValidity(n > max ? tooLong.replace("%s", fmt.format(n - max)) : "");
  };

  on(field, "input", update, signal);
  update();
}

/* ---------- Comment emoji picker ---------- */

export function initEmoji(signal: AbortSignal): void {
  const toggle = document.querySelector<HTMLButtonElement>("[data-emoji-toggle]");
  const panel = document.querySelector<HTMLElement>("[data-emoji-panel]");
  const field = document.getElementById("comment") as HTMLTextAreaElement | null;
  if (!toggle || !panel || !field) return;

  const setOpen = (open: boolean): void => {
    panel.hidden = !open;
    toggle.setAttribute("aria-expanded", open ? "true" : "false");
  };

  on(toggle, "click", () => setOpen(panel.hidden !== false), signal);

  on(
    panel,
    "click",
    (e) => {
      const item = (e.target as Element).closest<HTMLElement>("[data-emoji-insert]");
      if (!item) return;
      const text = item.dataset.emojiInsert ?? "";
      const start = field.selectionStart ?? field.value.length;
      const end = field.selectionEnd ?? field.value.length;
      field.setRangeText(text, start, end, "end");
      field.dispatchEvent(new Event("input", { bubbles: true }));
      field.focus();
    },
    signal,
  );

  on(
    document,
    "click",
    (e) => {
      if (panel.hidden) return;
      const t = e.target as Node;
      if (!panel.contains(t) && !toggle.contains(t)) setOpen(false);
    },
    signal,
  );

  on(
    document,
    "keydown",
    (e) => {
      if ((e as KeyboardEvent).key === "Escape" && !panel.hidden) {
        setOpen(false);
        toggle.focus();
      }
    },
    signal,
  );
}

/* ---------- Hero subtitle: quote bank / Hitokoto / custom API with typewriter ---------- */

const HITOKOTO_URL = "https://v1.hitokoto.cn/?c=d&c=i&c=k&encode=json&max_length=40";

export function pickQuote(quotes: string[] | undefined, exclude?: string): string {
  const pool = (quotes ?? []).filter((q) => q && q !== exclude);
  if (pool.length === 0) return quotes?.[0] ?? "";
  return pool[Math.floor(Math.random() * pool.length)];
}

async function fetchRemoteQuote(url: string, signal: AbortSignal): Promise<string> {
  const timeout = AbortSignal.timeout(3500);
  const res = await fetch(url, { signal: AbortSignal.any([signal, timeout]), credentials: "omit" });
  if (!res.ok) throw new Error(`HTTP ${res.status}`);
  const type = res.headers.get("content-type") ?? "";
  if (!type.includes("json")) {
    const text = (await res.text()).trim();
    if (!text || text.length > 200) throw new Error("bad text");
    return text;
  }
  const json = (await res.json()) as Record<string, unknown>;
  const text = [json.hitokoto, json.quote, json.text, json.content].find(
    (v): v is string => typeof v === "string" && v.trim() !== "",
  );
  if (!text) throw new Error("no quote");
  const from = typeof json.from === "string" && json.from.trim() ? json.from.trim() : "";
  return from && json.hitokoto ? `${text.trim()} —「${from}」` : text.trim();
}

function typeInto(el: HTMLElement, text: string, signal: AbortSignal): void {
  // Screen readers get the full sentence at once; the typed copy is decorative.
  el.replaceChildren();
  const sr = document.createElement("span");
  sr.className = "lg-sr-only";
  sr.textContent = text;
  const visual = document.createElement("span");
  visual.className = "lg-typed";
  visual.setAttribute("aria-hidden", "true");
  el.append(sr, visual);

  const chars = Array.from(text);
  let i = 0;
  const step = (): void => {
    if (signal.aborted) return;
    i += 1;
    visual.textContent = chars.slice(0, i).join("");
    if (i < chars.length) {
      window.setTimeout(step, 46 + Math.random() * 40);
    } else {
      window.setTimeout(() => visual.classList.add("is-done"), 1400);
    }
  };
  window.setTimeout(step, 260);
}

function showSubtitle(el: HTMLElement, text: string, typewriter: boolean, signal: AbortSignal): void {
  if (!text) return;
  if (typewriter && !reducedMotion()) {
    typeInto(el, text, signal);
  } else if (el.textContent?.trim() !== text) {
    el.textContent = text;
  }
}

export function initSubtitle(signal: AbortSignal, cfg: SubtitleConfig | undefined): void {
  const el = document.querySelector<HTMLElement>("[data-hero-subtitle]");
  if (!el || !cfg) return;
  const typewriter = cfg.typewriter !== false;
  const initial = (cfg.initial ?? el.textContent ?? "").trim();
  const mode = cfg.mode ?? "custom";

  if (mode === "static" || mode === "shuoshuo") {
    showSubtitle(el, initial, typewriter, signal);
    return;
  }

  if (mode === "custom") {
    // Re-pick on the client so full-page caches still rotate quotes.
    showSubtitle(el, pickQuote(cfg.quotes) || initial, typewriter, signal);
    return;
  }

  // hitokoto / api: try remote, fall back to the local quote bank.
  const url = mode === "api" && cfg.apiUrl ? cfg.apiUrl : HITOKOTO_URL;
  const fallback = pickQuote(cfg.quotes) || initial;
  el.classList.add("is-loading");
  fetchRemoteQuote(url, signal)
    .then((text) => showSubtitle(el, text, typewriter, signal))
    .catch(() => {
      if (!signal.aborted) showSubtitle(el, fallback, typewriter, signal);
    })
    .finally(() => el.classList.remove("is-loading"));
}
