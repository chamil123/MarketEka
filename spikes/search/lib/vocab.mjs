// Vocabulary for the synthetic ads. Written by Claude, NOT yet reviewed by
// native Sinhala or Tamil speakers (that review is K-0-12 / K-0-13).
// Each label set: en, si, ta, plus romanised forms people type (siLatn, taLatn).

export const GROUPS = {
  vehicles: { en: 'Vehicles', si: 'වාහන', ta: 'வாகனம்', siLatn: ['wahana', 'vahana'], taLatn: ['vaganam', 'vahanam'] },
  property: { en: 'Property', si: 'දේපළ', ta: 'சொத்து', siLatn: ['depala'], taLatn: ['sothu'] },
  electronics: { en: 'Electronics', si: 'ඉලෙක්ට්‍රොනික', ta: 'மின்னணு', siLatn: ['electronic'], taLatn: ['electronics'] },
};

// forms: how the word appears inside ad text (inflected forms included on purpose)
export const CATEGORIES = {
  car: {
    group: 'vehicles', en: 'Car', si: 'කාර්', ta: 'கார்',
    enForms: ['car'], siForms: ['කාර් එක', 'කාර් රථය', 'මෝටර් රථය'], taForms: ['கார்'],
    siLatn: ['car eka', 'car'], taLatn: ['car'],
  },
  van: {
    group: 'vehicles', en: 'Van', si: 'වෑන්', ta: 'வேன்',
    enForms: ['van'], siForms: ['වෑන් එක', 'වෑන් රථය'], taForms: ['வேன்'],
    siLatn: ['van eka'], taLatn: ['van'],
  },
  motorbike: {
    group: 'vehicles', en: 'Motorbike', si: 'යතුරුපැදි', ta: 'மோட்டார் சைக்கிள்',
    enForms: ['motorbike', 'bike', 'motorcycle'], siForms: ['යතුරුපැදිය', 'බයික් එක', 'යතුරුපැදි'], taForms: ['மோட்டார் சைக்கிள்', 'பைக்'],
    siLatn: ['bike eka', 'yathurupadiya'], taLatn: ['bike', 'motor cycle'],
  },
  threewheeler: {
    group: 'vehicles', en: 'Three Wheeler', si: 'ත්‍රී වීලර්', ta: 'முச்சக்கர வண்டி',
    enForms: ['three wheeler', 'three-wheeler', 'tuk tuk'], siForms: ['ත්‍රී වීලර් එක', 'ත්‍රිරෝද රථය', 'ත්‍රී වීල් එක'], taForms: ['முச்சக்கர வண்டி', 'ஆட்டோ'],
    siLatn: ['three wheel eka', 'threewheel eka'], taLatn: ['auto', 'three wheeler'],
  },
  land: {
    group: 'property', en: 'Land', si: 'ඉඩම්', ta: 'காணி',
    enForms: ['land'], siForms: ['ඉඩම', 'ඉඩමක්', 'ඉඩම්'], taForms: ['காணி'],
    siLatn: ['idama', 'idamak', 'idam'], taLatn: ['kaani', 'kani'],
  },
  house: {
    group: 'property', en: 'House', si: 'නිවාස', ta: 'வீடு',
    enForms: ['house', 'home'], siForms: ['නිවස', 'නිවසක්', 'ගෙයක්', 'ගෙදර'], taForms: ['வீடு'],
    siLatn: ['gedara', 'gedarak', 'niwasa', 'niwasak'], taLatn: ['veedu', 'vidu'],
  },
  apartment: {
    group: 'property', en: 'Apartment', si: 'මහල් නිවාස', ta: 'அடுக்குமாடி',
    enForms: ['apartment', 'flat'], siForms: ['මහල් නිවාසයක්', 'ඇපාර්ට්මන්ට් එකක්'], taForms: ['அடுக்குமாடி வீடு', 'அபார்ட்மெண்ட்'],
    siLatn: ['apartment ekak'], taLatn: ['apartment'],
  },
  phone: {
    group: 'electronics', en: 'Mobile Phone', si: 'ජංගම දුරකථන', ta: 'கைபேசி',
    enForms: ['phone', 'mobile phone'], siForms: ['ෆෝන් එක', 'ජංගම දුරකථනය', 'ෆෝන්'], taForms: ['போன்', 'கைபேசி'],
    siLatn: ['phone eka'], taLatn: ['phone'],
  },
  laptop: {
    group: 'electronics', en: 'Laptop', si: 'ලැප්ටොප්', ta: 'மடிக்கணினி',
    enForms: ['laptop'], siForms: ['ලැප්ටොප් එක', 'ලැප්ටොප්'], taForms: ['லேப்டாப்', 'மடிக்கணினி'],
    siLatn: ['laptop eka'], taLatn: ['laptop'],
  },
  tv: {
    group: 'electronics', en: 'TV', si: 'රූපවාහිනී', ta: 'தொலைக்காட்சி',
    enForms: ['tv', 'television'], siForms: ['ටීවී එක', 'රූපවාහිනිය'], taForms: ['டிவி', 'தொலைக்காட்சி'],
    siLatn: ['tv eka'], taLatn: ['tv'],
  },
};

// [brandId, en, si, ta]
export const BRANDS = {
  toyota: ['Toyota', 'ටොයොටා', 'டொயோட்டா'],
  honda: ['Honda', 'හොන්ඩා', 'ஹோண்டா'],
  suzuki: ['Suzuki', 'සුසුකි', 'சுசுகி'],
  nissan: ['Nissan', 'නිසාන්', 'நிசான்'],
  mitsubishi: ['Mitsubishi', 'මිට්සුබිෂි', 'மிட்சுபிஷி'],
  perodua: ['Perodua', 'පෙරොඩුවා', 'பெரோடுவா'],
  micro: ['Micro', 'මයික්‍රෝ', 'மைக்ரோ'],
  bajaj: ['Bajaj', 'බජාජ්', 'பஜாஜ்'],
  tvs: ['TVS', 'ටීවීඑස්', 'டிவிஎஸ்'],
  yamaha: ['Yamaha', 'යමහා', 'யமஹா'],
  hero: ['Hero', 'හීරෝ', 'ஹீரோ'],
  apple: ['Apple', 'ඇපල්', 'ஆப்பிள்'],
  samsung: ['Samsung', 'සැම්සුන්ග්', 'சாம்சங்'],
  xiaomi: ['Xiaomi', 'ෂාඕමි', 'சியோமி'],
  huawei: ['Huawei', 'හුවාවේ', 'ஹுவாவே'],
  oppo: ['Oppo', 'ඔප්පෝ', 'ஒப்போ'],
  nokia: ['Nokia', 'නොකියා', 'நோக்கியா'],
  hp: ['HP', 'එච්පී', 'எச்பி'],
  dell: ['Dell', 'ඩෙල්', 'டெல்'],
  lenovo: ['Lenovo', 'ලෙනොවෝ', 'லெனோவா'],
  asus: ['Asus', 'ඒසුස්', 'ஆசஸ்'],
  lg: ['LG', 'එල්ජී', 'எல்ஜி'],
  sony: ['Sony', 'සෝනි', 'சோனி'],
  singer: ['Singer', 'සිංගර්', 'சிங்கர்'],
};

// [category, brand, modelId, en, si, ta, weight]
export const MODELS = [
  ['car', 'toyota', 'axio', 'Axio', 'ඇක්සියෝ', 'ஆக்சியோ', 6],
  ['car', 'toyota', 'premio', 'Premio', 'ප්‍රීමියෝ', 'பிரீமியோ', 5],
  ['car', 'toyota', 'aqua', 'Aqua', 'ඇක්වා', 'அக்வா', 6],
  ['car', 'toyota', 'vitz', 'Vitz', 'විට්ස්', 'விட்ஸ்', 6],
  ['car', 'toyota', 'prius', 'Prius', 'ප්‍රියස්', 'பிரியஸ்', 4],
  ['car', 'toyota', 'corolla', 'Corolla', 'කොරොල්ලා', 'கொரோலா', 4],
  ['car', 'toyota', 'allion', 'Allion', 'ඇලියන්', 'அலியன்', 3],
  ['van', 'toyota', 'hiace', 'Hiace', 'හයිඒස්', 'ஹைஏஸ்', 4],
  ['car', 'honda', 'vezel', 'Vezel', 'වෙසල්', 'வெசல்', 6],
  ['car', 'honda', 'fit', 'Fit', 'ෆිට්', 'ஃபிட்', 5],
  ['car', 'honda', 'civic', 'Civic', 'සිවික්', 'சிவிக்', 4],
  ['car', 'honda', 'grace', 'Grace', 'ග්‍රේස්', 'கிரேஸ்', 3],
  ['car', 'suzuki', 'alto', 'Alto', 'ඇල්ටෝ', 'ஆல்டோ', 7],
  ['car', 'suzuki', 'wagonr', 'Wagon R', 'වැගන් ආර්', 'வேகன் ஆர்', 7],
  ['car', 'suzuki', 'swift', 'Swift', 'ස්විෆ්ට්', 'ஸ்விஃப்ட்', 4],
  ['van', 'suzuki', 'every', 'Every', 'එව්රි', 'எவ்ரி', 3],
  ['car', 'nissan', 'leaf', 'Leaf', 'ලීෆ්', 'லீஃப்', 4],
  ['car', 'nissan', 'sunny', 'Sunny', 'සනී', 'சன்னி', 3],
  ['car', 'nissan', 'xtrail', 'X-Trail', 'එක්ස්-ට්‍රේල්', 'எக்ஸ்-ட்ரெயில்', 3],
  ['van', 'nissan', 'caravan', 'Caravan', 'කැරවන්', 'கேரவன்', 3],
  ['car', 'mitsubishi', 'lancer', 'Lancer', 'ලාන්සර්', 'லான்சர்', 3],
  ['car', 'mitsubishi', 'montero', 'Montero', 'මොන්ටෙරෝ', 'மொன்டெரோ', 2],
  ['car', 'perodua', 'axia', 'Axia', 'ඇක්සියා', 'ஆக்சியா', 3],
  ['car', 'micro', 'panda', 'Panda', 'පැන්ඩා', 'பாண்டா', 3],
  ['threewheeler', 'bajaj', 're', 'RE', 'ආර්ඊ', 'ஆர்இ', 8],
  ['threewheeler', 'tvs', 'king', 'King', 'කිං', 'கிங்', 4],
  ['motorbike', 'bajaj', 'pulsar', 'Pulsar', 'පල්සර්', 'பல்சர்', 6],
  ['motorbike', 'bajaj', 'discover', 'Discover', 'ඩිස්කවර්', 'டிஸ்கவர்', 5],
  ['motorbike', 'bajaj', 'ct100', 'CT100', 'සීටී 100', 'சிடி 100', 5],
  ['motorbike', 'tvs', 'apache', 'Apache', 'අපාචි', 'அப்பாச்சி', 4],
  ['motorbike', 'yamaha', 'fz', 'FZ', 'එෆ්සෙඩ්', 'எஃப்இசட்', 4],
  ['motorbike', 'yamaha', 'rayzr', 'Ray ZR', 'රේ සෙඩ්ආර්', 'ரே இசட்ஆர்', 3],
  ['motorbike', 'hero', 'splendor', 'Splendor', 'ස්ප්ලෙන්ඩර්', 'ஸ்ப்ளெண்டர்', 3],
  ['motorbike', 'honda', 'dio', 'Dio', 'ඩියෝ', 'டியோ', 6],
  ['motorbike', 'honda', 'hornet', 'Hornet', 'හෝනට්', 'ஹார்னெட்', 3],
  ['phone', 'apple', 'iphone 11', 'iPhone 11', 'අයිෆෝන් 11', 'ஐபோன் 11', 4],
  ['phone', 'apple', 'iphone 12', 'iPhone 12', 'අයිෆෝන් 12', 'ஐபோன் 12', 4],
  ['phone', 'apple', 'iphone 13', 'iPhone 13', 'අයිෆෝන් 13', 'ஐபோன் 13', 5],
  ['phone', 'apple', 'iphone 14', 'iPhone 14', 'අයිෆෝන් 14', 'ஐபோன் 14', 4],
  ['phone', 'apple', 'iphone 15', 'iPhone 15', 'අයිෆෝන් 15', 'ஐபோன் 15', 4],
  ['phone', 'samsung', 'galaxy a15', 'Galaxy A15', 'ගැලැක්සි A15', 'கேலக்ஸி A15', 5],
  ['phone', 'samsung', 'galaxy a54', 'Galaxy A54', 'ගැලැක්සි A54', 'கேலக்ஸி A54', 5],
  ['phone', 'samsung', 'galaxy s23', 'Galaxy S23', 'ගැලැක්සි S23', 'கேலக்ஸி S23', 4],
  ['phone', 'samsung', 'galaxy s24', 'Galaxy S24', 'ගැලැක්සි S24', 'கேலக்ஸி S24', 4],
  ['phone', 'xiaomi', 'redmi note 12', 'Redmi Note 12', 'රෙඩ්මි නෝට් 12', 'ரெட்மி நோட் 12', 5],
  ['phone', 'xiaomi', 'redmi note 13', 'Redmi Note 13', 'රෙඩ්මි නෝට් 13', 'ரெட்மி நோட் 13', 5],
  ['phone', 'huawei', 'nova 9', 'Nova 9', 'නෝවා 9', 'நோவா 9', 3],
  ['phone', 'oppo', 'a78', 'A78', 'A78', 'A78', 3],
  ['phone', 'nokia', 'c32', 'C32', 'C32', 'C32', 2],
  ['laptop', 'hp', 'pavilion', 'Pavilion', 'පැවිලියන්', 'பெவிலியன்', 4],
  ['laptop', 'dell', 'inspiron', 'Inspiron', 'ඉන්ස්පිරෝන්', 'இன்ஸ்பிரான்', 4],
  ['laptop', 'dell', 'latitude', 'Latitude', 'ලැටිටියුඩ්', 'லேட்டிட்யூட்', 3],
  ['laptop', 'lenovo', 'thinkpad', 'ThinkPad', 'තින්ක්පෑඩ්', 'திங்க்பேட்', 4],
  ['laptop', 'asus', 'vivobook', 'VivoBook', 'විවෝබුක්', 'விவோபுக்', 3],
  ['laptop', 'apple', 'macbook air', 'MacBook Air', 'මැක්බුක් එයාර්', 'மேக்புக் ஏர்', 3],
  ['tv', 'samsung', 'smart tv 43', '43" Smart TV', 'අඟල් 43 ස්මාර්ට් ටීවී', '43 அங்குல ஸ்மார்ட் டிவி', 3],
  ['tv', 'lg', 'smart tv 55', '55" Smart TV', 'අඟල් 55 ස්මාර්ට් ටීවී', '55 அங்குல ஸ்மார்ட் டிவி', 3],
  ['tv', 'sony', 'bravia 50', 'Bravia 50"', 'බ්‍රාවියා අඟල් 50', 'பிராவியா 50 அங்குல', 2],
  ['tv', 'singer', 'led tv 32', '32" LED TV', 'අඟල් 32 LED ටීවී', '32 அங்குல LED டிவி', 3],
];

// [cityId, district, en, si, ta, siLatn[], taLatn[], taLocative|null]
export const CITIES = [
  ['colombo', 'Colombo', 'Colombo', 'කොළඹ', 'கொழும்பு', ['Colombo', 'Kolamba'], ['Colombo', 'Kolumbu'], 'கொழும்பில்'],
  ['dehiwala', 'Colombo', 'Dehiwala', 'දෙහිවල', 'தெஹிவளை', ['Dehiwala'], ['Dehiwala'], null],
  ['maharagama', 'Colombo', 'Maharagama', 'මහරගම', 'மஹரகம', ['Maharagama'], ['Maharagama'], null],
  ['nugegoda', 'Colombo', 'Nugegoda', 'නුගේගොඩ', 'நுகேகொடை', ['Nugegoda'], ['Nugegoda'], null],
  ['kottawa', 'Colombo', 'Kottawa', 'කොට්ටාව', 'கொட்டாவ', ['Kottawa'], ['Kottawa'], null],
  ['homagama', 'Colombo', 'Homagama', 'හෝමාගම', 'ஹோமாகம', ['Homagama'], ['Homagama'], null],
  ['gampaha', 'Gampaha', 'Gampaha', 'ගම්පහ', 'கம்பஹா', ['Gampaha'], ['Gampaha'], 'கம்பஹாவில்'],
  ['negombo', 'Gampaha', 'Negombo', 'මීගමුව', 'நீர்கொழும்பு', ['Negombo', 'Meegamuwa', 'Migamuwa'], ['Negombo', 'Neerkolumbu'], 'நீர்கொழும்பில்'],
  ['kadawatha', 'Gampaha', 'Kadawatha', 'කඩවත', 'கடவத்த', ['Kadawatha'], ['Kadawatha'], null],
  ['jaela', 'Gampaha', 'Ja-Ela', 'ජා-ඇල', 'ஜா-எல', ['Ja-Ela', 'Jaela'], ['Ja-Ela'], null],
  ['wattala', 'Gampaha', 'Wattala', 'වත්තල', 'வத்தளை', ['Wattala'], ['Wattala'], null],
  ['kiribathgoda', 'Gampaha', 'Kiribathgoda', 'කිරිබත්ගොඩ', 'கிரிபத்கொட', ['Kiribathgoda'], ['Kiribathgoda'], null],
  ['kandy', 'Kandy', 'Kandy', 'මහනුවර', 'கண்டி', ['Kandy', 'Mahanuwara', 'Nuwara'], ['Kandy'], 'கண்டியில்'],
  ['peradeniya', 'Kandy', 'Peradeniya', 'පේරාදෙණිය', 'பேராதனை', ['Peradeniya'], ['Peradeniya'], null],
  ['katugastota', 'Kandy', 'Katugastota', 'කටුගස්තොට', 'கட்டுகஸ்தோட்டை', ['Katugastota'], ['Katugastota'], null],
  ['gampola', 'Kandy', 'Gampola', 'ගම්පොල', 'கம்பளை', ['Gampola'], ['Gampola'], null],
];

export const AD_TYPE = {
  sale: { en: 'for sale', si: 'විකිණීමට', ta: 'விற்பனைக்கு', siLatn: ['wikinimata', 'vikinimata'], taLatn: ['vitpanaikku', 'virpanaikku'] },
  rent: { en: 'for rent', si: 'කුලියට', ta: 'வாடகைக்கு', siLatn: ['kuliyata'], taLatn: ['vadagaikku', 'vaadagaikku'] },
};

export const FUELS = ['Petrol', 'Hybrid', 'Diesel', 'Electric'];

// Extra spellings people type that never appear in a label: the staff-managed
// dictionary of the blueprint. Each line is one group of equivalent terms.
export const MANUAL_SYNONYMS = [
  ['vehicle', 'vehicles', 'wahana', 'vahana', 'wahanaya', 'වාහන', 'වාහනය', 'வாகனம்', 'vaganam', 'vahanam'],
  ['car', 'කාර්', 'கார்', 'මෝටර් රථය'],
  ['van', 'වෑන්', 'வேன்'],
  ['motorbike', 'bike', 'motorcycle', 'යතුරුපැදි', 'යතුරුපැදිය', 'බයික්', 'பைக்', 'yathurupadi', 'yathurupadiya'],
  ['three wheeler', 'threewheeler', 'three wheel', 'threewheel', 'tuk tuk', 'ත්‍රී වීලර්', 'ත්‍රී වීල්', 'ත්‍රිරෝද රථය', 'முச்சக்கர வண்டி', 'ஆட்டோ', 'auto'],
  ['land', 'ඉඩම', 'ඉඩම්', 'ඉඩමක්', 'idam', 'idama', 'idamak', 'காணி', 'kaani', 'kani'],
  ['house', 'home', 'නිවස', 'නිවසක්', 'නිවාස', 'ගෙදර', 'ගෙයක්', 'gedara', 'gedarak', 'niwasa', 'niwasak', 'வீடு', 'veedu', 'vidu'],
  ['apartment', 'flat', 'මහල් නිවාස', 'ඇපාර්ට්මන්ට්', 'அடுக்குமாடி', 'அபார்ட்மெண்ட்'],
  ['phone', 'mobile', 'mobile phone', 'ෆෝන්', 'ජංගම දුරකථන', 'ජංගම දුරකථනය', 'போன்', 'கைபேசி'],
  ['laptop', 'ලැප්ටොප්', 'லேப்டாப்', 'மடிக்கணினி'],
  ['tv', 'television', 'ටීවී', 'රූපවාහිනී', 'රූපවාහිනිය', 'டிவி', 'தொலைக்காட்சி'],
  ['sale', 'විකිණීමට', 'wikinimata', 'vikinimata', 'விற்பனைக்கு', 'vitpanaikku', 'virpanaikku'],
  ['rent', 'කුලියට', 'kuliyata', 'வாடகைக்கு', 'vadagaikku', 'vaadagaikku'],
  ['kandy', 'මහනුවර', 'mahanuwara', 'nuwara', 'கண்டி'],
  ['negombo', 'මීගමුව', 'meegamuwa', 'migamuwa', 'நீர்கொழும்பு', 'neerkolumbu'],
  ['colombo', 'කොළඹ', 'kolamba', 'கொழும்பு', 'kolumbu'],
];
