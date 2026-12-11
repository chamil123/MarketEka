<?php

declare(strict_types=1);

namespace Tests\Support\Relevance;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Models\Listing;
use App\Shared\I18n\Text;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The ads of the relevance test set (K-3-05): 2,000 ads written the way Sri Lankans write
 * them, in English, Sinhala, Tamil, and Sinhala or Tamil in Latin letters, in the real catalogue's
 * categories with its brand and model options, in real towns. Deterministic (fixed seed).
 *
 * Ported from the Phase 0 spike (spikes/search/generate.mjs), which wrote the same kinds of ads.
 * Each ad is returned with what a query's `want` is checked against: its kind (car, house...),
 * group (vehicles, property, electronics), brand, model, place (its town and its district) and
 * ad type. Written by Claude, not by native speakers [A].
 */
final class RelevanceAds
{
    /** Share of ads per way of writing, as in the spike: an assumption, not a measurement. */
    private const array LANGS = [['en', 45], ['si', 22], ['si-latn', 10], ['ta', 15], ['ta-latn', 8]];

    /** kind => [category slug for sale, for rent or null, group, English forms, Sinhala, Tamil, romanised Sinhala, romanised Tamil] */
    private const array KINDS = [
        'car' => ['cars', null, 'vehicles', ['car'], ['කාර් එක', 'කාර් රථය', 'මෝටර් රථය'], ['கார்'], ['car eka', 'car'], ['car']],
        'van' => ['vans', null, 'vehicles', ['van'], ['වෑන් එක', 'වෑන් රථය'], ['வேன்'], ['van eka'], ['van']],
        'motorbike' => ['motorbikes', null, 'vehicles', ['motorbike', 'bike', 'motorcycle'], ['යතුරුපැදිය', 'බයික් එක', 'යතුරුපැදි'], ['மோட்டார் சைக்கிள்', 'பைக்'], ['bike eka', 'yathurupadiya'], ['bike', 'motor cycle']],
        'threewheeler' => ['three-wheelers', null, 'vehicles', ['three wheeler', 'three-wheeler', 'tuk tuk'], ['ත්‍රී වීලර් එක', 'ත්‍රිරෝද රථය', 'ත්‍රී වීල් එක'], ['முச்சக்கர வண்டி', 'ஆட்டோ'], ['three wheel eka', 'threewheel eka'], ['auto', 'three wheeler']],
        'land' => ['land-sale', null, 'property', ['land'], ['ඉඩම', 'ඉඩමක්', 'ඉඩම්'], ['காணி'], ['idama', 'idamak', 'idam'], ['kaani', 'kani']],
        'house' => ['houses-sale', 'houses-rent', 'property', ['house'], ['නිවස', 'නිවසක්', 'ගෙයක්', 'ගෙදර'], ['வீடு'], ['gedara', 'gedarak', 'niwasa', 'niwasak'], ['veedu', 'vidu']],
        'apartment' => ['apartments-sale', 'apartments-rent', 'property', ['apartment', 'flat'], ['මහල් නිවාසයක්', 'ඇපාර්ට්මන්ට් එකක්'], ['அடுக்குமாடி வீடு', 'அபார்ட்மெண்ட்'], ['apartment ekak'], ['apartment']],
        'phone' => ['phones', null, 'electronics', ['phone', 'mobile phone'], ['ෆෝන් එක', 'ජංගම දුරකථනය', 'ෆෝන්'], ['போன்', 'கைபேசி'], ['phone eka'], ['phone']],
        'laptop' => ['laptops', null, 'electronics', ['laptop'], ['ලැප්ටොප් එක', 'ලැප්ටොප්'], ['லேப்டாப்', 'மடிக்கணினி'], ['laptop eka'], ['laptop']],
        'tv' => ['tvs', null, 'electronics', ['tv', 'television'], ['ටීවී එක', 'රූපවාහිනිය'], ['டிவி', 'தொலைக்காட்சி'], ['tv eka'], ['tv']],
    ];

    /** brand id => [English, Sinhala, Tamil] */
    private const array BRANDS = [
        'toyota' => ['Toyota', 'ටොයොටා', 'டொயோட்டா'], 'honda' => ['Honda', 'හොන්ඩා', 'ஹோண்டா'],
        'suzuki' => ['Suzuki', 'සුසුකි', 'சுசுகி'], 'nissan' => ['Nissan', 'නිසාන්', 'நிசான்'],
        'mitsubishi' => ['Mitsubishi', 'මිට්සුබිෂි', 'மிட்சுபிஷி'], 'perodua' => ['Perodua', 'පෙරොඩුවා', 'பெரோடுவா'],
        'micro' => ['Micro', 'මයික්‍රෝ', 'மைக்ரோ'], 'bajaj' => ['Bajaj', 'බජාජ්', 'பஜாஜ்'], 'tvs' => ['TVS', 'ටීවීඑස්', 'டிவிஎஸ்'],
        'yamaha' => ['Yamaha', 'යමහා', 'யமஹா'], 'hero' => ['Hero', 'හීරෝ', 'ஹீரோ'], 'apple' => ['Apple', 'ඇපල්', 'ஆப்பிள்'],
        'samsung' => ['Samsung', 'සැම්සුන්ග්', 'சாம்சங்'], 'xiaomi' => ['Xiaomi', 'ෂාඕමි', 'சியோமி'], 'huawei' => ['Huawei', 'හුවාවේ', 'ஹுவாவே'],
        'oppo' => ['Oppo', 'ඔප්පෝ', 'ஒப்போ'], 'nokia' => ['Nokia', 'නොකියා', 'நோக்கியா'], 'hp' => ['HP', 'එච්පී', 'எச்பி'],
        'dell' => ['Dell', 'ඩෙල්', 'டெல்'], 'lenovo' => ['Lenovo', 'ලෙනොවෝ', 'லெனோவா'], 'asus' => ['Asus', 'ඒසුස්', 'ஆசஸ்'],
        'lg' => ['LG', 'එල්ජී', 'எல்ஜி'], 'sony' => ['Sony', 'සෝනි', 'சோனி'], 'singer' => ['Singer', 'සිංගර්', 'சிங்கர்'],
    ];

    /**
     * [kind, brand id, model id, English, Sinhala, Tamil, weight, [field => option] in the catalogue]
     * A laptop's model is text (model_text); a TV has no model field.
     */
    private const array MODELS = [
        ['car', 'toyota', 'axio', 'Axio', 'ඇක්සියෝ', 'ஆக்சியோ', 6, ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio']],
        ['car', 'toyota', 'premio', 'Premio', 'ප්‍රීමියෝ', 'பிரீமியோ', 5, ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_premio']],
        ['car', 'toyota', 'aqua', 'Aqua', 'ඇක්වා', 'அக்வா', 6, ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_aqua']],
        ['car', 'toyota', 'vitz', 'Vitz', 'විට්ස්', 'விட்ஸ்', 6, ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_vitz']],
        ['car', 'toyota', 'prius', 'Prius', 'ප්‍රියස්', 'பிரியஸ்', 4, ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_prius']],
        ['car', 'toyota', 'corolla', 'Corolla', 'කොරොල්ලා', 'கொரோலா', 4, ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_corolla']],
        ['car', 'toyota', 'allion', 'Allion', 'ඇලියන්', 'அலியன்', 3, ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_allion']],
        ['van', 'toyota', 'hiace', 'Hiace', 'හයිඒස්', 'ஹைஏஸ்', 4, ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_hiace']],
        ['car', 'honda', 'vezel', 'Vezel', 'වෙසල්', 'வெசல்', 6, ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_vezel']],
        ['car', 'honda', 'fit', 'Fit', 'ෆිට්', 'ஃபிட்', 5, ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_fit']],
        ['car', 'honda', 'civic', 'Civic', 'සිවික්', 'சிவிக்', 4, ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_civic']],
        ['car', 'honda', 'grace', 'Grace', 'ග්‍රේස්', 'கிரேஸ்', 3, ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_grace']],
        ['car', 'suzuki', 'alto', 'Alto', 'ඇල්ටෝ', 'ஆல்டோ', 7, ['vehicle_brand' => 'suzuki', 'vehicle_model' => 'suzuki_alto']],
        ['car', 'suzuki', 'wagonr', 'Wagon R', 'වැගන් ආර්', 'வேகன் ஆர்', 7, ['vehicle_brand' => 'suzuki', 'vehicle_model' => 'suzuki_wagon_r']],
        ['car', 'suzuki', 'swift', 'Swift', 'ස්විෆ්ට්', 'ஸ்விஃப்ட்', 4, ['vehicle_brand' => 'suzuki', 'vehicle_model' => 'suzuki_swift']],
        ['van', 'suzuki', 'every', 'Every', 'එව්රි', 'எவ்ரி', 3, ['vehicle_brand' => 'suzuki', 'vehicle_model' => 'suzuki_every']],
        ['car', 'nissan', 'leaf', 'Leaf', 'ලීෆ්', 'லீஃப்', 4, ['vehicle_brand' => 'nissan', 'vehicle_model' => 'nissan_leaf']],
        ['car', 'nissan', 'sunny', 'Sunny', 'සනී', 'சன்னி', 3, ['vehicle_brand' => 'nissan', 'vehicle_model' => 'nissan_sunny']],
        ['car', 'nissan', 'xtrail', 'X-Trail', 'එක්ස්-ට්‍රේල්', 'எக்ஸ்-ட்ரெயில்', 3, ['vehicle_brand' => 'nissan', 'vehicle_model' => 'nissan_x_trail']],
        ['van', 'nissan', 'caravan', 'Caravan', 'කැරවන්', 'கேரவன்', 3, ['vehicle_brand' => 'nissan', 'vehicle_model' => 'nissan_caravan']],
        ['car', 'mitsubishi', 'lancer', 'Lancer', 'ලාන්සර්', 'லான்சர்', 3, ['vehicle_brand' => 'mitsubishi', 'vehicle_model' => 'mitsubishi_lancer']],
        ['car', 'mitsubishi', 'montero', 'Montero', 'මොන්ටෙරෝ', 'மொன்டெரோ', 2, ['vehicle_brand' => 'mitsubishi', 'vehicle_model' => 'mitsubishi_montero']],
        ['car', 'perodua', 'axia', 'Axia', 'ඇක්සියා', 'ஆக்சியா', 3, ['vehicle_brand' => 'perodua', 'vehicle_model' => 'perodua_axia']],
        ['car', 'micro', 'panda', 'Panda', 'පැන්ඩා', 'பாண்டா', 3, ['vehicle_brand' => 'micro', 'vehicle_model' => 'micro_panda']],
        ['threewheeler', 'bajaj', 're', 'RE', 'ආර්ඊ', 'ஆர்இ', 8, ['three_wheeler_brand' => 'bajaj', 'three_wheeler_model' => 'bajaj_re_4_stroke']],
        ['threewheeler', 'tvs', 'king', 'King', 'කිං', 'கிங்', 4, ['three_wheeler_brand' => 'tvs', 'three_wheeler_model' => 'tvs_king']],
        ['motorbike', 'bajaj', 'pulsar', 'Pulsar', 'පල්සර්', 'பல்சர்', 6, ['motorbike_brand' => 'bajaj', 'motorbike_model' => 'bajaj_pulsar_150']],
        ['motorbike', 'bajaj', 'discover', 'Discover', 'ඩිස්කවර්', 'டிஸ்கவர்', 5, ['motorbike_brand' => 'bajaj', 'motorbike_model' => 'bajaj_discover_125']],
        ['motorbike', 'bajaj', 'ct100', 'CT100', 'සීටී 100', 'சிடி 100', 5, ['motorbike_brand' => 'bajaj', 'motorbike_model' => 'bajaj_ct100']],
        ['motorbike', 'tvs', 'apache', 'Apache', 'අපාචි', 'அப்பாச்சி', 4, ['motorbike_brand' => 'tvs', 'motorbike_model' => 'tvs_apache_rtr_160']],
        ['motorbike', 'yamaha', 'fz', 'FZ', 'එෆ්සෙඩ්', 'எஃப்இசட்', 4, ['motorbike_brand' => 'yamaha', 'motorbike_model' => 'yamaha_fz']],
        ['motorbike', 'yamaha', 'rayzr', 'Ray ZR', 'රේ සෙඩ්ආර්', 'ரே இசட்ஆர்', 3, ['motorbike_brand' => 'yamaha', 'motorbike_model' => 'yamaha_ray_zr']],
        ['motorbike', 'hero', 'splendor', 'Splendor', 'ස්ප්ලෙන්ඩර්', 'ஸ்ப்ளெண்டர்', 3, ['motorbike_brand' => 'hero', 'motorbike_model' => 'hero_splendor']],
        ['motorbike', 'honda', 'dio', 'Dio', 'ඩියෝ', 'டியோ', 6, ['motorbike_brand' => 'honda', 'motorbike_model' => 'honda_dio']],
        ['motorbike', 'honda', 'hornet', 'Hornet', 'හෝනට්', 'ஹார்னெட்', 3, ['motorbike_brand' => 'honda', 'motorbike_model' => 'honda_hornet']],
        ['phone', 'apple', 'iphone 11', 'iPhone 11', 'අයිෆෝන් 11', 'ஐபோன் 11', 4, ['mobile_brand' => 'apple', 'mobile_model' => 'apple_iphone_11']],
        ['phone', 'apple', 'iphone 12', 'iPhone 12', 'අයිෆෝන් 12', 'ஐபோன் 12', 4, ['mobile_brand' => 'apple', 'mobile_model' => 'apple_iphone_12']],
        ['phone', 'apple', 'iphone 13', 'iPhone 13', 'අයිෆෝන් 13', 'ஐபோன் 13', 5, ['mobile_brand' => 'apple', 'mobile_model' => 'apple_iphone_13']],
        ['phone', 'apple', 'iphone 14', 'iPhone 14', 'අයිෆෝන් 14', 'ஐபோன் 14', 4, ['mobile_brand' => 'apple', 'mobile_model' => 'apple_iphone_14']],
        ['phone', 'apple', 'iphone 15', 'iPhone 15', 'අයිෆෝන් 15', 'ஐபோன் 15', 4, ['mobile_brand' => 'apple', 'mobile_model' => 'apple_iphone_15']],
        ['phone', 'samsung', 'galaxy a15', 'Galaxy A15', 'ගැලැක්සි A15', 'கேலக்ஸி A15', 5, ['mobile_brand' => 'samsung', 'mobile_model' => 'samsung_galaxy_a15']],
        ['phone', 'samsung', 'galaxy a55', 'Galaxy A55', 'ගැලැක්සි A55', 'கேலக்ஸி A55', 5, ['mobile_brand' => 'samsung', 'mobile_model' => 'samsung_galaxy_a55']],
        ['phone', 'samsung', 'galaxy s23', 'Galaxy S23', 'ගැලැක්සි S23', 'கேலக்ஸி S23', 4, ['mobile_brand' => 'samsung', 'mobile_model' => 'samsung_galaxy_s23']],
        ['phone', 'samsung', 'galaxy s24', 'Galaxy S24', 'ගැලැක්සි S24', 'கேலக்ஸி S24', 4, ['mobile_brand' => 'samsung', 'mobile_model' => 'samsung_galaxy_s24']],
        ['phone', 'xiaomi', 'redmi note 12', 'Redmi Note 12', 'රෙඩ්මි නෝට් 12', 'ரெட்மி நோட் 12', 5, ['mobile_brand' => 'xiaomi', 'mobile_model' => 'xiaomi_redmi_note_12']],
        ['phone', 'xiaomi', 'redmi note 13', 'Redmi Note 13', 'රෙඩ්මි නෝට් 13', 'ரெட்மி நோட் 13', 5, ['mobile_brand' => 'xiaomi', 'mobile_model' => 'xiaomi_redmi_note_13']],
        ['phone', 'huawei', 'nova 9', 'Nova 9', 'නෝවා 9', 'நோவா 9', 3, ['mobile_brand' => 'huawei', 'mobile_model' => 'huawei_nova_9']],
        ['phone', 'oppo', 'a78', 'A78', 'A78', 'A78', 3, ['mobile_brand' => 'oppo', 'mobile_model' => 'oppo_a78']],
        ['phone', 'nokia', 'c32', 'C32', 'C32', 'C32', 2, ['mobile_brand' => 'nokia', 'mobile_model' => 'nokia_c32']],
        ['laptop', 'hp', 'pavilion', 'Pavilion', 'පැවිලියන්', 'பெவிலியன்', 4, ['computer_brand' => 'hp']],
        ['laptop', 'dell', 'inspiron', 'Inspiron', 'ඉන්ස්පිරෝන්', 'இன்ஸ்பிரான்', 4, ['computer_brand' => 'dell']],
        ['laptop', 'dell', 'latitude', 'Latitude', 'ලැටිටියුඩ්', 'லேட்டிட்யூட்', 3, ['computer_brand' => 'dell']],
        ['laptop', 'lenovo', 'thinkpad', 'ThinkPad', 'තින්ක්පෑඩ්', 'திங்க்பேட்', 4, ['computer_brand' => 'lenovo']],
        ['laptop', 'asus', 'vivobook', 'VivoBook', 'විවෝබුක්', 'விவோபுக்', 3, ['computer_brand' => 'asus']],
        ['laptop', 'apple', 'macbook air', 'MacBook Air', 'මැක්බුක් එයාර්', 'மேக்புக் ஏர்', 3, ['computer_brand' => 'apple']],
        ['tv', 'samsung', 'smart tv 43', '43" Smart TV', 'අඟල් 43 ස්මාර්ට් ටීවී', '43 அங்குல ஸ்மார்ட் டிவி', 3, ['tv_brand' => 'samsung']],
        ['tv', 'lg', 'smart tv 55', '55" Smart TV', 'අඟල් 55 ස්මාර්ට් ටීවී', '55 அங்குல ஸ்மார்ட் டிவி', 3, ['tv_brand' => 'lg']],
        ['tv', 'sony', 'bravia 50', 'Bravia 50"', 'බ්‍රාවියා අඟල් 50', 'பிராவியா 50 அங்குல', 2, ['tv_brand' => 'sony']],
        ['tv', 'singer', 'led tv 32', '32" LED TV', 'අඟල් 32 LED ටීවී', '32 அங்குல LED டிவி', 3, ['tv_brand' => 'singer']],
    ];

    /** town id => [district slug, town slug, English, Sinhala, Tamil, romanised Sinhala, romanised Tamil, Tamil locative] */
    private const array TOWNS = [
        'colombo3' => ['colombo', 'colombo-3', 'Colombo 3', 'කොළඹ 3', 'கொழும்பு 3', ['Colombo 3', 'Kolamba 3', 'Kollupitiya'], ['Colombo 3', 'Kolumbu 3'], 'கொழும்பில்'],
        'colombo6' => ['colombo', 'colombo-6', 'Wellawatte', 'වැල්ලවත්ත', 'வெள்ளவத்தை', ['Wellawatta', 'Wellawatte'], ['Wellawatte'], 'வெள்ளவத்தையில்'],
        'dehiwala' => ['colombo', 'dehiwala', 'Dehiwala', 'දෙහිවල', 'தெஹிவளை', ['Dehiwala'], ['Dehiwala'], null],
        'maharagama' => ['colombo', 'maharagama', 'Maharagama', 'මහරගම', 'மஹரகம', ['Maharagama'], ['Maharagama'], null],
        'nugegoda' => ['colombo', 'nugegoda', 'Nugegoda', 'නුගේගොඩ', 'நுகேகொட', ['Nugegoda'], ['Nugegoda'], null],
        'kottawa' => ['colombo', 'kottawa', 'Kottawa', 'කොට්ටාව', 'கொட்டாவ', ['Kottawa'], ['Kottawa'], null],
        'homagama' => ['colombo', 'homagama', 'Homagama', 'හෝමාගම', 'ஹோமாகம', ['Homagama'], ['Homagama'], null],
        'gampaha' => ['gampaha', 'gampaha-city', 'Gampaha', 'ගම්පහ', 'கம்பஹா', ['Gampaha'], ['Gampaha'], 'கம்பஹாவில்'],
        'negombo' => ['gampaha', 'negombo', 'Negombo', 'මීගමුව', 'நீர்கொழும்பு', ['Negombo', 'Meegamuwa', 'Migamuwa'], ['Negombo', 'Neerkolumbu'], 'நீர்கொழும்பில்'],
        'kadawatha' => ['gampaha', 'kadawatha', 'Kadawatha', 'කඩවත', 'கடவத்த', ['Kadawatha'], ['Kadawatha'], null],
        'jaela' => ['gampaha', 'ja-ela', 'Ja-Ela', 'ජා-ඇල', 'ஜா-எல', ['Ja-Ela', 'Jaela'], ['Ja-Ela'], null],
        'wattala' => ['gampaha', 'wattala', 'Wattala', 'වත්තල', 'வத்தளை', ['Wattala'], ['Wattala'], null],
        'kandy' => ['kandy', 'kandy-city', 'Kandy', 'මහනුවර', 'கண்டி', ['Kandy', 'Mahanuwara', 'Nuwara'], ['Kandy'], 'கண்டியில்'],
        'peradeniya' => ['kandy', 'peradeniya', 'Peradeniya', 'පේරාදෙණිය', 'பேராதனை', ['Peradeniya'], ['Peradeniya'], null],
        'katugastota' => ['kandy', 'katugastota', 'Katugastota', 'කටුගස්තොට', 'கட்டுகஸ்தோட்டை', ['Katugastota'], ['Katugastota'], null],
        'gampola' => ['kandy', 'gampola', 'Gampola', 'ගම්පොල', 'கம்பளை', ['Gampola'], ['Gampola'], null],
        'galle' => ['galle', 'galle-city', 'Galle', 'ගාල්ල', 'காலி', ['Galle', 'Galla'], ['Galle', 'Kaali'], 'காலியில்'],
        'jaffna' => ['jaffna', 'jaffna-city', 'Jaffna', 'යාපනය', 'யாழ்ப்பாணம்', ['Jaffna', 'Yapanaya'], ['Jaffna', 'Yalpanam'], 'யாழ்ப்பாணத்தில்'],
        'kurunegala' => ['kurunegala', 'kurunegala-city', 'Kurunegala', 'කුරුණෑගල', 'குருநாகல்', ['Kurunegala', 'Kurunagala'], ['Kurunegala'], null],
    ];

    /** ad type => [English, Sinhala, Tamil, romanised Sinhala, romanised Tamil] */
    private const array AD_TYPE = [
        'sell' => ['for sale', 'විකිණීමට', 'விற்பனைக்கு', ['wikinimata', 'vikinimata'], ['vitpanaikku', 'virpanaikku']],
        'rent' => ['for rent', 'කුලියට', 'வாடகைக்கு', ['kuliyata'], ['vadagaikku', 'vaadagaikku']],
    ];

    private int $seed = 20261126;

    /**
     * Writes the ads (live, in the default market) and returns what each is, by its public id.
     *
     * @return array<string, array{kind: string, group: string, brand: string|null, model: string|null, place: list<string>, ad_type: string, lang: string}>
     */
    public function create(int $count = 2000): array
    {
        $market = app(Markets::class)->default();
        $places = $this->places();
        $categories = [];
        $byGroup = ['vehicles' => [], 'electronics' => []];
        foreach (self::MODELS as $model) {
            $byGroup[self::KINDS[$model[0]][2]][] = [$model, $model[6]];
        }

        $rows = [];
        $meta = [];
        for ($i = 0; $i < $count; $i++) {
            $lang = $this->weighted(self::LANGS);
            $group = $this->weighted([['vehicles', 45], ['property', 25], ['electronics', 30]]);
            $ad = match ($group) {
                'vehicles' => $this->vehicle($this->weighted($byGroup['vehicles']), $lang),
                'property' => $this->property($lang),
                default => $this->electronics($this->weighted($byGroup['electronics']), $lang),
            };
            [$sale, $rent] = self::KINDS[$ad['kind']];
            $slug = $ad['ad_type'] === 'rent' && $rent !== null ? $rent : $sale;
            $categoryId = $categories[$slug] ??= (app(Categories::class)->posting($slug)->categoryId ?? throw new RuntimeException("No category {$slug}"));
            $this->checkValues($categoryId, $ad['values']);
            $place = $places[$ad['town']];
            $publicId = (string) Str::ulid();

            $rows[] = [
                'public_id' => $publicId, 'market_id' => $market->id, 'user_id' => 1, 'category_id' => $categoryId,
                'ad_type' => $ad['ad_type'], 'title' => Text::normalize($ad['title'], singleLine: true), 'description' => Text::normalize($ad['description']),
                'text_script' => Text::script($ad['title'])->value, 'slug' => Str::slug($ad['title']) ?: 'ad', 'price_minor' => $ad['price'] * 100, 'currency' => 'LKR',
                'seller_kind' => 'private', 'province_id' => $place['province'], 'district_id' => $place['district'], 'city_id' => $place['city'],
                'attribute_values' => json_encode($ad['values'], JSON_THROW_ON_ERROR), 'contact_phone_ids' => '[]', 'status' => 'live',
                'published_at' => now()->subMinutes($count - $i), 'expires_at' => now()->addDays(60), 'created_at' => now(), 'updated_at' => now(),
            ];
            $meta[$publicId] = [
                'kind' => $ad['kind'], 'group' => $group, 'brand' => $ad['brand'], 'model' => $ad['model'],
                'place' => [$ad['town'], self::TOWNS[$ad['town']][0]], 'ad_type' => $ad['ad_type'], 'lang' => $lang,
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            Listing::query()->insert($chunk);
        }

        return $meta;
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: int, 7: array<string, string>}  $m
     * @return array<string, mixed>
     */
    private function vehicle(array $m, string $lang): array
    {
        $kind = $m[0];
        $town = $this->pick(array_keys(self::TOWNS));
        $year = $this->int(2005, 2024);
        $km = number_format($this->int(8, 220) * 1000);
        $fuel = $kind === 'motorbike' || $kind === 'threewheeler' ? 'petrol' : $this->weighted([['petrol', 50], ['hybrid', 30], ['diesel', 15], ['electric', 5]]);
        $bm = $this->brandModel($m, $lang);
        $sale = $this->adTypeWord('sell', $lang);
        $c = $this->townName($town, $lang);
        $cw = $this->kindWord($kind, $lang);

        [$title, $description] = match ($lang) {
            'en' => [$this->chance(0.5) ? "{$bm} {$year}" : "{$bm} {$year} {$sale}",
                "{$bm} {$year}, {$km} km, {$fuel}. ".($this->chance(0.4) ? "Well maintained {$cw}. " : '')."First owner, original book. Located in {$c}. Call for more details."],
            'si' => [$this->chance(0.5) ? "{$bm} {$year} {$sale}" : "{$bm} {$year} {$cw} {$sale}",
                ($this->chance(0.5) ? "{$cw} " : '')."හොඳ තත්ත්වයේ පවතී. කි.මී. {$km} ධාවනය කර ඇත. පළමු අයිතිකරු. {$c} ප්‍රදේශයේ. ඉක්මනින් විකිණීමට. වැඩි විස්තර සඳහා අමතන්න."],
            'ta' => [$this->chance(0.5) ? "{$bm} {$year} {$sale}" : "{$bm} {$year} {$cw} {$sale}",
                ($this->chance(0.5) ? "{$cw} " : '')."நல்ல நிலையில் உள்ளது. {$km} கி.மீ. ஓடியது. முதல் உரிமையாளர். {$c} பகுதி. உடனடி விற்பனைக்கு. மேலதிக விபரங்களுக்கு அழைக்கவும்."],
            'si-latn' => [$this->chance(0.5) ? "{$bm} {$year} {$sale}" : "{$bm} {$year} {$cw} {$sale}",
                "{$cw} honda thathwaye thiyenawa. {$km} km duwala thiyenne. Palamu aithikaru. {$c}. Ikmanin {$sale}. Wadi wisthara walata call karanna."],
            default => [$this->chance(0.5) ? "{$bm} {$year} {$sale}" : "{$bm} {$year} {$cw} {$sale}",
                "{$cw} nalla nilaiyil ullathu. {$km} km odiyathu. Muthal urimaiyalar. {$c}. Udanadi {$sale}. Melathiga vibarangalukku call pannunga."],
        };
        $values = $m[7];
        if ($kind === 'car' || $kind === 'van') {
            $values += ['fuel' => $fuel, 'year_made' => $year];
        }

        return [
            'kind' => $kind, 'brand' => $m[1], 'model' => $m[2], 'town' => $town, 'ad_type' => 'sell', 'title' => $title, 'description' => $description, 'values' => $values,
            'price' => match ($kind) {
                'motorbike' => $this->int(150, 900), 'threewheeler' => $this->int(600, 2500), default => $this->int(2500, 18000)
            } * 1000,
        ];
    }

    /** @return array<string, mixed> */
    private function property(string $lang): array
    {
        $kind = $this->weighted([['land', 45], ['house', 40], ['apartment', 15]]);
        $type = $kind === 'land' ? 'sell' : $this->weighted([['sell', 55], ['rent', 45]]);
        $town = $this->pick(array_keys(self::TOWNS));
        $c = $this->townName($town, $lang);
        $cw = $this->kindWord($kind, $lang);
        $tw = $this->adTypeWord($type, $lang);
        $perches = $this->int(6, 40);
        $beds = $this->int(2, 5);
        $land = $kind === 'land';

        [$title, $description] = match ($lang) {
            'en' => [$land ? "{$perches} perch {$cw} {$tw} in {$c}" : "{$beds} bedroom {$cw} {$tw} in {$c}",
                $land ? "{$perches} perches of bare {$cw}, clear deeds, close to the main road in {$c}. Water and electricity available."
                    : "{$beds} bedrooms, 2 bathrooms, parking for one vehicle. Quiet residential area in {$c}. ".($type === 'rent' ? '6 months advance.' : 'Clear deeds.')],
            'si' => [$land ? "{$c} පර්චස් {$perches} {$cw} {$tw}" : "{$c} කාමර {$beds} {$cw} {$tw}",
                $land ? "පර්චස් {$perches} ක හිස් {$cw}. පැහැදිලි ඔප්පු. ප්‍රධාන පාරට ආසන්නයි. ජලය සහ විදුලිය ඇත."
                    : "නිදන කාමර {$beds}, නාන කාමර 2, වාහන නැවැත්වීමේ ඉඩ ඇත. {$c} නිස්කලංක ප්‍රදේශයක. ".($type === 'rent' ? 'මාස 6 ක අත්තිකාරම්.' : 'පැහැදිලි ඔප්පු.')],
            'ta' => [$land ? "{$c} {$perches} பேர்ச் {$cw} {$tw}" : "{$c} {$beds} அறைகள் கொண்ட {$cw} {$tw}",
                $land ? "{$perches} பேர்ச் வெற்று {$cw}. தெளிவான உறுதி. பிரதான வீதிக்கு அருகில். நீர் மற்றும் மின்சாரம் உண்டு."
                    : "{$beds} படுக்கையறைகள், 2 குளியலறைகள், வாகன தரிப்பிடம் உண்டு. அமைதியான சூழல். ".($type === 'rent' ? '6 மாத முற்பணம்.' : 'தெளிவான உறுதி.')],
            'si-latn' => [$land ? "{$c} perch {$perches} {$cw} {$tw}" : "{$c} kamara {$beds} {$cw} {$tw}",
                $land ? "Perch {$perches} his {$cw}. Pahadili oppu. Pradhana parata asannai. Wathura saha light thiyenawa."
                    : "Nidana kamara {$beds}, bathroom 2, parking thiyenawa. {$c} niskalanka pradeshayak. ".($type === 'rent' ? 'Masa 6 advance.' : 'Pahadili oppu.')],
            default => [$land ? "{$c} {$perches} perch {$cw} {$tw}" : "{$c} {$beds} room {$cw} {$tw}",
                $land ? "{$perches} perch {$cw}. Thelivana uruthi. Main road arugil. Thanni current undu."
                    : "{$beds} padukkai arai, 2 bathroom, parking undu. Amaithiyana idam. ".($type === 'rent' ? '6 matha advance.' : 'Thelivana uruthi.')],
        };

        return [
            'kind' => $kind, 'brand' => null, 'model' => null, 'town' => $town, 'ad_type' => $type, 'title' => $title, 'description' => $description, 'values' => [],
            'price' => $type === 'rent' ? $this->int(25, 250) * 1000 : $this->int(2000, 90000) * 1000,
        ];
    }

    /**
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: int, 7: array<string, string>}  $m
     * @return array<string, mixed>
     */
    private function electronics(array $m, string $lang): array
    {
        $kind = $m[0];
        $town = $this->pick(array_keys(self::TOWNS));
        $c = $this->townName($town, $lang);
        $bm = $this->brandModel($m, $lang);
        $cw = $this->kindWord($kind, $lang);
        $sale = $this->adTypeWord('sell', $lang);
        $extra = $kind === 'tv' ? '' : ' '.$this->pick(['64', '128', '256', '512']).'GB';

        [$title, $description] = match ($lang) {
            'en' => ["{$bm}{$extra}", ($this->chance(0.5) ? 'Used' : 'Brand new')." {$bm}{$extra}. ".($this->chance(0.5) ? "Genuine {$cw}, " : '')."no scratches, with box and charger. {$c}."],
            'si' => [$this->chance(0.5) ? "{$bm}{$extra} {$sale}" : "{$bm}{$extra} {$cw} {$sale}", "{$cw} හොඳ තත්ත්වයේ පවතී. සීරීම් නැත. පෙට්ටිය සහ චාජරය සමඟ. {$c}."],
            'ta' => [$this->chance(0.5) ? "{$bm}{$extra} {$sale}" : "{$bm}{$extra} {$cw} {$sale}", "{$cw} நல்ல நிலையில் உள்ளது. கீறல்கள் இல்லை. பெட்டி மற்றும் சார்ஜருடன். {$c}."],
            'si-latn' => [$this->chance(0.5) ? "{$bm}{$extra} {$sale}" : "{$bm}{$extra} {$cw} {$sale}", "{$cw} honda thathwaye. Scratch na. Box ekai charger ekai thiyenawa. {$c}."],
            default => [$this->chance(0.5) ? "{$bm}{$extra} {$sale}" : "{$bm}{$extra} {$cw} {$sale}", "{$cw} nalla nilaiyil. Scratch illai. Box charger undu. {$c}."],
        };
        $values = $m[7];
        if ($kind === 'laptop') {
            $values['model_text'] = $m[3];
        }

        return [
            'kind' => $kind, 'brand' => $m[1], 'model' => $m[2], 'town' => $town, 'ad_type' => 'sell', 'title' => $title, 'description' => $description, 'values' => $values,
            'price' => match ($kind) {
                'phone' => $this->int(25, 450), 'laptop' => $this->int(60, 650), default => $this->int(40, 400)
            } * 1000,
        ];
    }

    /**
     * Sellers writing in Sinhala or Tamil mostly keep brand and model in English; some write them
     * in their script (35% here, an assumption).
     *
     * @param  array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: int, 7: array<string, string>}  $m
     */
    private function brandModel(array $m, string $lang): string
    {
        $brand = self::BRANDS[$m[1]];

        return match (true) {
            $lang === 'si' && $this->chance(0.35) => "{$brand[1]} {$m[4]}",
            $lang === 'ta' && $this->chance(0.35) => "{$brand[2]} {$m[5]}",
            default => "{$brand[0]} {$m[3]}",
        };
    }

    private function townName(string $town, string $lang): string
    {
        [, , $en, $si, $ta, $siLatn, $taLatn, $taLocative] = self::TOWNS[$town];

        return match ($lang) {
            'en' => $en,
            'si' => $si,
            'ta' => $taLocative !== null && $this->chance(0.5) ? $taLocative : $ta,
            'si-latn' => $this->pick($siLatn),
            default => $this->pick($taLatn),
        };
    }

    private function adTypeWord(string $type, string $lang): string
    {
        $words = self::AD_TYPE[$type];

        return match ($lang) {
            'en' => $words[0],
            'si' => $words[1],
            'ta' => $words[2],
            'si-latn' => $this->pick($words[3]),
            default => $this->pick($words[4]),
        };
    }

    private function kindWord(string $kind, string $lang): string
    {
        $forms = self::KINDS[$kind];

        return $this->pick(match ($lang) {
            'en' => $forms[3],
            'si' => $forms[4],
            'ta' => $forms[5],
            'si-latn' => $forms[6],
            default => $forms[7],
        });
    }

    /**
     * The towns' ids in the places table, with their district and province.
     *
     * @return array<string, array{city: int, district: int, province: int|null}>
     */
    private function places(): array
    {
        $directory = app(Places::class);
        $ids = [];
        foreach (self::TOWNS as $town => [$districtSlug, $townSlug]) {
            $district = $directory->district($districtSlug) ?? throw new RuntimeException("No district {$districtSlug}");
            $city = $directory->cityIn($district->id, $townSlug) ?? throw new RuntimeException("No town {$townSlug} in {$districtSlug}");
            $ids[$town] = ['city' => $city->id, 'district' => $district->id, 'province' => $district->parentId];
        }

        return $ids;
    }

    /**
     * Every value must be an option of the category's form, or the index would lose its label.
     *
     * @param  array<string, mixed>  $values
     */
    private function checkValues(int $categoryId, array $values): void
    {
        $form = app(AttributeRules::class)->formOf($categoryId) ?? throw new RuntimeException("No form for category {$categoryId}");
        foreach ($values as $key => $value) {
            $field = $form->field($key) ?? throw new RuntimeException("Category {$form->slug} has no field {$key}");
            if ($field->hasOptions() && $field->option((string) $value) === null) {
                throw new RuntimeException("Field {$key} of {$form->slug} has no option {$value}");
            }
        }
    }

    /** The spike's generator (mulberry32), so the ads are the same on every run. */
    private function random(): float
    {
        $this->seed = ($this->seed + 0x6D2B79F5) & 0xFFFFFFFF;
        $t = $this->seed;
        $t = $this->imul($t ^ ($t >> 15), 1 | $t);
        $t = (($t + $this->imul($t ^ ($t >> 7), 61 | $t)) & 0xFFFFFFFF) ^ $t;

        return (($t ^ ($t >> 14)) & 0xFFFFFFFF) / 4294967296;
    }

    private function imul(int $a, int $b): int
    {
        $a &= 0xFFFFFFFF;

        // 32-bit multiplication modulo 2^32 in two halves, so that no product leaves 64 bits.
        return ((($a * ($b & 0xFFFF)) & 0xFFFFFFFF) + ((($a * (($b >> 16) & 0xFFFF)) & 0xFFFF) << 16)) & 0xFFFFFFFF;
    }

    /**
     * @template T
     *
     * @param  list<T>  $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        return $items[(int) floor($this->random() * count($items))];
    }

    private function int(int $low, int $high): int
    {
        return $low + (int) floor($this->random() * ($high - $low + 1));
    }

    private function chance(float $p): bool
    {
        return $this->random() < $p;
    }

    /**
     * @template T
     *
     * @param  list<array{0: T, 1: int}>  $pairs
     * @return T
     */
    private function weighted(array $pairs): mixed
    {
        $total = array_sum(array_column($pairs, 1));
        $r = $this->random() * $total;
        foreach ($pairs as [$value, $weight]) {
            $r -= $weight;
            if ($r <= 0) {
                return $value;
            }
        }

        return $pairs[count($pairs) - 1][0];
    }
}
