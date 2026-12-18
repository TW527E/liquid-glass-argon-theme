# Liquid Glass theme E2E checks

Plain Node ESM scripts using `playwright-core` and headless Chromium. Each script exits non-zero on failure.

## Requirements

- WordPress at `http://127.0.0.1:8080` with the `liquid-glass` theme active
- Chromium at `/usr/bin/chromium` (override with `CHROMIUM_PATH`)
- Node 22 or later and the local Docker Compose site with the admin account, InnoDB, a cover image and an internal top menu link

## Environment

| Variable | Default |
|----------|---------|
| `LG_BASE_URL` | `http://127.0.0.1:8080` |
| `PLAYWRIGHT_CORE` | `~/.cache/lg-team/node_modules/playwright-core/index.mjs` (legacy scratch path as fallback) |
| `CHROMIUM_PATH` | `/usr/bin/chromium` |

Point `PLAYWRIGHT_CORE` at the package entry file, e.g. `…/playwright-core/index.mjs`, or at the package directory (the helpers append `/index.mjs`).

## Run

From the theme root:

```sh
node tests/e2e/run-all.mjs
```

Or one check:

```sh
node tests/e2e/profile-links.mjs
node tests/e2e/nav-switch.mjs
node tests/e2e/cover-crop.mjs
node tests/e2e/fun.mjs
node tests/e2e/share.mjs
node tests/e2e/no-flicker-nav.mjs
node tests/e2e/hero-contrast.mjs
node tests/e2e/archive-single-span.mjs
node tests/e2e/tone-device.mjs
node tests/e2e/shuffle-persist.mjs
node tests/e2e/broken-image.mjs
node tests/e2e/bg-view-focus.mjs
node tests/e2e/no-console-errors.mjs
```

## What each script does

- **profile-links** — Runs the WordPress settings handlers and renders the sidebar in a rolled-back WP-CLI transaction. Checks magnetic images, inheritance, cycle rejection and keyboard activation in a new tab.
- **nav-switch** — Clicks a nav link and checks the same-document swap: no reload, one view transition, the wallpaper kept, nav highlight, focus, hidden text, ready glass, the avatar tilt rebound, one counted view, back/forward with scroll restore, and that wp-login.php is left to the browser.
- **cover-crop** — Every post card cover fills its frame (centered crop, like the article page) at desktop and phone widths.
- **fun** — Exercises avatar tilt and snapping, triple-click and Space, link navigation, idle and wake, reading, copying, theme switching, lift-off, the real 404 and the fallback icon. Covers default, reduced motion, master off and touch. WP-CLI renders the long article and disabled fixtures with request-local filters. Run it headed with `LG_HEADED=1 xvfb-run -a node tests/e2e/fun.mjs`.
- **share** — Tests both share buttons, placement, keyboard and light dismissal, clipboard and system share stubs, the visible cursor through blur, focus, dialog and idle, and a request-local mobile support fixture. Use the iPadOS cursor setting and the library cursor fix from v0.3.1. For headed Chromium run `LG_HEADED=1 xvfb-run -a node tests/e2e/share.mjs`. For Firefox also set `LG_FIREFOX` to the absolute path to Playwright Core's `index.mjs` and `MOZ_ENABLE_WAYLAND=0 GDK_BACKEND=x11` under Xvfb.
- **no-flicker-nav** — Samples per-frame `.lg-bg__img` opacity on home → post → back → forward; fails on mid-fade frames after boot.
- **hero-contrast** — Light mode, three `light`-tone wallpapers: hero title ≥3:1 and subtitle ≥4.5:1 vs wallpaper sampled behind the glass card.
- **archive-single-span** — Lone archive/search cards span the stream (`grid-column: 1 / -1`) and hide generated art.
- **tone-device** — Fresh contexts for desktop/mobile and light/dark; stored pick must `suits()` the active theme and layout.
- **shuffle-persist** — Shuffle via `[data-bg-shuffle]`, reload, same `sessionStorage` pick.
- **broken-image** — Injects a bogus stored URL, reload, expects recovery to a real image.
- **bg-view-focus** — Background view mode: focus on exit control, Escape closes and restores `aria-pressed`.
- **no-console-errors** — Home, search, 404, and discovered post/page routes with no console or page errors.

The profile fixtures always use the local Compose site. Browser storage is isolated per run.
