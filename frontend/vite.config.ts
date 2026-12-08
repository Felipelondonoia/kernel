/// <reference types="vitest/config" />
import path from 'node:path'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// En desarrollo el SPA y la API comparten origen vía proxy: la cookie de sesión
// y el XSRF-TOKEN de Sanctum funcionan sin configuración CORS adicional.
const API_TARGET = process.env.VITE_API_PROXY_TARGET ?? 'http://127.0.0.1:8000'

export default defineConfig({
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { '@': path.resolve(import.meta.dirname, './src') },
  },
  server: {
    port: 5173,
    // Solo para demos remotas (vista previa de la sesión): VITE_ALLOWED_HOSTS=all acepta cualquier hostname.
    allowedHosts: process.env.VITE_ALLOWED_HOSTS === 'all' ? true : undefined,
    proxy: {
      '/api': { target: API_TARGET, changeOrigin: false },
      '/sanctum': { target: API_TARGET, changeOrigin: false },
    },
  },
  // El chunk base (React, Radix, Router, Query, Zod) ronda 185 kB gzip; los módulos se cargan por ruta.
  build: { chunkSizeWarningLimit: 650 },
  test: {
    environment: 'jsdom',
    globals: true,
    setupFiles: ['./src/test/setup.ts'],
    css: false,
  },
})
