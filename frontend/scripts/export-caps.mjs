// Exports the CAPS lesson library (src/data/caps) to backend/app/Data/caps.json so the
// API can feed the same topics to the tutor. Run from frontend/: node scripts/export-caps.mjs
import { writeFileSync, mkdirSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath, pathToFileURL } from 'node:url'

const here = dirname(fileURLToPath(import.meta.url))
const capsDir = resolve(here, '../src/data/caps')
const out = resolve(here, '../../backend/app/Data/caps.json')

// Same subject names and files as src/data/caps/index.js
const SUBJECTS = {
  'Mathematics': ['mathematics.js', 'mathematics'],
  'Mathematical Literacy': ['mathematicalLiteracy.js', 'mathematicalLiteracy'],
  'Physical Sciences': ['physicalSciences.js', 'physicalSciences'],
  'Life Sciences': ['lifeSciences.js', 'lifeSciences'],
  'English Home Language': ['englishHomeLanguage.js', 'englishHomeLanguage'],
  'History': ['history.js', 'history'],
  'Geography': ['geography.js', 'geography'],
  'Accounting': ['accounting.js', 'accounting'],
  'Business Studies': ['businessStudies.js', 'businessStudies'],
}

const data = {}
for (const [subject, [file, name]] of Object.entries(SUBJECTS)) {
  const mod = await import(pathToFileURL(resolve(capsDir, file)).href)
  data[subject] = mod[name]
}

mkdirSync(dirname(out), { recursive: true })
writeFileSync(out, JSON.stringify(data, null, 1) + '\n')
console.log(`Wrote ${out}`)
