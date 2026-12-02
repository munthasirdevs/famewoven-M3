import fs from 'node:fs';
import path from 'node:path';

const manifest = JSON.parse(fs.readFileSync('public/build/manifest.json', 'utf8'));
const asset = manifest['resources/css/app.css']?.file;
if (!asset) throw new Error('Vite did not produce the Tailwind stylesheet.');

const source = path.join('public/build', asset);
const destination = 'public/css/tailwind.css';
fs.copyFileSync(source, destination);
console.log(`Copied ${source} to ${destination}`);

const vendorFiles = [
  ['node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2', 'public/fonts/inter-latin.woff2'],
  ['node_modules/@fontsource-variable/space-grotesk/files/space-grotesk-latin-wght-normal.woff2', 'public/fonts/space-grotesk-latin.woff2'],
  ['node_modules/@fontsource-variable/jetbrains-mono/files/jetbrains-mono-latin-wght-normal.woff2', 'public/fonts/jetbrains-mono-latin.woff2'],
  ['node_modules/gsap/dist/gsap.min.js', 'public/js/vendor/gsap.min.js'],
  ['node_modules/gsap/dist/ScrollTrigger.min.js', 'public/js/vendor/ScrollTrigger.min.js'],
];
for (const [from, to] of vendorFiles) {
  fs.mkdirSync(path.dirname(to), { recursive: true });
  fs.copyFileSync(from, to);
}
