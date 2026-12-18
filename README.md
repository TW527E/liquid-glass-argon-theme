# Liquid Glass WordPress Theme

A modern Liquid Glass WordPress theme powered by [`@tw527e/liquid-glass`](https://github.com/TW527E/liquid-glass) (compositor & shared-context WebGL edge refraction, SVG/CSS fallbacks, and an iPadOS-inspired magnetic pointer).

## Features

- **Liquid Glass refraction**: automatic engine selection (compositor on Chromium/Firefox, shared WebGL on Safari/mobile, SVG and CSS frosted-glass fallbacks).
- **iPadOS magnetic pointer**: smooth highlight, lift, hover, and text-beam pointer interactions with automatic `#wpadminbar` and native-control exclusions.
- **Same-document navigation with View Transitions**: replaces legacy jQuery-pjax. Links to the site's own pages fetch the next page and swap it in with a View Transition, so the wallpaper and glass stay alive and the browser never paints its own background between pages (Vivaldi does, for a few frames, on a full load). Admin, login, feeds, files, other sites and modified clicks load normally; full loads still cross-fade with `@view-transition`.
- **Seamless migration from Argon**:
  - Options renamed from `argon_*` to `liquid_glass_*` with a one-time non-destructive automatic migrator on theme switch/init.
  - Theme settings import accepts both `liquid_glass_*` and legacy Argon `argon_*` backup JSONs.
  - Existing shortcode tags, post meta keys, and the `shuoshuo` custom post type keep their original names.
- **No telemetry**: removed legacy upstream analytics and update-checker calls.

## Development

### Prerequisites

- Node.js 22+ & `pnpm`
- Docker & Docker Compose (for local WordPress development)

### Build frontend assets

```sh
pnpm install --frozen-lockfile
pnpm check   # TypeScript check
pnpm build   # Outputs assets/dist/liquid-glass-theme.{js,css} and assets/dist/maps/*
```

### Local WordPress with Docker

```sh
docker compose up -d --wait

# First-time setup (creates dev site at http://127.0.0.1:8080, admin / admin)
docker compose --profile cli run --rm wpcli core install \
  --url=http://127.0.0.1:8080 \
  --title="Liquid Glass Dev" \
  --admin_user=admin \
  --admin_password=admin \
  --admin_email=dev@example.com \
  --skip-email

docker compose --profile cli run --rm wpcli theme activate liquid-glass
```

## License

GNU General Public License v3.0 (see [LICENSE](./LICENSE)).
