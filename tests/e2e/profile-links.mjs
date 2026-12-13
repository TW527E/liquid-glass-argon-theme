import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { BASE_URL, launchBrowser, openPage, waitForTheme } from "./lib/playwright.mjs";

// Exercise the real save/import handlers and sidebar without publishing test settings.
const fixtures = JSON.parse(execFileSync("docker", [
  "compose", "--profile", "cli", "run", "--rm", "-T", "wpcli", "--user=admin", "eval", `
  global $wpdb;
  $engine = $wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $wpdb->options));
  if ($engine !== 'InnoDB') throw new Exception('Profile tests require transactional storage');
  if ($wpdb->query('START TRANSACTION') === false) throw new Exception($wpdb->last_error);
  try {
    $prefix = 'liquid_glass_sidebar_profile_';
    foreach (liquid_glass_profile_fields() as $key => $field) delete_option('liquid_glass_' . $key);
    $render = function () { ob_start(); get_template_part('sidebar'); return ob_get_clean(); };
    $result = ['defaults' => $render()];
    $_REQUEST['liquid_glass_settings_nonce'] = wp_create_nonce('liquid_glass_settings_save');
    $_POST = ['lg_settings_action' => 'save'];
    foreach (liquid_glass_settings_schema() as $key => $field) {
      $value = lg_opt($key, $field['default']);
      if ($field['type'] !== 'checkbox' || $value === 'true') $_POST['liquid_glass_' . $key] = wp_slash($value);
    }
    $_POST[$prefix . 'button'] = 'name';
    $_POST[$prefix . 'name'] = 'avatar';
    $_POST[$prefix . 'avatar'] = 'custom';
    $_POST[$prefix . 'avatar_url'] = 'https://example.org/me';
    $_POST[$prefix . 'avatar_new_tab'] = 'true';
    liquid_glass_handle_settings_post();
    $result['chain'] = $render();
    $_POST[$prefix . 'avatar'] = 'button';
    $_POST[$prefix . 'avatar_url'] = 'https://example.org/rejected';
    liquid_glass_handle_settings_post();
    $result['rejected'] = $render();
    $_POST = ['lg_settings_action' => 'import', 'lg_import_json' => wp_slash(wp_json_encode([$prefix . 'avatar' => 'button']))];
    liquid_glass_handle_settings_post();
    $result['import'] = $render();
    $_POST['lg_import_json'] = wp_slash(wp_json_encode([$prefix . 'button' => 'button']));
    liquid_glass_handle_settings_post();
    $result['errors'] = array_column(get_settings_errors('liquid_glass_settings'), 'code');
    update_option($prefix . 'avatar', 'button');
    $result['cycle'] = $render();
    update_option($prefix . 'button', 'none');
    update_option($prefix . 'name', 'profile');
    update_option($prefix . 'url', 'https://example.org/profile');
    $result['independent'] = $render();
    echo wp_json_encode($result);
  } finally {
    $wpdb->query('ROLLBACK');
  }`,
], { encoding: "utf8" }));
assert.deepEqual(fixtures.errors, ["saved", "profile_cycle", "profile_cycle", "profile_cycle"]);

const browser = await launchBrowser();
try {
  const { page } = await openPage(browser);
  await page.context().route("https://example.org/**", route => route.fulfill({ body: "Profile" }));
  await page.goto(BASE_URL);
  await waitForTheme(page);
  const avatar = page.locator(".lg-profile__avatar");
  await avatar.hover();
  await page.waitForSelector(".lg-cursor.is-snapped.is-wide", { state: "attached" });
  const cover = page.locator(".lg-post-card__cover-link:has(img)").first();
  await cover.hover();
  await page.waitForSelector(".lg-cursor.is-snapped.is-lift", { state: "attached" });
  assert.ok(await cover.getAttribute("href"));

  for (const [key, html] of Object.entries(fixtures)) {
    if (key === "errors") continue;
    await page.locator(".lg-sidebar").evaluate((sidebar, markup) => { sidebar.outerHTML = markup; }, html);
    const links = page.locator(".lg-profile__head a");
    if (key === "cycle") {
      assert.equal(await links.count(), 0);
    } else if (key === "independent") {
      assert.equal(await links.count(), 1);
      assert.equal(await page.locator(".lg-profile__name a").getAttribute("href"), "https://example.org/profile");
    } else {
      assert.equal(await links.count(), 3, key);
      const initial = key === "defaults";
      for (const link of await links.all()) {
        assert.equal(await link.getAttribute("href"), initial ? "https://tw527e.zip/" : "https://example.org/me");
        assert.equal(await link.getAttribute("target"), initial ? null : "_blank");
        if (!initial) assert.match(await link.getAttribute("rel"), /noopener/);
      }
      if (key === "chain") {
        const popup = page.waitForEvent("popup");
        await page.locator(".lg-profile__button").press("Enter");
        const tab = await popup;
        assert.equal(tab.url(), "https://example.org/me");
        assert.equal(await tab.evaluate(() => window.opener), null);
        await tab.close();
      }
    }
  }
  console.log("profile-links: defaults, inheritance, new tabs, cycles, independent targets and magnetic images OK");
} finally {
  await browser.close();
}
