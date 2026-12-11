<?php

declare(strict_types=1);

namespace Tests\Support\Relevance;

/**
 * The relevance test set (K-3-05, SRC-01): what buyers type, and which ads answer it.
 *
 * Each query is [set, text, want]. An ad is relevant when every key of `want` matches it:
 * kind (car, van, motorbike, threewheeler, land, house, apartment, phone, laptop, tv), group
 * (vehicles, property, electronics), brand, model, place (its town or its district), ad_type.
 *
 * Sets: English spelled right and with typing mistakes; Sinhala and Tamil script, right and with
 * likely mistakes (a missing or wrong vowel sign, a similar letter, no joiner, decomposed
 * Unicode); Sinhala and Tamil in Latin letters; and queries that mix scripts.
 *
 * The first 90 are the Phase 0 spike's (spikes/search/queries.mjs). Written by Claude: the
 * Sinhala and Tamil queries and the mistakes need a native speaker's review [A].
 */
final class QuerySet
{
    public const array SETS = ['en', 'en-typo', 'si', 'si-typo', 'ta', 'ta-typo', 'si-latn', 'ta-latn', 'mixed'];

    /** @return list<array{0: string, 1: string, 2: array<string, string>}> */
    public static function all(): array
    {
        $nfd = static fn (string $s): string => (string) \Normalizer::normalize($s, \Normalizer::FORM_D);

        return [
            // --- English, spelled right
            ['en', 'toyota axio', ['brand' => 'toyota', 'model' => 'axio']],
            ['en', 'honda vezel', ['brand' => 'honda', 'model' => 'vezel']],
            ['en', 'suzuki wagon r', ['brand' => 'suzuki', 'model' => 'wagonr']],
            ['en', 'perodua axia', ['brand' => 'perodua', 'model' => 'axia']],
            ['en', 'bajaj three wheeler', ['brand' => 'bajaj', 'kind' => 'threewheeler']],
            ['en', 'land kandy', ['kind' => 'land', 'place' => 'kandy']],
            ['en', 'house for rent nugegoda', ['kind' => 'house', 'ad_type' => 'rent', 'place' => 'nugegoda']],
            ['en', 'apartment colombo', ['kind' => 'apartment', 'place' => 'colombo']],
            ['en', 'iphone 13', ['model' => 'iphone 13']],
            ['en', 'samsung galaxy a55', ['model' => 'galaxy a55']],
            ['en', 'dell laptop', ['brand' => 'dell', 'kind' => 'laptop']],
            ['en', 'vehicle', ['group' => 'vehicles']],
            ['en', 'car', ['kind' => 'car']],
            ['en', 'motorbike gampaha', ['kind' => 'motorbike', 'place' => 'gampaha']],
            ['en', 'toyota premio', ['brand' => 'toyota', 'model' => 'premio']],
            ['en', 'toyota vitz', ['brand' => 'toyota', 'model' => 'vitz']],
            ['en', 'honda fit', ['brand' => 'honda', 'model' => 'fit']],
            ['en', 'suzuki alto', ['brand' => 'suzuki', 'model' => 'alto']],
            ['en', 'nissan leaf', ['brand' => 'nissan', 'model' => 'leaf']],
            ['en', 'mitsubishi lancer', ['brand' => 'mitsubishi', 'model' => 'lancer']],
            ['en', 'micro panda', ['brand' => 'micro', 'model' => 'panda']],
            ['en', 'toyota hiace van', ['model' => 'hiace']],
            ['en', 'tvs king three wheeler', ['brand' => 'tvs', 'model' => 'king']],
            ['en', 'bajaj pulsar', ['brand' => 'bajaj', 'model' => 'pulsar']],
            ['en', 'yamaha fz', ['brand' => 'yamaha', 'model' => 'fz']],
            ['en', 'honda dio', ['brand' => 'honda', 'model' => 'dio']],
            ['en', 'hero splendor', ['brand' => 'hero', 'model' => 'splendor']],
            ['en', 'iphone 15', ['model' => 'iphone 15']],
            ['en', 'galaxy s24', ['model' => 'galaxy s24']],
            ['en', 'redmi note 13', ['model' => 'redmi note 13']],
            ['en', 'huawei nova 9', ['model' => 'nova 9']],
            ['en', 'hp laptop', ['brand' => 'hp', 'kind' => 'laptop']],
            ['en', 'lenovo thinkpad', ['brand' => 'lenovo', 'model' => 'thinkpad']],
            ['en', 'macbook air', ['model' => 'macbook air']],
            ['en', 'samsung tv', ['brand' => 'samsung', 'kind' => 'tv']],
            ['en', 'lg smart tv', ['brand' => 'lg', 'kind' => 'tv']],
            ['en', 'sony bravia', ['brand' => 'sony', 'kind' => 'tv']],
            ['en', 'land galle', ['kind' => 'land', 'place' => 'galle']],
            ['en', 'house jaffna', ['kind' => 'house', 'place' => 'jaffna']],
            ['en', 'house for rent kandy', ['kind' => 'house', 'ad_type' => 'rent', 'place' => 'kandy']],
            ['en', 'apartment for rent colombo', ['kind' => 'apartment', 'ad_type' => 'rent', 'place' => 'colombo']],
            ['en', 'land negombo', ['kind' => 'land', 'place' => 'negombo']],
            ['en', 'land for sale kurunegala', ['kind' => 'land', 'place' => 'kurunegala']],
            ['en', 'car kandy', ['kind' => 'car', 'place' => 'kandy']],
            ['en', 'van gampaha', ['kind' => 'van', 'place' => 'gampaha']],
            ['en', 'three wheeler negombo', ['kind' => 'threewheeler', 'place' => 'negombo']],
            ['en', 'phone galle', ['kind' => 'phone', 'place' => 'galle']],
            ['en', 'laptop colombo', ['kind' => 'laptop', 'place' => 'colombo']],
            ['en', 'toyota aqua colombo', ['model' => 'aqua', 'place' => 'colombo']],
            ['en', 'honda vezel colombo', ['model' => 'vezel', 'place' => 'colombo']],
            ['en', 'wagon r kandy', ['model' => 'wagonr', 'place' => 'kandy']],
            ['en', 'bike nugegoda', ['kind' => 'motorbike', 'place' => 'nugegoda']],
            ['en', 'flat dehiwala', ['kind' => 'apartment', 'place' => 'dehiwala']],
            ['en', 'house wellawatte', ['kind' => 'house', 'place' => 'colombo6']],
            ['en', 'land kottawa', ['kind' => 'land', 'place' => 'kottawa']],
            ['en', 'tuk tuk', ['kind' => 'threewheeler']],
            ['en', 'mobile phone', ['kind' => 'phone']],
            ['en', 'television', ['kind' => 'tv']],
            ['en', 'motorcycle', ['kind' => 'motorbike']],
            ['en', 'houses', ['kind' => 'house']],
            ['en', 'cars for sale', ['kind' => 'car']],

            // --- English with typing mistakes
            ['en-typo', 'toyta axio', ['brand' => 'toyota', 'model' => 'axio']],
            ['en-typo', 'tyota prius', ['brand' => 'toyota', 'model' => 'prius']],
            ['en-typo', 'hnda vezel', ['brand' => 'honda', 'model' => 'vezel']],
            ['en-typo', 'suzki alto', ['brand' => 'suzuki', 'model' => 'alto']],
            ['en-typo', 'nisan leaf', ['brand' => 'nissan', 'model' => 'leaf']],
            ['en-typo', 'bajaj pulser', ['brand' => 'bajaj', 'model' => 'pulsar']],
            ['en-typo', 'samsng galaxy', ['brand' => 'samsung', 'kind' => 'phone']],
            ['en-typo', 'iphon 13', ['model' => 'iphone 13']],
            ['en-typo', 'laptp dell', ['brand' => 'dell', 'kind' => 'laptop']],
            ['en-typo', 'aparment colombo', ['kind' => 'apartment', 'place' => 'colombo']],
            ['en-typo', 'toyota aquaa', ['model' => 'aqua']],
            ['en-typo', 'toyota premeo', ['model' => 'premio']],
            ['en-typo', 'honda vezal', ['model' => 'vezel']],
            ['en-typo', 'wagen r', ['model' => 'wagonr']],
            ['en-typo', 'bajaj pulsr', ['model' => 'pulsar']],
            ['en-typo', 'tvs apachi', ['model' => 'apache']],
            ['en-typo', 'iphne 14', ['model' => 'iphone 14']],
            ['en-typo', 'samsun tv', ['brand' => 'samsung', 'kind' => 'tv']],
            ['en-typo', 'lenovo thinkpd', ['model' => 'thinkpad']],
            ['en-typo', 'macbok air', ['model' => 'macbook air']],
            ['en-typo', 'hous kandy', ['kind' => 'house', 'place' => 'kandy']],
            ['en-typo', 'lnad galle', ['kind' => 'land', 'place' => 'galle']],
            ['en-typo', 'negambo land', ['kind' => 'land', 'place' => 'negombo']],
            ['en-typo', 'televison', ['kind' => 'tv']],
            ['en-typo', 'motorbik', ['kind' => 'motorbike']],
            ['en-typo', 'threewheler', ['kind' => 'threewheeler']],
            ['en-typo', 'mitsubshi lancer', ['model' => 'lancer']],
            ['en-typo', 'kurunagala land', ['kind' => 'land', 'place' => 'kurunegala']],

            // --- Sinhala script, spelled right
            ['si', 'වාහන', ['group' => 'vehicles']],
            ['si', 'කාර්', ['kind' => 'car']],
            ['si', 'ඉඩම', ['kind' => 'land']],
            ['si', 'ඉඩම්', ['kind' => 'land']],
            ['si', 'නිවස', ['kind' => 'house']],
            ['si', 'ත්‍රී වීලර්', ['kind' => 'threewheeler']],
            ['si', 'යතුරුපැදි', ['kind' => 'motorbike']],
            ['si', 'ෆෝන්', ['kind' => 'phone']],
            ['si', 'ජංගම දුරකථන', ['kind' => 'phone']],
            ['si', 'ලැප්ටොප්', ['kind' => 'laptop']],
            ['si', 'ඉඩම මහනුවර', ['kind' => 'land', 'place' => 'kandy']],
            ['si', 'මීගමුව ඉඩම්', ['kind' => 'land', 'place' => 'negombo']],
            ['si', 'කුලියට නිවස', ['kind' => 'house', 'ad_type' => 'rent']],
            ['si', 'ටොයොටා ඇක්සියෝ', ['brand' => 'toyota', 'model' => 'axio']],
            ['si', 'හොන්ඩා', ['brand' => 'honda']],
            ['si', 'ටොයොටා ප්‍රියස්', ['model' => 'prius']],
            ['si', 'හොන්ඩා වෙසල්', ['model' => 'vezel']],
            ['si', 'සුසුකි ඇල්ටෝ', ['model' => 'alto']],
            ['si', 'වැගන් ආර්', ['model' => 'wagonr']],
            ['si', 'බජාජ් පල්සර්', ['model' => 'pulsar']],
            ['si', 'යමහා', ['brand' => 'yamaha']],
            ['si', 'අයිෆෝන් 13', ['model' => 'iphone 13']],
            ['si', 'රූපවාහිනී', ['kind' => 'tv']],
            ['si', 'කාර් මහනුවර', ['kind' => 'car', 'place' => 'kandy']],
            ['si', 'ඉඩම් ගාල්ල', ['kind' => 'land', 'place' => 'galle']],
            ['si', 'වෑන්', ['kind' => 'van']],
            ['si', 'ත්‍රිරෝද රථ', ['kind' => 'threewheeler']],
            ['si', 'කුලියට නිවාස කොළඹ', ['kind' => 'house', 'ad_type' => 'rent', 'place' => 'colombo']],
            ['si', 'මහල් නිවාස', ['kind' => 'apartment']],
            ['si', 'ගම්පහ ඉඩම', ['kind' => 'land', 'place' => 'gampaha']],
            ['si', 'කුරුණෑගල ඉඩම්', ['kind' => 'land', 'place' => 'kurunegala']],
            ['si', 'නුගේගොඩ නිවස', ['kind' => 'house', 'place' => 'nugegoda']],
            ['si', 'ගෙදර', ['kind' => 'house']],
            ['si', 'සැම්සුන්ග් ෆෝන්', ['brand' => 'samsung', 'kind' => 'phone']],

            // --- Sinhala script with likely mistakes
            ['si-typo', 'වහන', ['group' => 'vehicles']],
            ['si-typo', 'ත්රී වීලර්', ['kind' => 'threewheeler']],
            ['si-typo', 'ත්‍රි වීලර්', ['kind' => 'threewheeler']],
            ['si-typo', 'ඉඩම මහණුවර', ['kind' => 'land', 'place' => 'kandy']],
            ['si-typo', 'කුළියට නිවස', ['kind' => 'house', 'ad_type' => 'rent']],
            ['si-typo', 'යතුරු පැදි', ['kind' => 'motorbike']],
            ['si-typo', 'ලැප්ටොප', ['kind' => 'laptop']],
            ['si-typo', 'ටොයෝටා', ['brand' => 'toyota']],
            ['si-typo', 'දුරකතන', ['kind' => 'phone']],
            ['si-typo', 'නිවසා', ['kind' => 'house']],
            ['si-typo', 'ටොයෝටා ඇක්සියො', ['model' => 'axio']],
            ['si-typo', 'හොන්ඩ වෙසල්', ['model' => 'vezel']],
            ['si-typo', 'රූපවාහිනි', ['kind' => 'tv']],
            ['si-typo', 'කාර', ['kind' => 'car']],
            ['si-typo', 'ගම්පහා ඉඩම', ['kind' => 'land', 'place' => 'gampaha']],
            ['si-typo', $nfd('ජංගම දුරකථන'), ['kind' => 'phone']],
            ['si-typo', 'බජාජ පල්සර්', ['model' => 'pulsar']],

            // --- Tamil script, spelled right
            ['ta', 'வாகனம்', ['group' => 'vehicles']],
            ['ta', 'கார்', ['kind' => 'car']],
            ['ta', 'வீடு', ['kind' => 'house']],
            ['ta', 'காணி', ['kind' => 'land']],
            ['ta', 'கைபேசி', ['kind' => 'phone']],
            ['ta', 'முச்சக்கர வண்டி', ['kind' => 'threewheeler']],
            ['ta', 'மோட்டார் சைக்கிள்', ['kind' => 'motorbike']],
            ['ta', 'வீடு வாடகைக்கு', ['kind' => 'house', 'ad_type' => 'rent']],
            ['ta', 'காணி கண்டி', ['kind' => 'land', 'place' => 'kandy']],
            ['ta', 'கொழும்பு வீடு', ['kind' => 'house', 'place' => 'colombo']],
            ['ta', 'டொயோட்டா', ['brand' => 'toyota']],
            ['ta', 'டொயோட்டா ஆக்சியோ', ['model' => 'axio']],
            ['ta', 'ஹோண்டா வெசல்', ['model' => 'vezel']],
            ['ta', 'சுசுகி ஆல்டோ', ['model' => 'alto']],
            ['ta', 'பஜாஜ் பல்சர்', ['model' => 'pulsar']],
            ['ta', 'ஐபோன் 14', ['model' => 'iphone 14']],
            ['ta', 'தொலைக்காட்சி', ['kind' => 'tv']],
            ['ta', 'லேப்டாப்', ['kind' => 'laptop']],
            ['ta', 'வேன்', ['kind' => 'van']],
            ['ta', 'ஆட்டோ', ['kind' => 'threewheeler']],
            ['ta', 'யாழ்ப்பாணம் வீடு', ['kind' => 'house', 'place' => 'jaffna']],
            ['ta', 'காலி காணி', ['kind' => 'land', 'place' => 'galle']],
            ['ta', 'நீர்கொழும்பு காணி', ['kind' => 'land', 'place' => 'negombo']],
            ['ta', 'அடுக்குமாடி வீடு', ['kind' => 'apartment']],
            ['ta', 'கைபேசி கொழும்பு', ['kind' => 'phone', 'place' => 'colombo']],
            ['ta', 'மோட்டார் சைக்கிள் கம்பஹா', ['kind' => 'motorbike', 'place' => 'gampaha']],
            ['ta', 'சாம்சங் டிவி', ['brand' => 'samsung', 'kind' => 'tv']],

            // --- Tamil script with likely mistakes
            ['ta-typo', 'விடு', ['kind' => 'house']],
            ['ta-typo', 'கானி', ['kind' => 'land']],
            ['ta-typo', 'வாகணம்', ['group' => 'vehicles']],
            ['ta-typo', 'வீடு வாடகைகு', ['kind' => 'house', 'ad_type' => 'rent']],
            ['ta-typo', 'கொளும்பு வீடு', ['kind' => 'house', 'place' => 'colombo']],
            ['ta-typo', 'கைபேசீ', ['kind' => 'phone']],
            ['ta-typo', 'மோட்டர் சைக்கிள்', ['kind' => 'motorbike']],
            ['ta-typo', $nfd('மோட்டார் சைக்கிள்'), ['kind' => 'motorbike']],
            ['ta-typo', $nfd('கொழும்பு வீடு'), ['kind' => 'house', 'place' => 'colombo']],
            ['ta-typo', 'டொயோடா', ['brand' => 'toyota']],
            ['ta-typo', 'லேப்டப்', ['kind' => 'laptop']],
            ['ta-typo', 'தொலைகாட்சி', ['kind' => 'tv']],
            ['ta-typo', 'யாழ்பாணம் வீடு', ['kind' => 'house', 'place' => 'jaffna']],
            ['ta-typo', 'ஹொண்டா வெசல்', ['model' => 'vezel']],

            // --- Sinhala in Latin letters
            ['si-latn', 'wahana', ['group' => 'vehicles']],
            ['si-latn', 'vahana', ['group' => 'vehicles']],
            ['si-latn', 'idam', ['kind' => 'land']],
            ['si-latn', 'idama', ['kind' => 'land']],
            ['si-latn', 'gedara', ['kind' => 'house']],
            ['si-latn', 'niwasa', ['kind' => 'house']],
            ['si-latn', 'kuliyata gedara', ['kind' => 'house', 'ad_type' => 'rent']],
            ['si-latn', 'idam mahanuwara', ['kind' => 'land', 'place' => 'kandy']],
            ['si-latn', 'nuwara idam', ['kind' => 'land', 'place' => 'kandy']],
            ['si-latn', 'meegamuwa gedara', ['kind' => 'house', 'place' => 'negombo']],
            ['si-latn', 'three wheel', ['kind' => 'threewheeler']],
            ['si-latn', 'wikinimata idam', ['kind' => 'land', 'ad_type' => 'sell']],
            ['si-latn', 'toyota axio wikinimata', ['brand' => 'toyota', 'model' => 'axio']],
            ['si-latn', 'yathurupadi', ['kind' => 'motorbike']],
            ['si-latn', 'gedara kuliyata', ['kind' => 'house', 'ad_type' => 'rent']],
            ['si-latn', 'idam gampaha', ['kind' => 'land', 'place' => 'gampaha']],
            ['si-latn', 'idam galle', ['kind' => 'land', 'place' => 'galle']],
            ['si-latn', 'gedara nugegoda', ['kind' => 'house', 'place' => 'nugegoda']],
            ['si-latn', 'phone eka', ['kind' => 'phone']],
            ['si-latn', 'laptop eka', ['kind' => 'laptop']],
            ['si-latn', 'tv eka', ['kind' => 'tv']],
            ['si-latn', 'bike eka', ['kind' => 'motorbike']],
            ['si-latn', 'van eka', ['kind' => 'van']],
            ['si-latn', 'car eka kandy', ['kind' => 'car', 'place' => 'kandy']],
            ['si-latn', 'toyota aqua wikinimata', ['model' => 'aqua']],
            ['si-latn', 'kolamba gedara', ['kind' => 'house', 'place' => 'colombo']],
            ['si-latn', 'kolamba idam', ['kind' => 'land', 'place' => 'colombo']],
            ['si-latn', 'yathurupadiya', ['kind' => 'motorbike']],
            ['si-latn', 'threewheel eka', ['kind' => 'threewheeler']],
            ['si-latn', 'meegamuwa idam', ['kind' => 'land', 'place' => 'negombo']],
            ['si-latn', 'mahanuwara gedara', ['kind' => 'house', 'place' => 'kandy']],
            ['si-latn', 'wahanaya', ['group' => 'vehicles']],

            // --- Tamil in Latin letters
            ['ta-latn', 'veedu', ['kind' => 'house']],
            ['ta-latn', 'kaani', ['kind' => 'land']],
            ['ta-latn', 'vaganam', ['group' => 'vehicles']],
            ['ta-latn', 'vadagaikku veedu', ['kind' => 'house', 'ad_type' => 'rent']],
            ['ta-latn', 'kandy kaani', ['kind' => 'land', 'place' => 'kandy']],
            ['ta-latn', 'kolumbu veedu', ['kind' => 'house', 'place' => 'colombo']],
            ['ta-latn', 'vitpanaikku car', ['kind' => 'car']],
            ['ta-latn', 'veedu kandy', ['kind' => 'house', 'place' => 'kandy']],
            ['ta-latn', 'kaani galle', ['kind' => 'land', 'place' => 'galle']],
            ['ta-latn', 'kani negombo', ['kind' => 'land', 'place' => 'negombo']],
            ['ta-latn', 'vidu vadagaikku', ['kind' => 'house', 'ad_type' => 'rent']],
            ['ta-latn', 'auto', ['kind' => 'threewheeler']],
            ['ta-latn', 'bike vitpanaikku', ['kind' => 'motorbike']],
            ['ta-latn', 'phone vitpanaikku', ['kind' => 'phone']],
            ['ta-latn', 'jaffna veedu', ['kind' => 'house', 'place' => 'jaffna']],
            ['ta-latn', 'yalpanam veedu', ['kind' => 'house', 'place' => 'jaffna']],
            ['ta-latn', 'kolumbu kaani', ['kind' => 'land', 'place' => 'colombo']],
            ['ta-latn', 'vahanam', ['group' => 'vehicles']],

            // --- Scripts mixed in one query
            ['mixed', 'toyota ඇක්සියෝ', ['model' => 'axio']],
            ['mixed', 'ටොයොටා axio', ['model' => 'axio']],
            ['mixed', 'iphone 13 விற்பனைக்கு', ['model' => 'iphone 13']],
            ['mixed', 'land මහනුවර', ['kind' => 'land', 'place' => 'kandy']],
            ['mixed', 'house கண்டி', ['kind' => 'house', 'place' => 'kandy']],
            ['mixed', 'car කොළඹ', ['kind' => 'car', 'place' => 'colombo']],
            ['mixed', 'phone கொழும்பு', ['kind' => 'phone', 'place' => 'colombo']],
            ['mixed', 'ඉඩම් kandy', ['kind' => 'land', 'place' => 'kandy']],
            ['mixed', 'வீடு colombo', ['kind' => 'house', 'place' => 'colombo']],
            ['mixed', 'bike ගම්පහ', ['kind' => 'motorbike', 'place' => 'gampaha']],
            ['mixed', 'honda වෙසල්', ['model' => 'vezel']],
            ['mixed', 'samsung கைபேசி', ['brand' => 'samsung', 'kind' => 'phone']],
        ];
    }

    /**
     * @param  array{kind: string, group: string, brand: string|null, model: string|null, place: list<string>, ad_type: string}  $ad
     * @param  array<string, string>  $want
     */
    public static function relevant(array $ad, array $want): bool
    {
        foreach ($want as $key => $value) {
            $ok = $key === 'place' ? in_array($value, $ad['place'], true) : ($ad[$key] ?? null) === $value;
            if (! $ok) {
                return false;
            }
        }

        return true;
    }
}
