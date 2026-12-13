import { bubble, pickQuote, reducedMotion } from "./features";

export interface FunConfig {
  tilt: boolean;
  avatar?: string;
  avatarHint?: string;
  nap: boolean;
  reading?: string;
  copy?: string;
  theme: boolean;
  launch: boolean;
  lost?: string;
  lostLabel?: string;
}

function burst(host: HTMLElement): void {
  if (reducedMotion()) return;
  host.querySelector(".lg-confetti")?.remove();
  const bits = document.createElement("span");
  bits.className = "lg-confetti";
  bits.ariaHidden = "true";
  for (let i = 0; i < 12; i++) {
    const bit = document.createElement("i");
    bit.style.rotate = `${i * 30 + Math.random() * 12}deg`;
    bit.style.setProperty("--reach", `${70 + Math.random() * 34}px`);
    bits.append(bit);
  }
  host.append(bits);
  window.setTimeout(() => bits.remove(), 960);
}

function avatarEgg(portrait: HTMLElement, text: string, hint: string, signal: AbortSignal): void {
  const avatar = portrait.querySelector<HTMLImageElement>(".lg-profile__avatar")!;
  const link = avatar.closest("a");
  const target: HTMLElement = link ?? avatar;
  if (!link) {
    avatar.role = "button";
    avatar.tabIndex = 0;
  }
  target.setAttribute("aria-description", hint);
  target.setAttribute("aria-keyshortcuts", "Space");

  let lines: string[] | undefined;
  let last = "";
  let clicks = 0;
  let timer = 0;
  const play = () => {
    lines ??= text.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    last = pickQuote(lines, last);
    bubble(portrait, last);
    burst(portrait);
    if (!reducedMotion()) {
      // Individual rotate composes with the hover transform and the pointer layer.
      avatar.animate([{ rotate: "0deg" }, { rotate: "360deg" }], {
        duration: 820, easing: "cubic-bezier(.25, .85, .35, 1.14)",
      });
    }
  };
  target.addEventListener("keydown", (e) => {
    if (e.key !== " " && (link || e.key !== "Enter")) return;
    e.preventDefault();
    clearTimeout(timer);
    clicks = 0;
    if (!e.repeat) play();
  }, { signal });
  target.addEventListener("click", (e) => {
    if (!e.detail) {
      if (!link) play();
      return;
    }
    if (e.button || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    clearTimeout(timer);
    if (++clicks === 3) play();
    timer = window.setTimeout(() => {
      // Replay just the single click on the real link, preserving its tab and rel.
      if (clicks === 1) link?.click();
      clicks = 0;
    }, 330);
  }, { signal });
  signal.addEventListener("abort", () => clearTimeout(timer), { once: true });
}

function sleepyAvatar(portrait: HTMLElement, signal: AbortSignal): void {
  let timer = 0;
  let last = 0;
  const check = () => {
    const remaining = last + 45_000 - performance.now();
    if (remaining > 0) timer = window.setTimeout(check, remaining);
    else {
      timer = 0;
      portrait.classList.add("is-asleep");
    }
  };
  const wake = () => {
    last = performance.now();
    if (timer || document.hidden) return;
    portrait.classList.remove("is-asleep");
    timer = window.setTimeout(check, 45_000);
  };
  for (const event of ["pointermove", "pointerdown", "keydown", "scroll", "visibilitychange"]) {
    document.addEventListener(event, wake, { signal, passive: true });
  }
  signal.addEventListener("abort", () => clearTimeout(timer), { once: true });
  wake();
}

export function launchDrop(button: HTMLElement): void {
  const rect = button.getBoundingClientRect();
  const drop = document.createElement("span");
  drop.className = "lg-drop lg-liftoff";
  drop.ariaHidden = "true";
  drop.style.left = `${rect.left + rect.width / 2}px`;
  drop.style.top = `${rect.top + rect.height / 2}px`;
  document.body.append(drop);
  window.setTimeout(() => drop.remove(), 720);
}

export function initFun(fun: FunConfig, signal: AbortSignal): void {
  const portrait = document.querySelector<HTMLElement>(".lg-profile__portrait");
  if (portrait) {
    if (fun.tilt) {
      portrait.classList.add("has-tilt");
      // Touch browsers can defer :active until the gesture ends.
      let release = 0;
      const reset = () => {
        clearTimeout(release);
        portrait.classList.remove("is-pressed");
      };
      // Ignore sticky touch hover. A real mouse can hit :hover even when (hover: hover) is false.
      portrait.addEventListener("pointerover", (e) => {
        portrait.classList.toggle("is-touch", e.pointerType === "touch");
      }, { signal });
      portrait.addEventListener("pointerdown", (e) => {
        if (e.pointerType === "mouse") return;
        clearTimeout(release);
        portrait.classList.add("is-pressed");
      }, { signal });
      portrait.addEventListener("pointerup", (e) => {
        if (e.pointerType !== "mouse") release = window.setTimeout(reset, 180);
      }, { signal });
      portrait.addEventListener("pointercancel", reset, { signal });
      signal.addEventListener("abort", reset, { once: true });
    }
    if (fun.avatar && fun.avatarHint) avatarEgg(portrait, fun.avatar, fun.avatarHint, signal);
    if (fun.nap) sleepyAvatar(portrait, signal);
  }

  const code = document.querySelector<HTMLElement>(".lg-404__code");
  const { lost, lostLabel } = fun;
  if (code && lost && lostLabel) {
    const zero = document.createElement("button");
    zero.type = "button";
    zero.className = "lg-drop lg-lost";
    zero.setAttribute("aria-label", lostLabel);
    zero.textContent = "0";
    code.removeAttribute("aria-hidden");
    code.replaceChildren("4", zero, "4");
    zero.addEventListener("click", () => {
      bubble(code, lost);
      burst(code);
      if (!reducedMotion()) {
        zero.animate([{ transform: "scale(1.2, .76)" }, { transform: "translateY(-18px)" }, { transform: "none" }],
          { duration: 550, easing: "ease-out" });
      }
    }, { signal });
  }
  signal.addEventListener("abort", () => {
    document.querySelectorAll(".lg-bubble, .lg-confetti, .lg-liftoff").forEach(el => el.remove());
  }, { once: true });
}
