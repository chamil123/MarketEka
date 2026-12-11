// Generates data/ads.json: 5,000 synthetic ads in English, Sinhala, Tamil and
// romanised Sinhala / Tamil. Deterministic (fixed seed). Usage: node generate.mjs [count]
import { mkdirSync, writeFileSync } from 'node:fs';
import { GROUPS, CATEGORIES, BRANDS, MODELS, CITIES, AD_TYPE, FUELS } from './lib/vocab.mjs';

const COUNT = Number(process.argv[2] || 5000);

let seed = 20261126;
function rnd() {
  seed |= 0; seed = (seed + 0x6D2B79F5) | 0;
  let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
  t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
  return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
}
const pick = (a) => a[Math.floor(rnd() * a.length)];
const int = (lo, hi) => lo + Math.floor(rnd() * (hi - lo + 1));
const chance = (p) => rnd() < p;
function weighted(pairs) {
  const total = pairs.reduce((s, [, w]) => s + w, 0);
  let r = rnd() * total;
  for (const [v, w] of pairs) { r -= w; if (r <= 0) return v; }
  return pairs[pairs.length - 1][0];
}

// Share of ads per writing style. An assumption, not a measurement.
const LANGS = [['en', 45], ['si', 22], ['si-latn', 10], ['ta', 15], ['ta-latn', 8]];
const GROUP_MIX = [['vehicles', 45], ['property', 25], ['electronics', 30]];

const modelsByGroup = { vehicles: [], electronics: [] };
for (const m of MODELS) modelsByGroup[CATEGORIES[m[0]].group].push([m, m[6]]);

function cityName(city, lang) {
  const [, , en, si, ta, siLatn, taLatn, taLoc] = city;
  if (lang === 'en') return en;
  if (lang === 'si') return si;
  if (lang === 'ta') return taLoc && chance(0.5) ? taLoc : ta;
  if (lang === 'si-latn') return pick(siLatn);
  return pick(taLatn);
}

function adTypeWord(type, lang) {
  const t = AD_TYPE[type];
  if (lang === 'en') return t.en;
  if (lang === 'si') return t.si;
  if (lang === 'ta') return t.ta;
  if (lang === 'si-latn') return pick(t.siLatn);
  return pick(t.taLatn);
}

function catWord(cat, lang) {
  const c = CATEGORIES[cat];
  if (lang === 'en') return pick(c.enForms);
  if (lang === 'si') return pick(c.siForms);
  if (lang === 'ta') return pick(c.taForms);
  if (lang === 'si-latn') return pick(c.siLatn);
  return pick(c.taLatn);
}

// Sellers writing in Sinhala or Tamil usually keep brand and model in English;
// some transliterate. 35% transliterated here (assumption).
function brandModel(m, lang) {
  const [, brandId, , en, si, ta] = m;
  const b = BRANDS[brandId];
  if (lang === 'si' && chance(0.35)) return `${b[1]} ${si}`;
  if (lang === 'ta' && chance(0.35)) return `${b[2]} ${ta}`;
  return `${b[0]} ${en}`;
}

function vehicleAd(lang) {
  const m = weighted(modelsByGroup.vehicles);
  const cat = m[0];
  const city = pick(CITIES);
  const year = int(2005, 2024);
  const mileage = int(8, 220) * 1000;
  const fuel = cat === 'motorbike' || cat === 'threewheeler' ? 'Petrol' : weighted([['Petrol', 50], ['Hybrid', 30], ['Diesel', 15], ['Electric', 5]]);
  const bm = brandModel(m, lang);
  const sale = adTypeWord('sale', lang);
  const c = cityName(city, lang);
  const cw = catWord(cat, lang);
  const km = mileage.toLocaleString('en-US');
  let title, description;
  if (lang === 'en') {
    title = chance(0.5) ? `${bm} ${year}` : `${bm} ${year} ${sale}`;
    description = `${bm} ${year}, ${km} km, ${fuel.toLowerCase()}. ${chance(0.4) ? `Well maintained ${cw}. ` : ''}First owner, original book. Located in ${c}. Call for more details.`;
  } else if (lang === 'si') {
    title = chance(0.5) ? `${bm} ${year} ${sale}` : `${bm} ${year} ${cw} ${sale}`;
    description = `${chance(0.5) ? cw + ' ' : ''}හොඳ තත්ත්වයේ පවතී. කි.මී. ${km} ධාවනය කර ඇත. පළමු අයිතිකරු. ${c} ප්‍රදේශයේ. ඉක්මනින් විකිණීමට. වැඩි විස්තර සඳහා අමතන්න.`;
  } else if (lang === 'ta') {
    title = chance(0.5) ? `${bm} ${year} ${sale}` : `${bm} ${year} ${cw} ${sale}`;
    description = `${chance(0.5) ? cw + ' ' : ''}நல்ல நிலையில் உள்ளது. ${km} கி.மீ. ஓடியது. முதல் உரிமையாளர். ${c} பகுதி. உடனடி விற்பனைக்கு. மேலதிக விபரங்களுக்கு அழைக்கவும்.`;
  } else if (lang === 'si-latn') {
    title = chance(0.5) ? `${bm} ${year} ${sale}` : `${bm} ${year} ${cw} ${sale}`;
    description = `${cw} honda thathwaye thiyenawa. ${km} km duwala thiyenne. Palamu aithikaru. ${c}. Ikmanin ${sale}. Wadi wisthara walata call karanna.`;
  } else {
    title = chance(0.5) ? `${bm} ${year} ${sale}` : `${bm} ${year} ${cw} ${sale}`;
    description = `${cw} nalla nilaiyil ullathu. ${km} km odiyathu. Muthal urimaiyalar. ${c}. Udanadi ${sale}. Melathiga vibarangalukku call pannunga.`;
  }
  return {
    title, description, group: 'vehicles', category: cat, brand: m[1], model: m[2], city,
    adType: 'sale', year, mileage, fuel,
    price: Math.round((cat === 'motorbike' ? int(150, 900) : cat === 'threewheeler' ? int(600, 2500) : int(2500, 18000)) * 1000),
  };
}

function propertyAd(lang) {
  const cat = weighted([['land', 45], ['house', 40], ['apartment', 15]]);
  const type = cat === 'land' ? 'sale' : weighted([['sale', 55], ['rent', 45]]);
  const city = pick(CITIES);
  const c = cityName(city, lang);
  const cw = catWord(cat, lang);
  const tw = adTypeWord(type, lang);
  const perches = int(6, 40);
  const beds = int(2, 5);
  let title, description;
  if (lang === 'en') {
    title = cat === 'land' ? `${perches} perch ${cw} ${tw} in ${c}` : `${beds} bedroom ${cw} ${tw} in ${c}`;
    description = cat === 'land'
      ? `${perches} perches of bare ${cw}, clear deeds, close to the main road in ${c}. Water and electricity available.`
      : `${beds} bedrooms, 2 bathrooms, parking for one vehicle. Quiet residential area in ${c}. ${type === 'rent' ? '6 months advance.' : 'Clear deeds.'}`;
  } else if (lang === 'si') {
    title = cat === 'land' ? `${c} පර්චස් ${perches} ${cw} ${tw}` : `${c} කාමර ${beds} ${cw} ${tw}`;
    description = cat === 'land'
      ? `පර්චස් ${perches} ක හිස් ${cw}. පැහැදිලි ඔප්පු. ප්‍රධාන පාරට ආසන්නයි. ජලය සහ විදුලිය ඇත.`
      : `නිදන කාමර ${beds}, නාන කාමර 2, වාහන නැවැත්වීමේ ඉඩ ඇත. ${c} නිස්කලංක ප්‍රදේශයක. ${type === 'rent' ? 'මාස 6 ක අත්තිකාරම්.' : 'පැහැදිලි ඔප්පු.'}`;
  } else if (lang === 'ta') {
    title = cat === 'land' ? `${c} ${perches} பேர்ச் ${cw} ${tw}` : `${c} ${beds} அறைகள் கொண்ட ${cw} ${tw}`;
    description = cat === 'land'
      ? `${perches} பேர்ச் வெற்று ${cw}. தெளிவான உறுதி. பிரதான வீதிக்கு அருகில். நீர் மற்றும் மின்சாரம் உண்டு.`
      : `${beds} படுக்கையறைகள், 2 குளியலறைகள், வாகன தரிப்பிடம் உண்டு. அமைதியான சூழல். ${type === 'rent' ? '6 மாத முற்பணம்.' : 'தெளிவான உறுதி.'}`;
  } else if (lang === 'si-latn') {
    title = cat === 'land' ? `${c} perch ${perches} ${cw} ${tw}` : `${c} kamara ${beds} ${cw} ${tw}`;
    description = cat === 'land'
      ? `Perch ${perches} his ${cw}. Pahadili oppu. Pradhana parata asannai. Wathura saha light thiyenawa.`
      : `Nidana kamara ${beds}, bathroom 2, parking thiyenawa. ${c} niskalanka pradeshayak. ${type === 'rent' ? 'Masa 6 advance.' : 'Pahadili oppu.'}`;
  } else {
    title = cat === 'land' ? `${c} ${perches} perch ${cw} ${tw}` : `${c} ${beds} room ${cw} ${tw}`;
    description = cat === 'land'
      ? `${perches} perch ${cw}. Thelivana uruthi. Main road arugil. Thanni current undu.`
      : `${beds} padukkai arai, 2 bathroom, parking undu. Amaithiyana idam. ${type === 'rent' ? '6 matha advance.' : 'Thelivana uruthi.'}`;
  }
  return {
    title, description, group: 'property', category: cat, brand: null, model: null, city,
    adType: type, year: null, mileage: null, fuel: null,
    price: type === 'rent' ? int(25, 250) * 1000 : int(2000, 90000) * 1000,
  };
}

function electronicsAd(lang) {
  const m = weighted(modelsByGroup.electronics);
  const cat = m[0];
  const city = pick(CITIES);
  const c = cityName(city, lang);
  const bm = brandModel(m, lang);
  const cw = catWord(cat, lang);
  const sale = adTypeWord('sale', lang);
  const storage = pick([64, 128, 256, 512]);
  const extra = cat === 'tv' ? '' : ` ${storage}GB`;
  let title, description;
  if (lang === 'en') {
    title = `${bm}${extra}`;
    description = `${chance(0.5) ? 'Used' : 'Brand new'} ${bm}${extra}. ${chance(0.5) ? `Genuine ${cw}, ` : ''}no scratches, with box and charger. ${c}.`;
  } else if (lang === 'si') {
    title = chance(0.5) ? `${bm}${extra} ${sale}` : `${bm}${extra} ${cw} ${sale}`;
    description = `${cw} හොඳ තත්ත්වයේ පවතී. සීරීම් නැත. පෙට්ටිය සහ චාජරය සමඟ. ${c}.`;
  } else if (lang === 'ta') {
    title = chance(0.5) ? `${bm}${extra} ${sale}` : `${bm}${extra} ${cw} ${sale}`;
    description = `${cw} நல்ல நிலையில் உள்ளது. கீறல்கள் இல்லை. பெட்டி மற்றும் சார்ஜருடன். ${c}.`;
  } else if (lang === 'si-latn') {
    title = chance(0.5) ? `${bm}${extra} ${sale}` : `${bm}${extra} ${cw} ${sale}`;
    description = `${cw} honda thathwaye. Scratch na. Box ekai charger ekai thiyenawa. ${c}.`;
  } else {
    title = chance(0.5) ? `${bm}${extra} ${sale}` : `${bm}${extra} ${cw} ${sale}`;
    description = `${cw} nalla nilaiyil. Scratch illai. Box charger undu. ${c}.`;
  }
  return {
    title, description, group: 'electronics', category: cat, brand: m[1], model: m[2], city,
    adType: 'sale', year: null, mileage: null, fuel: null,
    price: (cat === 'phone' ? int(25, 450) : cat === 'laptop' ? int(60, 650) : int(40, 400)) * 1000,
  };
}

const ads = [];
for (let i = 1; i <= COUNT; i++) {
  const lang = weighted(LANGS);
  const group = weighted(GROUP_MIX);
  const a = group === 'vehicles' ? vehicleAd(lang) : group === 'property' ? propertyAd(lang) : electronicsAd(lang);
  const city = a.city;
  const cat = CATEGORIES[a.category];
  const grp = GROUPS[a.group];
  ads.push({
    id: String(i),
    lang,
    title: a.title,
    description: a.description,
    group: a.group,
    group_labels: [grp.en, grp.si, grp.ta],
    category: a.category,
    category_labels: [cat.en, cat.si, cat.ta],
    brand: a.brand ?? 'none',
    brand_labels: a.brand ? BRANDS[a.brand] : [],
    model: a.model ?? 'none',
    city: city[0],
    district: city[1],
    city_labels: [city[2], city[3], city[4]],
    ad_type: a.adType,
    ad_type_labels: [AD_TYPE[a.adType].en, AD_TYPE[a.adType].si, AD_TYPE[a.adType].ta],
    fuel: a.fuel ?? 'none',
    year: a.year ?? 0,
    mileage: a.mileage ?? 0,
    price: a.price,
    published_at: 1795000000 - int(0, 60 * 86400),
  });
}

mkdirSync(new URL('./data/', import.meta.url), { recursive: true });
writeFileSync(new URL('./data/ads.json', import.meta.url), JSON.stringify(ads));

const by = (k) => ads.reduce((o, a) => ((o[a[k]] = (o[a[k]] || 0) + 1), o), {});
console.log(`ads: ${ads.length}`);
console.log('by lang:', by('lang'));
console.log('by group:', by('group'));
console.log('by category:', by('category'));
for (const l of ['en', 'si', 'ta', 'si-latn', 'ta-latn']) {
  const s = ads.filter((a) => a.lang === l).slice(0, 2);
  for (const a of s) console.log(`[${l}] ${a.title}\n      ${a.description}`);
}
