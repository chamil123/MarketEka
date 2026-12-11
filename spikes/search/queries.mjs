// The relevance test set. `want` says which ads are relevant: every listed
// field must equal the ad's field. Written by Claude; the Sinhala and Tamil
// queries and the "typo" forms need a native speaker's review.
const NFD = (s) => s.normalize('NFD');

export const QUERIES = [
  // --- English, spelled correctly
  ['en', 'toyota axio', { brand: 'toyota', model: 'axio' }],
  ['en', 'honda vezel', { brand: 'honda', model: 'vezel' }],
  ['en', 'suzuki wagon r', { brand: 'suzuki', model: 'wagonr' }],
  ['en', 'perodua axia', { brand: 'perodua', model: 'axia' }],
  ['en', 'bajaj three wheeler', { brand: 'bajaj', category: 'threewheeler' }],
  ['en', 'land kandy', { category: 'land', city: 'kandy' }],
  ['en', 'house for rent nugegoda', { category: 'house', ad_type: 'rent', city: 'nugegoda' }],
  ['en', 'apartment colombo', { category: 'apartment', city: 'colombo' }],
  ['en', 'iphone 13', { model: 'iphone 13' }],
  ['en', 'samsung galaxy a54', { model: 'galaxy a54' }],
  ['en', 'dell laptop', { brand: 'dell', category: 'laptop' }],
  ['en', 'vehicle', { group: 'vehicles' }],
  ['en', 'car', { category: 'car' }],
  ['en', 'motorbike gampaha', { category: 'motorbike', city: 'gampaha' }],

  // --- English with typing mistakes
  ['en-typo', 'toyta axio', { brand: 'toyota', model: 'axio' }],
  ['en-typo', 'tyota prius', { brand: 'toyota', model: 'prius' }],
  ['en-typo', 'hnda vezel', { brand: 'honda', model: 'vezel' }],
  ['en-typo', 'suzki alto', { brand: 'suzuki', model: 'alto' }],
  ['en-typo', 'nisan leaf', { brand: 'nissan', model: 'leaf' }],
  ['en-typo', 'bajaj pulser', { brand: 'bajaj', model: 'pulsar' }],
  ['en-typo', 'samsng galaxy', { brand: 'samsung', category: 'phone' }],
  ['en-typo', 'iphon 13', { model: 'iphone 13' }],
  ['en-typo', 'laptp dell', { brand: 'dell', category: 'laptop' }],
  ['en-typo', 'aparment colombo', { category: 'apartment', city: 'colombo' }],

  // --- Sinhala script, spelled correctly
  ['si', 'වාහන', { group: 'vehicles' }],
  ['si', 'කාර්', { category: 'car' }],
  ['si', 'ඉඩම', { category: 'land' }],
  ['si', 'ඉඩම්', { category: 'land' }],
  ['si', 'නිවස', { category: 'house' }],
  ['si', 'ත්‍රී වීලර්', { category: 'threewheeler' }],
  ['si', 'යතුරුපැදි', { category: 'motorbike' }],
  ['si', 'ෆෝන්', { category: 'phone' }],
  ['si', 'ජංගම දුරකථන', { category: 'phone' }],
  ['si', 'ලැප්ටොප්', { category: 'laptop' }],
  ['si', 'ඉඩම මහනුවර', { category: 'land', city: 'kandy' }],
  ['si', 'මීගමුව ඉඩම්', { category: 'land', city: 'negombo' }],
  ['si', 'කුලියට නිවස', { category: 'house', ad_type: 'rent' }],
  ['si', 'ටොයොටා ඇක්සියෝ', { brand: 'toyota', model: 'axio' }],
  ['si', 'හොන්ඩා', { brand: 'honda' }],

  // --- Sinhala script with likely mistakes (missing vowel sign, similar letter, no joiner)
  ['si-typo', 'වහන', { group: 'vehicles' }],                      // missing ා
  ['si-typo', 'ත්රී වීලර්', { category: 'threewheeler' }],          // no zero-width joiner
  ['si-typo', 'ත්‍රි වීලර්', { category: 'threewheeler' }],         // short i
  ['si-typo', 'ඉඩම මහණුවර', { category: 'land', city: 'kandy' }],  // ණ for න
  ['si-typo', 'කුළියට නිවස', { category: 'house', ad_type: 'rent' }], // ළ for ල
  ['si-typo', 'යතුරු පැදි', { category: 'motorbike' }],              // split in two
  ['si-typo', 'ලැප්ටොප', { category: 'laptop' }],                   // missing hal
  ['si-typo', 'ටොයෝටා', { brand: 'toyota' }],                      // long o
  ['si-typo', 'දුරකතන', { category: 'phone' }],                    // ත for ථ
  ['si-typo', 'නිවසා', { category: 'house' }],                      // extra vowel sign

  // --- Tamil script, spelled correctly
  ['ta', 'வாகனம்', { group: 'vehicles' }],
  ['ta', 'கார்', { category: 'car' }],
  ['ta', 'வீடு', { category: 'house' }],
  ['ta', 'காணி', { category: 'land' }],
  ['ta', 'கைபேசி', { category: 'phone' }],
  ['ta', 'முச்சக்கர வண்டி', { category: 'threewheeler' }],
  ['ta', 'மோட்டார் சைக்கிள்', { category: 'motorbike' }],
  ['ta', 'வீடு வாடகைக்கு', { category: 'house', ad_type: 'rent' }],
  ['ta', 'காணி கண்டி', { category: 'land', city: 'kandy' }],
  ['ta', 'கொழும்பு வீடு', { category: 'house', city: 'colombo' }],
  ['ta', 'டொயோட்டா', { brand: 'toyota' }],

  // --- Tamil script with likely mistakes
  ['ta-typo', 'விடு', { category: 'house' }],                       // short i
  ['ta-typo', 'கானி', { category: 'land' }],                        // ன for ண
  ['ta-typo', 'வாகணம்', { group: 'vehicles' }],                     // ண for ன
  ['ta-typo', 'வீடு வாடகைகு', { category: 'house', ad_type: 'rent' }], // missing க்
  ['ta-typo', 'கொளும்பு வீடு', { category: 'house', city: 'colombo' }], // ள for ழ
  ['ta-typo', 'கைபேசீ', { category: 'phone' }],                     // long i
  ['ta-typo', 'மோட்டர் சைக்கிள்', { category: 'motorbike' }],        // short a
  ['ta-typo', NFD('மோட்டார் சைக்கிள்'), { category: 'motorbike' }],  // decomposed Unicode
  ['ta-typo', NFD('கொழும்பு வீடு'), { category: 'house', city: 'colombo' }],

  // --- Sinhala typed in Latin letters
  ['si-latn', 'wahana', { group: 'vehicles' }],
  ['si-latn', 'vahana', { group: 'vehicles' }],
  ['si-latn', 'idam', { category: 'land' }],
  ['si-latn', 'idama', { category: 'land' }],
  ['si-latn', 'gedara', { category: 'house' }],
  ['si-latn', 'niwasa', { category: 'house' }],
  ['si-latn', 'kuliyata gedara', { category: 'house', ad_type: 'rent' }],
  ['si-latn', 'idam mahanuwara', { category: 'land', city: 'kandy' }],
  ['si-latn', 'nuwara idam', { category: 'land', city: 'kandy' }],
  ['si-latn', 'meegamuwa gedara', { category: 'house', city: 'negombo' }],
  ['si-latn', 'three wheel', { category: 'threewheeler' }],
  ['si-latn', 'wikinimata idam', { category: 'land', ad_type: 'sale' }],
  ['si-latn', 'toyota axio wikinimata', { brand: 'toyota', model: 'axio' }],
  ['si-latn', 'yathurupadi', { category: 'motorbike' }],

  // --- Tamil typed in Latin letters
  ['ta-latn', 'veedu', { category: 'house' }],
  ['ta-latn', 'kaani', { category: 'land' }],
  ['ta-latn', 'vaganam', { group: 'vehicles' }],
  ['ta-latn', 'vadagaikku veedu', { category: 'house', ad_type: 'rent' }],
  ['ta-latn', 'kandy kaani', { category: 'land', city: 'kandy' }],
  ['ta-latn', 'kolumbu veedu', { category: 'house', city: 'colombo' }],
  ['ta-latn', 'vitpanaikku car', { category: 'car' }],
].map(([set, q, want]) => ({ set, q, want }));

export const SETS = ['en', 'en-typo', 'si', 'si-typo', 'ta', 'ta-typo', 'si-latn', 'ta-latn'];

export function isRelevant(ad, want) {
  return Object.entries(want).every(([k, v]) => ad[k] === v);
}
