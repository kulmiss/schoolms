import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { tanstackRouter } from '@tanstack/router-plugin/vite'
import laravel from 'laravel-vite-plugin'
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vitest/config'

export default defineConfig({
  plugins: [
    // File-based routes in resources/js/routes (shadcn-admin structure).
    tanstackRouter({
      target: 'react',
      autoCodeSplitting: true,
      routesDirectory: 'resources/js/routes',
      generatedRouteTree: 'resources/js/routeTree.gen.ts',
    }),
    // The Laravel plugin is for the dev server and builds only; Vitest does not need it.
    process.env.VITEST
      ? null
      : laravel({
          input: [
            'resources/js/styles/index.css',
            'resources/js/main.tsx',
            'resources/css/landing.css',
            'resources/js/landing.ts',
          ],
          refresh: true,
        }),
    react(),
    tailwindcss(),
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
    },
  },
  build: {
    rolldownOptions: {
      output: {
        // Big libraries get their own files, so the first load stays small
        // and they stay cached between our releases.
        codeSplitting: {
          groups: [
            {
              name: 'react',
              test: /node_modules[\\/](react|react-dom|scheduler)[\\/]/,
            },
            { name: 'tanstack', test: /node_modules[\\/]@tanstack[\\/]/ },
            { name: 'radix', test: /node_modules[\\/]@radix-ui[\\/]/ },
            {
              name: 'i18n',
              test: /node_modules[\\/](i18next|react-i18next)[\\/]/,
            },
          ],
        },
      },
    },
  },
  server: {
    watch: {
      ignored: ['**/storage/framework/views/**'],
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['resources/js/test/setup.ts'],
    include: ['resources/js/**/*.test.{ts,tsx}'],
    css: false,
    // Above the 5 s wait for async lookups (see resources/js/test/setup.ts).
    testTimeout: 15000,
  },
})
