import { defineConfig } from "vite";
import react from "@vitejs/plugin-react";
import tailwindcss from "@tailwindcss/vite";

export default defineConfig(({ mode }) => ({
  plugins: [react(), tailwindcss()],
  ...(mode === "laravel" && {
    base: "/build/campus/",
    build: { outDir: "../public/build/campus", emptyOutDir: true, manifest: "manifest.json" },
  }),
}));
