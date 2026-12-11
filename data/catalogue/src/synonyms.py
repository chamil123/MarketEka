"""Search synonyms, the first lists (K-3-04, SRC-02; 10 §7 step 4).

Each group is (scope, term, [equivalents]): words a buyer may type for the same thing, in
English, Sinhala, Tamil and romanised Sinhala or Tamil. Search treats every word of a group as
every other, after turning them into the romanised key (Search\\Actions\\SearchKey), so a group
is needed only where the key does not already join two spellings:

  - a different word for the same thing: "gedara" and "niwasa" (house), "auto" (three-wheeler);
  - singular and plural: the catalogue names categories in the plural ("Cars", "கார்கள்"), and
    a word that is not the last of a query must match whole;
  - a Sinhala or Tamil spelling of a brand or model whose key differs from the Latin one:
    සුසුකි -> "susuki", not "suzuki".

A word that names something else as well stays out: "home" would bring Home & Garden into a
search for houses, "mi" would match pieces of Sinhala words.

Scopes only sort the list for staff: category, general (ad types and intent), brand, model,
place. Place spellings are mostly the places' own aliases (data/locations), which search
already indexes with each ad; a place group is for a name that is not one place.

Source: Claude's knowledge of how Sri Lankans type, and the Phase 0 spike's vocabulary
(spikes/search/lib/vocab.mjs). NOT reviewed by native speakers [A]. Staff extend and correct
the list in the back office (Search synonyms); once they have, the database is the source.
"""

SCOPES = ["category", "general", "brand", "model", "place"]

SYNONYMS = [
    # --- Categories: vehicles -------------------------------------------------------------
    ("category", "vehicle", ["vehicles", "wahana", "vahana", "wahanaya", "vahanaya", "වාහන", "වාහනය", "වාහනයක්",
                             "வாகனம்", "வாகனங்கள்", "vaganam", "vahanam"]),
    ("category", "car", ["cars", "car eka", "කාර්", "කාර් එක", "කාරය", "මෝටර් රථ", "මෝටර් රථය", "கார்", "கார்கள்"]),
    ("category", "jeep", ["jeeps", "suv", "suvs", "ජීප්", "ජීප් රථ", "ජීප් එක", "ஜீப்", "ஜீப்கள்"]),
    ("category", "van", ["vans", "van eka", "වෑන්", "වෑන් එක", "වෑන් රථ", "වෑන් රථය", "வேன்", "வேன்கள்"]),
    ("category", "motorbike", ["motorbikes", "motorcycle", "motorcycles", "motor bike", "bike", "bikes", "bike eka", "scooter",
                               "scooters", "scooty", "යතුරුපැදි", "යතුරුපැදිය", "බයික්", "බයික් එක", "ස්කූටර්", "yathurupadi",
                               "yathurupadiya", "மோட்டார் சைக்கிள்", "மோட்டார் சைக்கிள்கள்", "பைக்", "ஸ்கூட்டர்"]),
    ("category", "three wheeler", ["three wheelers", "three-wheeler", "threewheeler", "three wheel", "threewheel", "tuk tuk",
                                   "tuktuk", "trishaw", "ත්‍රී වීල්", "ත්‍රීවීල්", "ත්‍රී වීලර්", "ත්‍රිරෝද රථ", "ත්‍රිරෝද රථය",
                                   "முச்சக்கர வண்டி", "முச்சக்கர வண்டிகள்", "ஆட்டோ", "auto"]),
    ("category", "lorry", ["lorries", "truck", "trucks", "lorry eka", "ලොරි", "ලොරිය", "ලොරියක්", "ට්‍රක්", "லொறி", "லொறிகள்",
                           "டிரக்", "டிரக்குகள்"]),
    ("category", "bus", ["buses", "බස්", "බස් රථ", "බස් රථය", "பஸ்", "பேருந்து", "பேருந்துகள்"]),
    ("category", "tractor", ["tractors", "backhoe", "excavator", "ට්‍රැක්ටර්", "ට්‍රැක්ටරය", "டிராக்டர்", "உழவு இயந்திரம்"]),
    ("category", "bicycle", ["bicycles", "push bike", "push cycle", "බයිසිකල්", "බයිසිකලය", "පාපැදි", "பைசிக்கிள்", "துவிச்சக்கர வண்டி"]),
    ("category", "boat", ["boats", "බෝට්ටු", "බෝට්ටුව", "ඔරුව", "படகு", "படகுகள்"]),
    ("category", "spare parts", ["parts", "spares", "spare part", "අමතර කොටස්", "ස්පෙයා පාට්ස්", "உதிரிப் பாகங்கள்", "உதிரிபாகங்கள்"]),

    # --- Categories: property -------------------------------------------------------------
    ("category", "property", ["properties", "දේපළ", "දේපල", "depala", "சொத்து", "சொத்துக்கள்", "sothu"]),
    ("category", "house", ["houses", "gedara", "gedarak", "geval", "niwasa", "niwasak", "නිවස", "නිවසක්",
                           "නිවාස", "නිවාසය", "ගෙදර", "ගෙයක්", "ගෙවල්", "වීඩු", "வீடு", "வீடுகள்", "veedu", "vidu"]),
    ("category", "apartment", ["apartments", "flat", "flats", "condo", "condominium", "මහල් නිවාස", "මහල් නිවාසය", "ඇපාට්මන්ට්",
                               "ඇපාර්ට්මන්ට්", "அடுக்குமாடி", "அடுக்குமாடி வீடு", "அபார்ட்மெண்ட்"]),
    ("category", "land", ["lands", "idam", "idama", "idamak", "ඉඩම", "ඉඩම්", "ඉඩමක්", "කාණි", "காணி", "காணிகள்", "kaani",
                          "kani", "நிலம்"]),
    ("category", "room", ["rooms", "annex", "annexe", "annexes", "boarding", "boarding place", "kamare", "kamaraya", "කාමර",
                          "කාමරය", "කාමරයක්", "ඇනෙක්ස්", "බෝඩිම", "bodima", "அறை", "அறைகள்", "அனெக்ஸ்"]),
    ("category", "shop", ["shops", "office space", "warehouse", "stores", "කඩ", "කඩය", "කඩ කාමර", "ගබඩාව", "கடை",
                          "கடைகள்", "களஞ்சியம்"]),

    # --- Categories: mobiles and electronics ----------------------------------------------
    ("category", "phone", ["phones", "mobile", "mobiles", "mobile phone", "mobile phones", "smartphone", "smart phone",
                           "phone eka", "ෆෝන්", "ෆෝන් එක", "ජංගම දුරකථන", "ජංගම දුරකථනය", "දුරකථන", "දුරකථනය", "போன்",
                           "ஃபோன்", "கைபேசி", "கைபேசிகள்", "மொபைல்"]),
    ("category", "tablet", ["tablets", "tab", "ipad", "ටැබ්", "ටැබ්ලට්", "ටැබ් එක", "டேப்லெட்", "டேப்லெட்கள்", "டேப்"]),
    ("category", "laptop", ["laptops", "notebook", "laptop eka", "ලැප්ටොප්", "ලැප්ටොප් එක", "ලැප්ටොප් පරිගණකය", "லேப்டாப்",
                            "மடிக்கணினி", "மடிக்கணினிகள்"]),
    ("category", "computer", ["computers", "desktop", "desktops", "pc", "පරිගණක", "පරිගණකය", "කම්පියුටර්", "කම්පියුටරය",
                              "கணினி", "கணினிகள்", "கம்ப்யூட்டர்"]),
    ("category", "tv", ["tvs", "television", "televisions", "tv eka", "ටීවී", "ටීවී එක", "රූපවාහිනී", "රූපවාහිනිය", "டிவி",
                        "டீவி", "தொலைக்காட்சி", "தொலைக்காட்சிகள்"]),
    ("category", "camera", ["cameras", "කැමරා", "කැමරාව", "කැමරාවක්", "கேமரா", "கேமராக்கள்", "கமரா"]),
    ("category", "air conditioner", ["air conditioners", "aircon", "ac", "ඒසී", "වායු සමීකරණ", "වායු සමීකරණය", "ஏசி",
                                     "குளிரூட்டி", "குளிரூட்டிகள்"]),
    ("category", "fridge", ["fridges", "refrigerator", "refrigerators", "ශීතකරණ", "ශීතකරණය", "ෆ්‍රිජ්", "ෆ්‍රිජ් එක",
                            "குளிர்சாதனப் பெட்டி", "ஃப்ரிட்ஜ்"]),
    ("category", "washing machine", ["washing machines", "washer", "රෙදි සෝදන යන්ත්‍රය", "වොෂින් මැෂින්", "சலவை இயந்திரம்"]),
    ("category", "furniture", ["furnitures", "ගෘහ භාණ්ඩ", "ෆර්නිචර්", "ලී බඩු", "தளபாடங்கள்", "மரச்சாமான்கள்"]),
    ("category", "job", ["jobs", "vacancy", "vacancies", "rakiya", "rakiyawa", "රැකියා", "රැකියාව", "රැකියාවක්", "ජොබ්",
                         "வேலை", "வேலைகள்", "வேலைவாய்ப்பு", "வேலைவாய்ப்புகள்"]),

    # --- General: what the ad is for ------------------------------------------------------
    ("general", "for sale", ["sale", "sell", "selling", "wikinimata", "vikinimata", "wikunanawa", "විකිණීමට", "විකුණනවා",
                             "විකිණේ", "விற்பனைக்கு", "விற்பனை", "vitpanaikku", "virpanaikku"]),
    ("general", "for rent", ["rent", "rental", "rentals", "lease", "hire", "kuliyata", "kuliyata denu", "කුලියට", "කුලී",
                             "බද්දට", "வாடகைக்கு", "வாடகை", "குத்தகைக்கு", "vadagaikku", "vaadagaikku"]),
    ("general", "wanted", ["want", "looking for", "awashyai", "awashyay", "අවශ්‍යයි", "අවශ්‍යය", "ඕනෑ", "தேவை", "theva",
                           "thevai"]),

    # --- Brands: Sinhala and Tamil spellings ----------------------------------------------
    ("brand", "Toyota", ["ටොයොටා", "டொயோட்டா"]),
    ("brand", "Honda", ["හොන්ඩා", "ஹோண்டா"]),
    ("brand", "Suzuki", ["සුසුකි", "සුසුකී", "சுசுகி", "சுஸுகி"]),
    ("brand", "Nissan", ["නිසාන්", "நிசான்"]),
    ("brand", "Mitsubishi", ["මිට්සුබිෂි", "මිත්සුබිෂි", "மிட்சுபிஷி"]),
    ("brand", "Mazda", ["මැස්ඩා", "මස්ඩා", "மஸ்டா"]),
    ("brand", "Daihatsu", ["ඩයිහැට්සු", "டைஹட்சு"]),
    ("brand", "Perodua", ["පෙරොඩුවා", "පෙරෝඩුවා", "பெரோடுவா"]),
    ("brand", "Micro", ["මයික්‍රෝ", "மைக்ரோ"]),
    ("brand", "Hyundai", ["හියුන්ඩායි", "හුන්ඩායි", "ஹூண்டாய்"]),
    ("brand", "Mercedes-Benz", ["Mercedes", "Benz", "බෙන්ස්", "මර්සිඩීස්", "பென்ஸ்", "மெர்சிடிஸ்"]),
    ("brand", "BMW", ["බී එම් ඩබ්ලිව්", "பி எம் டபிள்யூ"]),
    ("brand", "Bajaj", ["බජාජ්", "பஜாஜ்"]),
    ("brand", "TVS", ["ටීවීඑස්", "டிவிஎஸ்"]),
    ("brand", "Yamaha", ["යමහා", "யமஹா"]),
    ("brand", "Hero", ["හීරෝ", "ஹீரோ"]),
    ("brand", "Apple", ["ඇපල්", "ஆப்பிள்"]),
    ("brand", "Samsung", ["සැම්සුන්ග්", "සැම්සුං", "சாம்சங்"]),
    ("brand", "Xiaomi", ["Redmi", "ෂාඕමි", "ශියෝමි", "சியோமி", "ஷியோமி"]),
    ("brand", "Huawei", ["හුවාවේ", "ஹுவாவே"]),
    ("brand", "Oppo", ["ඔප්පෝ", "ஒப்போ"]),
    ("brand", "Vivo", ["විවෝ", "விவோ"]),
    ("brand", "Nokia", ["නොකියා", "நோக்கியா"]),
    ("brand", "HP", ["එච්පී", "එච් පී", "எச்பி"]),
    ("brand", "Dell", ["ඩෙල්", "டெல்"]),
    ("brand", "Lenovo", ["ලෙනොවෝ", "ලිනෝවෝ", "லெனோவா"]),
    ("brand", "Asus", ["ඒසුස්", "ඇසුස්", "ஆசஸ்"]),
    ("brand", "LG", ["එල්ජී", "එල් ජී", "எல்ஜி"]),
    ("brand", "Sony", ["සෝනි", "சோனி"]),
    ("brand", "Singer", ["සිංගර්", "சிங்கர்"]),

    # --- Models: Sinhala and Tamil spellings, and the ways people write the name -----------
    ("model", "Axio", ["ඇක්සියෝ", "ඇක්සියො", "ஆக்சியோ"]),
    ("model", "Premio", ["ප්‍රීමියෝ", "பிரீமியோ"]),
    ("model", "Aqua", ["ඇක්වා", "අක්වා", "அக்வா"]),
    ("model", "Vitz", ["විට්ස්", "விட்ஸ்"]),
    ("model", "Prius", ["ප්‍රියස්", "பிரியஸ்"]),
    ("model", "Corolla", ["කොරොල්ලා", "கொரோலா"]),
    ("model", "Allion", ["ඇලියන්", "அலியன்"]),
    ("model", "Hiace", ["KDH", "හයිඒස්", "හයිඒස් වෑන්", "ஹைஏஸ்"]),
    ("model", "Land Cruiser", ["Landcruiser", "ලෑන්ඩ් ක්‍රූසර්", "லேண்ட் குரூசர்"]),
    ("model", "Vezel", ["වෙසල්", "வெசல்"]),
    ("model", "Fit", ["ෆිට්", "ஃபிட்"]),
    ("model", "Civic", ["සිවික්", "சிவிக்"]),
    ("model", "Grace", ["ග්‍රේස්", "கிரேஸ்"]),
    ("model", "Alto", ["ඇල්ටෝ", "ஆல்டோ"]),
    ("model", "Wagon R", ["WagonR", "Wagon-R", "වැගන් ආර්", "වැගන්ආර්", "வேகன் ஆர்"]),
    ("model", "Swift", ["ස්විෆ්ට්", "ஸ்விஃப்ட்"]),
    ("model", "Every", ["එව්රි", "එවරි", "எவ்ரி"]),
    ("model", "Leaf", ["ලීෆ්", "லீஃப்"]),
    ("model", "Sunny", ["සනී", "சன்னி"]),
    ("model", "X-Trail", ["XTrail", "X Trail", "එක්ස්-ට්‍රේල්", "எக்ஸ்-ட்ரெயில்"]),
    ("model", "Caravan", ["කැරවන්", "கேரவன்"]),
    ("model", "Lancer", ["ලාන්සර්", "ලැන්සර්", "லான்சர்"]),
    ("model", "Montero", ["මොන්ටෙරෝ", "மொன்டெரோ"]),
    ("model", "Axia", ["ඇක්සියා", "ஆக்சியா"]),
    ("model", "Panda", ["පැන්ඩා", "பாண்டா"]),
    ("model", "C-HR", ["CHR", "C HR", "සී එච් ආර්"]),
    ("model", "Pulsar", ["පල්සර්", "பல்சர்"]),
    ("model", "Discover", ["ඩිස්කවර්", "டிஸ்கவர்"]),
    ("model", "CT100", ["CT 100", "සීටී 100", "சிடி 100"]),
    ("model", "Apache", ["අපාචි", "அப்பாச்சி"]),
    ("model", "FZ", ["එෆ්සෙඩ්", "எஃப்இசட்"]),
    ("model", "Dio", ["ඩියෝ", "டியோ"]),
    ("model", "Hornet", ["හෝනට්", "ஹார்னெட்"]),
    ("model", "iPhone", ["අයිෆෝන්", "ஐபோன்", "ஐஃபோன்"]),
    ("model", "Galaxy", ["ගැලැක්සි", "කැලැක්සි", "கேலக்ஸி"]),
    ("model", "Redmi Note", ["රෙඩ්මි නෝට්", "ரெட்மி நோட்"]),
    ("model", "ThinkPad", ["Think Pad", "තින්ක්පෑඩ්", "திங்க்பேட்"]),
    ("model", "MacBook", ["Mac Book", "මැක්බුක්", "மேக்புக்"]),
]
