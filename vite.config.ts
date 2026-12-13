import { cpSync, existsSync, mkdirSync } from "node:fs";
import path from "node:path";
import { defineConfig, type Plugin } from "vite";

function copyGlassMaps(): Plugin {
  return {
    name: "copy-liquid-glass-maps",
    closeBundle() {
      const src = path.resolve("node_modules/@tw527e/liquid-glass/maps");
      const dest = path.resolve("assets/dist/maps");
      if (!existsSync(src)) return;
      mkdirSync(dest, { recursive: true });
      cpSync(src, dest, { recursive: true });
    },
  };
}

export default defineConfig({
  // Relative URLs in the built CSS (fonts), since WordPress serves assets/dist from the theme folder.
  base: "./",
  plugins: [copyGlassMaps()],
  server: {
    fs: {
      deny: [".env", ".env.*", "*.{crt,pem,key,p12,pfx,cer,der}", ".npmrc", ".yarnrc.yml", "**/.git/**"],
    },
  },
  build: {
    outDir: "assets/dist",
    emptyOutDir: true,
    sourcemap: true,
    cssCodeSplit: false,
    rollupOptions: {
      input: path.resolve("src/main.ts"),
      output: {
        format: "es",
        entryFileNames: "liquid-glass-theme.js",
        assetFileNames: (assetInfo) =>
          assetInfo.names?.some((n) => n.endsWith(".css")) ? "liquid-glass-theme.css" : "[name][extname]",
      },
    },
  },
});
