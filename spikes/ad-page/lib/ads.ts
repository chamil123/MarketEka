'use cache';
// Mock of the Laravel API. In production these are fetch() calls to /api/v1,
// cached and revalidated by tag when an ad changes.
import type { Locale } from './dict';

type L10n = Record<Locale, string>;
export type Fact = { label: L10n; value: L10n; key?: boolean };
export type Ad = {
  id: number;
  slug: string;
  textLang: Locale; // language the seller wrote in
  title: string;
  description: string;
  price: number;
  negotiable: boolean;
  place: L10n;
  category: 'vehicle' | 'property';
  categoryPath: L10n[];
  postedAt: string;
  expiresAt: string;
  photos: number[]; // image indexes in /public/img
  facts: Fact[];
  seller: { name: string; memberSince: string; liveAds: number; phoneMasked: string; phone: string };
};

const same = (v: string): L10n => ({ en: v, si: v, ta: v });

const ADS: Ad[] = [
  {
    id: 1001, slug: 'toyota-axio-g-grade-2017-1001', textLang: 'en',
    title: 'Toyota Axio G Grade 2017',
    description: 'Toyota Axio G Grade, 2017 manufactured and 2018 registered. First owner, 62,000 km with full service records at the agent. Hybrid, auto, push start, reverse camera, alloy wheels. Accident free. No brokers please. The vehicle can be inspected in Colombo 5 on weekends.',
    price: 9450000, negotiable: true,
    place: { en: 'Colombo 5', si: 'කොළඹ 5', ta: 'கொழும்பு 5' },
    category: 'vehicle',
    categoryPath: [{ en: 'Vehicles', si: 'වාහන', ta: 'வாகனங்கள்' }, { en: 'Cars', si: 'කාර්', ta: 'கார்கள்' }, same('Toyota'), same('Axio')],
    postedAt: '2026-11-26', expiresAt: '2027-01-24', photos: [0, 1, 2, 3, 4, 5, 6, 7],
    facts: [
      { key: true, label: { en: 'Year', si: 'වර්ෂය', ta: 'ஆண்டு' }, value: same('2017') },
      { key: true, label: { en: 'Mileage', si: 'ධාවනය', ta: 'ஓடிய தூரம்' }, value: { en: '62,000 km', si: 'කි.මී. 62,000', ta: '62,000 கி.மீ.' } },
      { key: true, label: { en: 'Fuel', si: 'ඉන්ධන', ta: 'எரிபொருள்' }, value: { en: 'Hybrid', si: 'හයිබ්‍රිඩ්', ta: 'ஹைப்ரிட்' } },
      { key: true, label: { en: 'Gear', si: 'ගියර්', ta: 'கியர்' }, value: { en: 'Automatic', si: 'ස්වයංක්‍රීය', ta: 'தானியங்கி' } },
      { key: true, label: { en: 'Engine', si: 'එන්ජිම', ta: 'இயந்திரம்' }, value: same('1500 cc') },
      { key: true, label: { en: 'Registered owner', si: 'ලියාපදිංචි අයිතිකරු', ta: 'பதிவு செய்யப்பட்ட உரிமையாளர்' }, value: { en: 'Yes', si: 'ඔව්', ta: 'ஆம்' } },
      { label: { en: 'Brand', si: 'වෙළඳ නාමය', ta: 'வர்த்தக நாமம்' }, value: same('Toyota') },
      { label: { en: 'Model', si: 'මාදිලිය', ta: 'மாடல்' }, value: same('Axio') },
      { label: { en: 'Condition', si: 'තත්ත්වය', ta: 'நிலை' }, value: { en: 'Used', si: 'භාවිත කළ', ta: 'பயன்படுத்தியது' } },
      { label: { en: 'Body type', si: 'බඳ වර්ගය', ta: 'உடல் வகை' }, value: { en: 'Saloon', si: 'සැලූන්', ta: 'சலூன்' } },
    ],
    seller: { name: 'Chathura P.', memberSince: '2026-03', liveAds: 2, phoneMasked: '077 123 ••••', phone: '077 123 4567' },
  },
  {
    id: 1002, slug: 'kadawatha-perch-12-idama-1002', textLang: 'si',
    title: 'කඩවත පර්චස් 12 ඉඩමක් විකිණීමට',
    description: 'කඩවත නගරයට කි.මී. 1.5 ක් දුරින් පිහිටි පර්චස් 12 ක හිස් ඉඩමක්. පැහැදිලි ඔප්පු, අඩි 20 පාර, ජලය සහ විදුලිය ඇත. අධිවේගී මාර්ග පිවිසුමට විනාඩි 5 යි. බැංකු ණය සඳහා සුදුසුයි. තැරැව්කරුවන් අවශ්‍ය නැත. සති අන්තයේ ඉඩම බැලීමට හැකිය.',
    price: 14400000, negotiable: true,
    place: { en: 'Kadawatha', si: 'කඩවත', ta: 'கடவத்த' },
    category: 'property',
    categoryPath: [{ en: 'Property', si: 'දේපළ', ta: 'சொத்து' }, { en: 'Land', si: 'ඉඩම්', ta: 'காணி' }],
    postedAt: '2026-11-25', expiresAt: '2027-01-23', photos: [2, 3, 4, 5, 6],
    facts: [
      { key: true, label: { en: 'Land size', si: 'ඉඩමේ ප්‍රමාණය', ta: 'காணியின் அளவு' }, value: { en: '12 perches', si: 'පර්චස් 12', ta: '12 பேர்ச்' } },
      { key: true, label: { en: 'Price per perch', si: 'පර්චසයක මිල', ta: 'ஒரு பேர்ச் விலை' }, value: { en: 'Rs. 1,200,000', si: 'රු. 1,200,000', ta: 'ரூ. 1,200,000' } },
      { key: true, label: { en: 'Advertised by', si: 'දැන්වීම පළ කළේ', ta: 'விளம்பரப்படுத்தியவர்' }, value: { en: 'Owner', si: 'අයිතිකරු', ta: 'உரிமையாளர்' } },
      { label: { en: 'Road access', si: 'මාර්ග පහසුකම්', ta: 'வீதி வசதி' }, value: { en: '20 ft', si: 'අඩි 20', ta: '20 அடி' } },
      { label: { en: 'Deed', si: 'ඔප්පුව', ta: 'உறுதி' }, value: { en: 'Clear', si: 'පැහැදිලි', ta: 'தெளிவானது' } },
    ],
    seller: { name: 'නිමල් එස්.', memberSince: '2026-06', liveAds: 1, phoneMasked: '071 555 ••••', phone: '071 555 0142' },
  },
  {
    id: 1003, slug: 'kandy-3-arai-veedu-vadagaikku-1003', textLang: 'ta',
    title: 'கண்டியில் 3 அறைகள் கொண்ட வீடு வாடகைக்கு',
    description: 'கண்டி நகரிலிருந்து 2 கி.மீ. தொலைவில் அமைதியான சூழலில் 3 படுக்கையறைகள், 2 குளியலறைகள் கொண்ட வீடு. வாகன தரிப்பிடம், தண்ணீர் மற்றும் மின்சார வசதி உண்டு. பாடசாலைகள் மற்றும் வைத்தியசாலைக்கு அருகில். 6 மாத முற்பணம் தேவை. சிறிய குடும்பத்திற்கு ஏற்றது.',
    price: 65000, negotiable: false,
    place: { en: 'Kandy', si: 'මහනුවර', ta: 'கண்டி' },
    category: 'property',
    categoryPath: [{ en: 'Property', si: 'දේපළ', ta: 'சொத்து' }, { en: 'Houses for rent', si: 'කුලියට නිවාස', ta: 'வாடகைக்கு வீடுகள்' }],
    postedAt: '2026-11-24', expiresAt: '2027-01-22', photos: [5, 6, 7, 0, 1, 2],
    facts: [
      { key: true, label: { en: 'Bedrooms', si: 'නිදන කාමර', ta: 'படுக்கையறைகள்' }, value: same('3') },
      { key: true, label: { en: 'Bathrooms', si: 'නාන කාමර', ta: 'குளியலறைகள்' }, value: same('2') },
      { key: true, label: { en: 'Advance', si: 'අත්තිකාරම', ta: 'முற்பணம்' }, value: { en: '6 months', si: 'මාස 6', ta: '6 மாதங்கள்' } },
      { label: { en: 'Parking', si: 'වාහන නැවැත්වීම', ta: 'வாகன தரிப்பிடம்' }, value: { en: 'Yes', si: 'ඇත', ta: 'உண்டு' } },
      { label: { en: 'Advertised by', si: 'දැන්වීම පළ කළේ', ta: 'விளம்பரப்படுத்தியவர்' }, value: { en: 'Owner', si: 'අයිතිකරු', ta: 'உரிமையாளர்' } },
    ],
    seller: { name: 'ரமேஷ் கே.', memberSince: '2026-08', liveAds: 1, phoneMasked: '076 987 ••••', phone: '076 987 6543' },
  },
];

export async function getAd(slug: string): Promise<Ad | null> {
  return ADS.find((a) => a.slug === slug) ?? null;
}

export async function listAds(): Promise<Ad[]> {
  return ADS;
}

export type SimilarAd = { slug: string; title: string; textLang: Locale; price: number; place: L10n; photo: number };

export async function getSimilar(slug: string): Promise<SimilarAd[]> {
  const others = ADS.filter((a) => a.slug !== slug);
  // six cards, as on the real page; the mock repeats the other two ads
  return Array.from({ length: 6 }, (_, i) => {
    const a = others[i % others.length];
    return { slug: a.slug, title: a.title, textLang: a.textLang, price: a.price + i * 50000, place: a.place, photo: 8 + i };
  });
}
