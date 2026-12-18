#!/usr/bin/env node
import { spawn } from "node:child_process";
import path from "node:path";
import { fileURLToPath } from "node:url";

const dir = path.dirname(fileURLToPath(import.meta.url));
const scripts = [
  "profile-links.mjs",
  "nav-switch.mjs",
  "fun.mjs",
  "share.mjs",
  "no-flicker-nav.mjs",
  "hero-contrast.mjs",
  "archive-single-span.mjs",
  "tone-device.mjs",
  "shuffle-persist.mjs",
  "broken-image.mjs",
  "cover-crop.mjs",
  "bg-view-focus.mjs",
  "no-console-errors.mjs",
];

let failed = 0;
for (const script of scripts) {
  const file = path.join(dir, script);
  const code = await new Promise((resolve) => {
    const child = spawn(process.execPath, [file], { stdio: "inherit", env: process.env });
    child.on("exit", (c) => resolve(c ?? 1));
  });
  if (code !== 0) {
    console.error(`run-all: ${script} failed (exit ${code})`);
    failed++;
  }
}

if (failed) {
  console.error(`run-all: ${failed} failed`);
  process.exit(1);
}
console.log("run-all: all passed");
