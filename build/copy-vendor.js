// Kopiert Laufzeit-Abhängigkeiten in assets/vendor (werden mit dem Release ausgeliefert).
const fs = require('fs'), path = require('path');
const out = path.join(__dirname, '..', 'assets', 'vendor');
fs.mkdirSync(out, { recursive: true });
fs.copyFileSync(path.join(__dirname, 'node_modules/alpinejs/dist/cdn.min.js'), path.join(out, 'alpine.min.js'));
const bx = path.join(out, 'boxicons');
fs.mkdirSync(path.join(bx, 'css'), { recursive: true });
fs.mkdirSync(path.join(bx, 'fonts'), { recursive: true });
fs.copyFileSync(path.join(__dirname, 'node_modules/boxicons/css/boxicons.min.css'), path.join(bx, 'css', 'boxicons.min.css'));
for (const f of fs.readdirSync(path.join(__dirname, 'node_modules/boxicons/fonts'))) if (/\.(woff2|woff)$/.test(f)) fs.copyFileSync(path.join(__dirname, 'node_modules/boxicons/fonts', f), path.join(bx, 'fonts', f));
const inter = path.join(out, 'fonts');
fs.mkdirSync(inter, { recursive: true });
const src = path.join(__dirname, 'node_modules/@fontsource-variable/inter/files');
for (const f of ['inter-latin-wght-normal.woff2', 'inter-latin-ext-wght-normal.woff2']) if (fs.existsSync(path.join(src, f))) fs.copyFileSync(path.join(src, f), path.join(inter, f));
console.log('Vendor-Dateien kopiert');
