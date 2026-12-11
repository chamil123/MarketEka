// Synthetic "photos" for the prototype: shapes plus fine noise added at the
// final size, tuned so file sizes are close to real phone photos after WebP
// compression. Not real ad photos.
import sharp from 'sharp';
import { mkdirSync, statSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const out = new URL('../public/img/', import.meta.url);
mkdirSync(out, { recursive: true });

const HUES = [172, 28, 205, 350, 95, 265, 45, 190, 310, 140, 15, 230, 70, 285];

function scene(i) {
  const w = 1600, h = 1200, hue = HUES[i % HUES.length];
  return Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}">
    <defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="hsl(${hue},55%,72%)"/><stop offset="0.55" stop-color="hsl(${hue},35%,55%)"/><stop offset="1" stop-color="hsl(${(hue + 40) % 360},30%,28%)"/>
    </linearGradient></defs>
    <rect width="100%" height="100%" fill="url(#g)"/>
    <rect x="${180 + i * 23}" y="520" width="1100" height="380" rx="90" fill="hsl(${(hue + 180) % 360},40%,40%)"/>
    <rect x="${330 + i * 23}" y="380" width="700" height="220" rx="70" fill="hsl(${(hue + 180) % 360},35%,55%)"/>
    <circle cx="${430 + i * 23}" cy="900" r="110" fill="#1c1c1c"/><circle cx="${1050 + i * 23}" cy="900" r="110" fill="#1c1c1c"/>
  </svg>`);
}

const SIGMA = Number(process.env.SIGMA || 70);
const report = [];
for (let i = 0; i < 14; i++) {
  const widths = i < 8 ? [480, 800, 1200] : [320, 480]; // 0-7 gallery, 8-13 similar-ad thumbnails
  for (const w of widths) {
    const h = Math.round(w * 0.75);
    const noise = await sharp({ create: { width: w, height: h, channels: 3, background: '#808080', noise: { type: 'gaussian', mean: 128, sigma: SIGMA } } })
      .blur(0.7).png().toBuffer();
    const file = new URL(`p${i}-${w}.webp`, out);
    await sharp(scene(i)).resize(w, h).composite([{ input: noise, blend: 'soft-light' }]).webp({ quality: 72 }).toFile(fileURLToPath(file));
    if (i === 0 || i === 8) report.push(`p${i}-${w}.webp ${(statSync(file).size / 1024).toFixed(0)} KB`);
  }
}
console.log(report.join('\n'));
