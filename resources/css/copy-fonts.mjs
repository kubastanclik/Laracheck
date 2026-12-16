// Copies the Geist variable fonts (latin + latin-ext, for Polish) next to the built CSS.
import { copyFileSync } from 'node:fs';

const files = {
  'geist-latin.woff2': '@fontsource-variable/geist/files/geist-latin-wght-normal.woff2',
  'geist-latin-ext.woff2': '@fontsource-variable/geist/files/geist-latin-ext-wght-normal.woff2',
  'geist-mono-latin.woff2': '@fontsource-variable/geist-mono/files/geist-mono-latin-wght-normal.woff2',
  'geist-mono-latin-ext.woff2': '@fontsource-variable/geist-mono/files/geist-mono-latin-ext-wght-normal.woff2',
};

for (const [target, source] of Object.entries(files)) {
  copyFileSync(new URL(`../../node_modules/${source}`, import.meta.url), new URL(`../dist/${target}`, import.meta.url));
}
