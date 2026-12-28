import { createHash } from 'node:crypto'
import { readFileSync, readdirSync } from 'node:fs'
import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

/** Writes sw.js with the list of all app files, so the phone can keep them and open the app without internet. */
const offlineFiles = () => ({
  name: 'offline-files',
  apply: 'build',
  enforce: 'post',
  generateBundle(_, bundle) {
    const files = [...new Set(['./', ...Object.keys(bundle).filter((f) => f !== 'index.html'), ...readdirSync('public')])]
    const content = Object.values(bundle).map((f) => f.code ?? f.source).concat(readdirSync('public').map((f) => readFileSync(`public/${f}`)))
    const version = content.reduce((h, c) => h.update(c), createHash('sha256')).digest('hex').slice(0, 12)
    const source = readFileSync('src/sw.js', 'utf8').replace('__VERSION__', version).replace("['__FILES__']", JSON.stringify(files))
    this.emitFile({ type: 'asset', fileName: 'sw.js', source })
  },
})

// The website serves the built app from its "app" folder: http://localhost/incowgnito/app/
// base './' keeps file paths relative, so the build also works inside an Android app.
export default defineConfig({ base: './', build: { outDir: '../app', emptyOutDir: true }, plugins: [react(), tailwindcss(), offlineFiles()] })
