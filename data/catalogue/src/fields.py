"""Units, attributes and option lists for catalogue v1 (backlog K-0-12).

Design: docs/marketplace-research/07-category-and-attribute-architecture.md.
Every Sinhala and Tamil string here was written by Claude and has NOT been
reviewed by a native speaker. The review workbook exists for that review.

Tuples are (english, sinhala, tamil).
"""

# ---------------------------------------------------------------- units
# key, (en, si, ta), dimension, factor to the dimension's base unit
UNITS = [
    ("km", ("km", "කි.මී.", "கி.மீ."), "distance", 1),
    ("cc", ("cc", "cc", "cc"), "engine", 1),
    ("kwh", ("kWh", "kWh", "kWh"), "energy", 1),
    ("perch", ("perches", "පර්චස්", "பேர்ச்"), "land", 1),
    ("acre", ("acres", "අක්කර", "ஏக்கர்"), "land", 160),  # 1 acre = 160 perches
    ("sqft", ("sq ft", "වර්ග අඩි", "சதுர அடி"), "area", 1),
    ("ft", ("ft", "අඩි", "அடி"), "length", 1),
    ("inch", ("inches", "අඟල්", "அங்குலம்"), "screen", 1),
    ("gb", ("GB", "GB", "GB"), "memory", 1),
    ("btu", ("BTU", "BTU", "BTU"), "cooling", 1),
    ("kw", ("kW", "kW", "kW"), "power", 1),
    ("kva", ("kVA", "kVA", "kVA"), "power_apparent", 1),
    ("litre", ("litres", "ලීටර්", "லீட்டர்"), "volume", 1),
    ("kg", ("kg", "කි.ග්‍රෑ.", "கி.கி."), "mass", 1),
    ("month", ("months", "මාස", "மாதங்கள்"), "time", 1),
    ("year", ("years", "අවුරුදු", "வருடங்கள்"), "time", 12),
    ("night", ("nights", "රාත්‍රී", "இரவுகள்"), "nights", 1),
    ("percent", ("%", "%", "%"), "ratio", 1),
    ("rupee", ("Rs.", "රු.", "ரூ."), "money", 1),
]

# ---------------------------------------------------------------- attributes
# Fields of each attribute:
#   key, label, type, group, and optionally unit / units, min, max,
#   depends_on, visible_when, private, fixed, help, note, vision.
# type is one of 07 §2.2 plus "location" (07 §4.2 uses it for the map pin).
# group orders the posting form: basics, details, features, extras, private.
# vision: the English sentence the photo reader matches each option against, "{}" standing for
#   the option's English name (AI-PHOTO-SUGGESTIONS.md §6, D29). Only select fields; a field
#   without one is never suggested from photos. A dependent field's "{}" is "<parent> <option>"
#   ("Toyota Aqua"). Kept or dropped by the evaluation in §9 of that plan: data, not code.
A = []


def attr(key, label, type_, group="details", **kw):
    A.append(dict(key=key, label=label, type=type_, group=group, **kw))


# fixed column on every ad (07 §2.5); listed so its options get reviewed
attr("condition", ("Condition", "තත්ත්වය", "நிலை"), "select", "basics", fixed=True,
     help=("For vehicles: 'New' means never registered; 'Reconditioned' means imported used and not yet registered in Sri Lanka.",
           "වාහන සඳහා: 'නව' යනු කිසිදා ලියාපදිංචි නොකළ; 'රීකන්ඩිෂන්' යනු ආනයනය කළ, ශ්‍රී ලංකාවේ තවම ලියාපදිංචි නොකළ පාවිච්චි කළ වාහනයකි.",
           "வாகனங்களுக்கு: 'புதியது' என்றால் ஒருபோதும் பதிவு செய்யப்படாதது; 'ரீகண்டிஷன்' என்றால் இறக்குமதி செய்யப்பட்டு இலங்கையில் இன்னும் பதிவு செய்யப்படாத பாவித்த வாகனம்."))

# --- vehicles
attr("vehicle_brand", ("Brand", "වෙළඳ නාමය", "வர்த்தக நாமம்"), "select", "basics", note="Cars, SUVs, vans, lorries, buses. List in 'Brands & models'.",
     vision="a photo of a {} car")
attr("vehicle_model", ("Model", "මාදිලිය", "மாடல்"), "dependent_select", "basics", depends_on="vehicle_brand", vision="a photo of a {}")
attr("motorbike_brand", ("Brand", "වෙළඳ නාමය", "வர்த்தக நாமம்"), "select", "basics", vision="a photo of a {} motorbike")
attr("motorbike_model", ("Model", "මාදිලිය", "மாடல்"), "dependent_select", "basics", depends_on="motorbike_brand", vision="a photo of a {}")
attr("three_wheeler_brand", ("Brand", "වෙළඳ නාමය", "வர்த்தக நாமம்"), "select", "basics", vision="a photo of a {} three-wheeler")
attr("three_wheeler_model", ("Model", "මාදිලිය", "மாடல்"), "dependent_select", "basics", depends_on="three_wheeler_brand",
     vision="a photo of a {}")
attr("trim", ("Trim / edition", "උප මාදිලිය / සංස්කරණය", "டிரிம் / பதிப்பு"), "text", "basics", max=40,
     help=("For example 'G Grade' or 'Safety Edition'.", "උදා: 'G Grade' හෝ 'Safety Edition'.", "உதா: 'G Grade' அல்லது 'Safety Edition'."))
attr("year_made", ("Year of manufacture", "නිෂ්පාදිත වර්ෂය", "உற்பத்தி ஆண்டு"), "year", "basics", min=1950, max="current_year+1")
attr("year_registered", ("Year of registration", "ලියාපදිංචි වර්ෂය", "பதிவு செய்த ஆண்டு"), "year", "details", min=1950, max="current_year",
     note="Must be ≥ year of manufacture (07 §5).")
attr("mileage_km", ("Mileage", "ධාවනය කළ දුර", "ஓடிய தூரம்"), "integer", "basics", unit="km", min=0, max=1_500_000,
     note="Warning (not a block) if implausible for the vehicle's age (07 §5).")
attr("fuel", ("Fuel type", "ඉන්ධන වර්ගය", "எரிபொருள் வகை"), "select", "basics")
attr("transmission", ("Transmission", "ගියර් පද්ධතිය", "கியர் முறை"), "select", "basics")
attr("engine_cc", ("Engine capacity", "එන්ජින් ධාරිතාව", "இயந்திரக் கொள்ளளவு"), "integer", "details", unit="cc", min=50, max=20_000)
attr("battery_kwh", ("Battery capacity", "බැටරි ධාරිතාව", "பற்றரி கொள்ளளவு"), "decimal", "details", unit="kwh", min=1, max=300,
     visible_when={"fuel": ["electric", "plug_in_hybrid"]})
attr("body_type", ("Body type", "බඳ වර්ගය", "உடல் வகை"), "select", "details", vision="a photo of a {} car")
attr("colour", ("Colour", "වර්ණය", "நிறம்"), "select", "details", vision="a photo of a {} vehicle")
attr("previous_owners", ("Number of previous owners", "පෙර අයිතිකරුවන් ගණන", "முந்தைய உரிமையாளர்களின் எண்ணிக்கை"), "integer", "details", min=0, max=20)
attr("registered_owner", ("Seller is the registered owner", "විකුණුම්කරු ලියාපදිංචි අයිතිකරු වේ", "விற்பனையாளரே பதிவு செய்யப்பட்ட உரிமையாளர்"), "boolean", "basics",
     help=("Shown on the ad. Answer 'No' if the vehicle is sold on open papers or for someone else.",
           "දැන්වීමේ පෙන්වනු ලැබේ. වාහනය විවෘත ලිපි (open papers) මත හෝ වෙනත් අයෙකු වෙනුවෙන් විකුණන්නේ නම් 'නැත' ලෙස සඳහන් කරන්න.",
           "விளம்பரத்தில் காட்டப்படும். வாகனம் திறந்த ஆவணங்களில் (open papers) அல்லது வேறொருவருக்காக விற்கப்பட்டால் 'இல்லை' எனக் குறிப்பிடவும்."))
attr("reg_prefix", ("Registration number prefix", "ලියාපදිංචි අංකයේ මුල් කොටස", "பதிவு இலக்கத்தின் முன்பகுதி"), "text", "details", max=8,
     help=("Province letters and series only, for example 'CBA'. Never the full number.",
           "පළාත් අකුරු සහ ශ්‍රේණිය පමණි, උදා: 'CBA'. සම්පූර්ණ අංකය නොවේ.",
           "மாகாண எழுத்துகளும் தொடரும் மட்டும், உதா: 'CBA'. முழு இலக்கம் வேண்டாம்."))
attr("chassis_no", ("Chassis number", "චැසි අංකය", "சேசிஸ் இலக்கம்"), "text", "private", private=True, max=30,
     help=("Never shown. Used only to find the same vehicle advertised from several accounts.",
           "කිසිවිටෙක පෙන්වනු නොලැබේ. එකම වාහනය ගිණුම් කිහිපයකින් දැන්වීම් කර ඇත්දැයි සොයා ගැනීමට පමණි.",
           "ஒருபோதும் காட்டப்படாது. ஒரே வாகனம் பல கணக்குகளில் விளம்பரப்படுத்தப்பட்டுள்ளதா என அறிய மட்டுமே."))
attr("vehicle_features", ("Features", "පහසුකම්", "வசதிகள்"), "multiselect", "features")
attr("leasing", ("Leasing", "ලීසිං", "லீசிங்"), "select", "details")
attr("exchange", ("Exchange considered", "හුවමාරුවට සලකා බලනු ලැබේ", "மாற்றீடு பரிசீலிக்கப்படும்"), "boolean", "extras")
attr("payload_kg", ("Payload", "භාර ධාරිතාව", "சுமை கொள்ளளவு"), "integer", "details", unit="kg", min=100, max=60_000)
attr("seats", ("Seats", "ආසන ගණන", "இருக்கைகள்"), "integer", "details", min=1, max=90)
attr("truck_body", ("Body", "බඳ", "உடல் அமைப்பு"), "select", "details")
attr("machinery_type", ("Machine type", "යන්ත්‍ර වර්ගය", "இயந்திர வகை"), "select", "basics", vision="a photo of a {}")
attr("operating_hours", ("Operating hours", "ක්‍රියාකාරී පැය", "இயங்கிய மணித்தியாலங்கள்"), "integer", "details", min=0, max=200_000)
attr("bike_type", ("Type", "වර්ගය", "வகை"), "select", "basics", vision="a photo of a {}")
attr("start_type", ("Start type", "ස්ටාර්ට් කරන ක්‍රමය", "ஸ்டார்ட் முறை"), "select", "details")
attr("stroke", ("Engine stroke", "එන්ජින් ස්ට්‍රෝක්", "இயந்திர ஸ்ட்ரோக்"), "select", "details")
attr("meter_fitted", ("Meter fitted", "මීටරය සවි කර ඇත", "மீட்டர் பொருத்தப்பட்டுள்ளது"), "boolean", "extras")
attr("bicycle_type", ("Bicycle type", "බයිසිකල් වර්ගය", "சைக்கிள் வகை"), "select", "basics")
attr("boat_type", ("Boat type", "බෝට්ටු වර්ගය", "படகு வகை"), "select", "basics")
attr("part_type", ("Part type", "කොටසේ වර්ගය", "பாகத்தின் வகை"), "select", "basics")
attr("part_vehicle_type", ("For vehicle type", "වාහන වර්ගය", "வாகன வகை"), "select", "basics")
attr("compatible_brand", ("Fits brand", "ගැළපෙන වෙළඳ නාමය", "பொருந்தும் வர்த்தக நாமம்"), "text", "details", max=40)
attr("compatible_model", ("Fits model", "ගැළපෙන මාදිලිය", "பொருந்தும் மாடல்"), "text", "details", max=60)
attr("part_origin", ("Genuine or after-market", "ප්‍රකෘති හෝ වෙනත් නිෂ්පාදන", "அசல் அல்லது பிற தயாரிப்பு"), "select", "details")
attr("rental_vehicle_type", ("Vehicle type", "වාහන වර්ගය", "வாகன வகை"), "select", "basics")
attr("driver_option", ("Driver", "රියදුරු", "சாரதி"), "select", "basics")
attr("rate_period", ("Rate per", "ගාස්තුව අය කරන්නේ", "கட்டணம்"), "select", "basics")
attr("deposit", ("Deposit", "තැන්පතුව", "வைப்புத்தொகை"), "integer", "details", unit="rupee", min=0, max=10_000_000)
attr("vehicle_service_type", ("Service type", "සේවා වර්ගය", "சேவை வகை"), "select", "basics")

# --- property
attr("property_type", ("Property type", "දේපළ වර්ගය", "சொத்து வகை"), "select", "basics", vision="a photo of a {}")
attr("bedrooms", ("Bedrooms", "නිදන කාමර", "படுக்கையறைகள்"), "integer", "basics", min=0, max=20,
     help=("0 means a studio.", "0 යනු ස්ටුඩියෝ එකකි.", "0 என்றால் ஸ்டுடியோ."))
attr("bathrooms", ("Bathrooms", "නාන කාමර", "குளியலறைகள்"), "integer", "basics", min=0, max=20)
attr("floor_area_sqft", ("Floor area", "බිම් වර්ගඵලය", "தரைப் பரப்பளவு"), "decimal", "basics", unit="sqft", min=100, max=100_000)
attr("land_size", ("Land size", "ඉඩමේ ප්‍රමාණය", "காணியின் அளவு"), "decimal", "basics", units=["perch", "acre"], min=0.5, max=100_000,
     note="Stored in perches; acres converted (1 acre = 160 perches).")
attr("floors", ("Number of floors", "මහල් ගණන", "மாடிகளின் எண்ணிக்கை"), "integer", "details", min=1, max=100)
attr("floor_number", ("Floor number", "මහල් අංකය", "மாடி இலக்கம்"), "integer", "details", min=0, max=100)
attr("furnishing", ("Furnishing", "ගෘහ භාණ්ඩ", "தளபாட வசதி"), "select", "details")
attr("parking_spaces", ("Parking spaces", "වාහන නැවැත්වීමේ ඉඩ", "வாகனத் தரிப்பிடங்கள்"), "integer", "details", min=0, max=20)
attr("building_age", ("Age of building", "ගොඩනැගිල්ලේ වයස", "கட்டடத்தின் வயது"), "select", "details")
attr("deed_type", ("Deed", "ඔප්පුව", "உறுதி"), "select", "details",
     help=("'Clear deed' means a freehold title with no dispute. Choose 'Other' for permits, grants or leases and explain in the description.",
           "'පැහැදිලි ඔප්පුව' යනු ආරවුලක් නොමැති සින්නක්කර හිමිකමකි. බලපත්‍ර, ප්‍රදාන හෝ බදු සඳහා 'වෙනත්' තෝරා විස්තරයේ පැහැදිලි කරන්න.",
           "'தெளிவான உறுதி' என்றால் பிணக்கு இல்லாத முழு உரிமை. அனுமதிப்பத்திரம், அளிப்பு அல்லது குத்தகைக்கு 'பிற' என்பதைத் தெரிவுசெய்து விளக்கத்தில் குறிப்பிடவும்."))
attr("advertised_by", ("Advertised by", "දැන්වීම පළ කරන්නේ", "விளம்பரம் செய்பவர்"), "select", "basics",
     help=("Shown on the ad. Agents must choose 'Agent'.", "දැන්වීමේ පෙන්වනු ලැබේ. තැරැව්කරුවන් 'තැරැව්කරු' තෝරාගත යුතුය.",
           "விளம்பரத்தில் காட்டப்படும். தரகர்கள் 'தரகர்' என்பதைத் தெரிவுசெய்ய வேண்டும்."))
attr("property_features", ("Features", "පහසුකම්", "வசதிகள்"), "multiselect", "features")
attr("road_access_ft", ("Road access width", "ප්‍රවේශ මාර්ගයේ පළල", "வீதியின் அகலம்"), "decimal", "details", unit="ft", min=1, max=200)
attr("map_pin", ("Approximate location on map", "සිතියමේ ආසන්න ස්ථානය", "வரைபடத்தில் தோராயமான இடம்"), "location", "extras",
     help=("Shown rounded to about 500 m, never the exact place.", "මීටර් 500 පමණ නිරවද්‍යතාවයකින් පමණක් පෙන්වයි; නිශ්චිත ස්ථානය කිසිවිටෙක නොවේ.",
           "சுமார் 500 மீட்டர் துல்லியத்தில் மட்டும் காட்டப்படும்; சரியான இடம் ஒருபோதும் இல்லை."),
     note="'location' is not in the type list of 07 §2.2; add it there or drop this field.")
attr("land_type", ("Land type", "ඉඩම් වර්ගය", "காணி வகை"), "select", "basics")
attr("price_basis", ("Price is", "මිල", "விலை"), "select", "basics")
attr("road_frontage_ft", ("Road frontage", "පාරට මුහුණත", "வீதி முகப்பு"), "decimal", "details", unit="ft", min=1, max=5_000)
attr("electricity", ("Electricity available", "විදුලිය ඇත", "மின்சாரம் உண்டு"), "boolean", "features")
attr("water", ("Water available", "ජලය ඇත", "நீர் வசதி உண்டு"), "boolean", "features")
attr("rent_period", ("Rent per", "කුලිය", "வாடகை"), "select", "basics")
attr("advance_months", ("Advance (months of rent)", "අත්තිකාරම් (මාස ගණන)", "முற்பணம் (மாதங்கள்)"), "integer", "basics", unit="month", min=0, max=60,
     help=("How many months of rent are asked in advance or as key money. Shown on the ad.",
           "කල්තියා හෝ යතුරු මුදල ලෙස ඉල්ලන කුලී මාස ගණන. දැන්වීමේ පෙන්වනු ලැබේ.",
           "முன்கூட்டியே அல்லது சாவிப் பணமாகக் கேட்கப்படும் வாடகை மாதங்கள். விளம்பரத்தில் காட்டப்படும்."))
attr("min_lease_months", ("Minimum lease", "අවම බදු කාලය", "குறைந்தபட்ச குத்தகைக் காலம்"), "integer", "details", unit="month", min=1, max=360)
attr("available_from", ("Available from", "ලබා ගත හැකි දිනය", "கிடைக்கும் திகதி"), "date", "details")
attr("suitable_for", ("Suitable for", "සුදුසු වන්නේ", "பொருத்தமானது"), "select", "details")
attr("bills_included", ("Bills included", "බිල්පත් ඇතුළත්", "கட்டணங்கள் உள்ளடங்கும்"), "boolean", "details")
attr("commercial_type", ("Commercial property type", "වාණිජ දේපළ වර්ගය", "வணிகச் சொத்து வகை"), "select", "basics")
attr("sleeps", ("Sleeps", "නවාතැන් ගත හැකි පුද්ගලයින්", "தங்கக்கூடியவர்கள்"), "integer", "basics", min=1, max=100)
attr("min_nights", ("Minimum nights", "අවම රාත්‍රී ගණන", "குறைந்தபட்ச இரவுகள்"), "integer", "details", unit="night", min=1, max=60)

# --- mobiles, tablets, electronics
attr("mobile_brand", ("Brand", "වෙළඳ නාමය", "வர்த்தக நாமம்"), "select", "basics")
attr("mobile_model", ("Model", "මාදිලිය", "மாடல்"), "dependent_select", "basics", depends_on="mobile_brand")
attr("storage", ("Storage", "ගබඩා ධාරිතාව", "சேமிப்பகம்"), "select", "basics")
attr("ram", ("RAM", "RAM", "RAM"), "select", "details")
attr("warranty", ("Warranty", "වගකීම", "உத்தரவாதம்"), "select", "basics")
attr("warranty_months", ("Warranty left", "ඉතිරි වගකීම් කාලය", "மீதமுள்ள உத்தரவாதக் காலம்"), "integer", "basics", unit="month", min=1, max=120,
     visible_when={"warranty": ["shop", "company"]})
attr("network", ("Network", "ජාලය", "வலையமைப்பு"), "select", "details")
attr("dual_sim", ("Dual SIM", "ද්විත්ව SIM", "இரட்டை SIM"), "boolean", "details")
attr("battery_health", ("Battery health", "බැටරි තත්ත්වය", "பற்றரி நிலை"), "integer", "details", unit="percent", min=1, max=100,
     visible_when={"condition": ["used", "refurbished"]})
attr("included_items", ("Included", "ඇතුළත් වන්නේ", "உள்ளடங்குபவை"), "multiselect", "extras")
attr("imei", ("IMEI number", "IMEI අංකය", "IMEI இலக்கம்"), "text", "private", private=True, max=15,
     help=("Never shown. Used only to find the same phone advertised from several accounts.",
           "කිසිවිටෙක පෙන්වනු නොලැබේ. එකම දුරකථනය ගිණුම් කිහිපයකින් දැන්වීම් කර ඇත්දැයි සොයා ගැනීමට පමණි.",
           "ஒருபோதும் காட்டப்படாது. ஒரே தொலைபேசி பல கணக்குகளில் விளம்பரப்படுத்தப்பட்டுள்ளதா என அறிய மட்டுமே."),
     note="Validation: exactly 15 digits.")
attr("mobile_accessory_type", ("Accessory type", "උපාංග වර්ගය", "துணைக்கருவி வகை"), "select", "basics")
attr("mobile_part_type", ("Part type", "කොටසේ වර්ගය", "பாகத்தின் வகை"), "select", "basics")
attr("computer_brand", ("Brand", "වෙළඳ නාමය", "வர்த்தக நாமம்"), "select", "basics")
attr("model_text", ("Model", "මාදිලිය", "மாடல்"), "text", "basics", max=60)
attr("processor", ("Processor", "ප්‍රොසෙසරය", "செயலி"), "select", "basics")
attr("storage_type", ("Storage type", "ගබඩා වර්ගය", "சேமிப்பக வகை"), "select", "details")
attr("screen_size_in", ("Screen size", "තිරයේ ප්‍රමාණය", "திரை அளவு"), "decimal", "details", unit="inch", min=1, max=120)
attr("graphics", ("Graphics", "ග්‍රැෆික්ස්", "கிராஃபிக்ஸ்"), "select", "details")
attr("computer_part_type", ("Item type", "භාණ්ඩ වර්ගය", "பொருள் வகை"), "select", "basics")
attr("tv_brand", ("Brand", "වෙළඳ නාමය", "வர்த்தக நாமம்"), "select", "basics")
attr("tv_type", ("Display type", "තිර වර්ගය", "திரை வகை"), "select", "details")
attr("smart_tv", ("Smart TV", "ස්මාර්ට් TV", "ஸ்மார்ட் டிவி"), "boolean", "details")
attr("audio_type", ("Item type", "භාණ්ඩ වර්ගය", "பொருள் வகை"), "select", "basics")
attr("camera_type", ("Item type", "භාණ්ඩ වර්ගය", "பொருள் வகை"), "select", "basics")
attr("console_type", ("Item type", "භාණ්ඩ වර්ගය", "பொருள் வகை"), "select", "basics")
attr("appliance_type", ("Appliance type", "උපකරණ වර්ගය", "உபகரண வகை"), "select", "basics")
attr("appliance_brand", ("Brand", "වෙළඳ නාමය", "வர்த்தக நாமம்"), "select", "basics")
attr("capacity", ("Capacity", "ධාරිතාව", "கொள்ளளவு"), "decimal", "details", units=["litre", "kg"], min=0.1, max=2_000)
attr("ac_brand", ("Brand", "වෙළඳ නාමය", "வர்த்தக நாமம்"), "select", "basics")
attr("capacity_btu", ("Cooling capacity", "සිසිලන ධාරිතාව", "குளிரூட்டும் திறன்"), "select", "basics")
attr("ac_type", ("Type", "වර්ගය", "வகை"), "select", "basics")
attr("installation_included", ("Installation included", "සවි කිරීම ඇතුළත්", "பொருத்துதல் உள்ளடங்கும்"), "boolean", "extras")

# --- general-purpose (Open categories)
attr("brand_text", ("Brand", "වෙළඳ නාමය", "வர்த்தக நாமம்"), "text", "basics", max=40)
attr("item_type", ("Item type", "භාණ්ඩ වර්ගය", "பொருள் வகை"), "text", "basics", max=60,
     note="Free text: not filterable. Turn into a select list once 'Other' values show what people post (07 §5).")
attr("furniture_type", ("Furniture type", "ගෘහ භාණ්ඩ වර්ගය", "தளபாட வகை"), "select", "basics")
attr("material", ("Material", "ද්‍රව්‍යය", "மூலப்பொருள்"), "select", "details")
attr("delivery_available", ("Delivery available", "බෙදාහැරීම ඇත", "விநியோக வசதி உண்டு"), "boolean", "extras")
attr("for_whom", ("For", "කා සඳහාද", "யாருக்கு"), "select", "basics")
attr("clothing_type", ("Clothing type", "ඇඳුම් වර්ගය", "ஆடை வகை"), "select", "basics")
attr("size", ("Size", "ප්‍රමාණය", "அளவு"), "text", "details", max=20)
attr("jewellery_material", ("Material", "ද්‍රව්‍යය", "உலோகம் / பொருள்"), "select", "details")
attr("age_period", ("Age or period", "කාල පරිච්ඡේදය", "காலப்பகுதி"), "text", "details", max=40)
attr("age_group", ("Age group", "වයස් කාණ්ඩය", "வயதுப் பிரிவு"), "select", "details")
attr("power_source", ("Power source", "බල ප්‍රභවය", "சக்தி மூலம்"), "select", "details")
attr("building_material", ("Material", "ද්‍රව්‍ය වර්ගය", "பொருள் வகை"), "select", "basics")
attr("sale_unit", ("Sold per", "විකුණන ඒකකය", "விற்பனை அலகு"), "select", "basics")
attr("power_product_type", ("Product type", "නිෂ්පාදන වර්ගය", "தயாரிப்பு வகை"), "select", "basics")
attr("power_capacity", ("Capacity", "ධාරිතාව", "கொள்ளளவு"), "decimal", "basics", units=["kw", "kva"], min=0.1, max=5_000)
attr("quantity", ("Quantity", "ප්‍රමාණය", "அளவு"), "text", "details", max=40,
     help=("For example '50 kg' or '200 plants'.", "උදා: 'කි.ග්‍රෑ. 50' හෝ 'පැළ 200'.", "உதா: '50 கி.கி.' அல்லது '200 கன்றுகள்'."))
attr("organic", ("Organic", "කාබනික", "சேதனப் பசளை முறை"), "boolean", "details")

# --- animals (gated), education
attr("animal_type", ("Animal", "සත්වයා", "விலங்கு"), "select", "basics")
attr("breed", ("Breed", "ප්‍රභේදය", "இனம்"), "text", "details", max=40)
attr("animal_age", ("Age", "වයස", "வயது"), "integer", "basics", units=["month", "year"], min=0, max=600,
     note="Stored in months; years converted.")
attr("sex", ("Sex", "ලිංගභාවය", "பால்"), "select", "details")
attr("vaccinated", ("Vaccinated", "එන්නත් කර ඇත", "தடுப்பூசி போடப்பட்டது"), "boolean", "details")
attr("subject", ("Subject", "විෂය", "பாடம்"), "text", "basics", max=60)
attr("education_level", ("Level", "මට්ටම", "மட்டம்"), "select", "basics")
attr("teaching_mode", ("Mode", "ක්‍රමය", "முறை"), "multiselect", "basics")
attr("medium", ("Medium", "මාධ්‍යය", "மொழிமூலம்"), "multiselect", "basics")
attr("course_field", ("Field of study", "අධ්‍යයන ක්ෂේත්‍රය", "கற்கைத் துறை"), "text", "basics", max=60)
attr("duration_months", ("Duration", "කාලසීමාව", "காலம்"), "integer", "details", unit="month", min=1, max=120)

# --- services (K-5-18; 07 §4.10). One "service type" list; each subcategory offers its own part of it.
attr("service_type", ("Service type", "සේවා වර්ගය", "சேவை வகை"), "select", "basics",
     note="The subcategories are ikman's (research note A); the types inside each are Claude's proposal [A].")
attr("service_area", ("Service area", "සේවා සපයන ප්‍රදේශ", "சேவை வழங்கும் பகுதிகள்"), "multiselect", "basics",
     help=("Choose every district you work in.", "ඔබ සේවා සපයන සෑම දිස්ත්‍රික්කයක්ම තෝරන්න.", "நீங்கள் சேவை வழங்கும் ஒவ்வொரு மாவட்டத்தையும் தெரிவு செய்யுங்கள்."),
     note="The 25 districts, spelled as in data/locations.")
attr("experience_years", ("Experience (years)", "පළපුරුද්ද (අවුරුදු)", "அனுபவம் (வருடங்கள்)"), "integer", "details", min=0, max=60)
attr("business_registered", ("Registered business", "ලියාපදිංචි ව්‍යාපාරයකි", "பதிவு செய்யப்பட்ட வணிகம்"), "boolean", "details",
     help=("Tick only if the business has a business registration certificate. Marketeka has not checked it.",
           "ව්‍යාපාර ලියාපදිංචි සහතිකයක් ඇත්නම් පමණක් තෝරන්න. මාකටේකා එය පරීක්ෂා කර නැත.",
           "வணிகப் பதிவுச் சான்றிதழ் இருந்தால் மட்டும் தெரிவு செய்யுங்கள். மார்க்கெட்டேகா அதைச் சரிபார்க்கவில்லை."))

ATTRIBUTES = A

# ---------------------------------------------------------------- options
# attribute key -> list of (option key, (en, si, ta))
YES_NO = None  # booleans have no option rows

OPTIONS = {
    "condition": [
        ("new", ("New", "නව", "புதியது")),
        ("used", ("Used", "පාවිච්චි කළ", "பாவித்தது")),
        ("reconditioned", ("Reconditioned", "රීකන්ඩිෂන්", "ரீகண்டிஷன்")),
        ("refurbished", ("Refurbished", "ප්‍රතිසංස්කරණය කළ", "புதுப்பிக்கப்பட்டது")),
    ],
    "fuel": [
        ("petrol", ("Petrol", "පෙට්‍රල්", "பெற்றோல்")),
        ("diesel", ("Diesel", "ඩීසල්", "டீசல்")),
        ("hybrid", ("Hybrid", "හයිබ්‍රිඩ්", "ஹைபிரிட்")),
        ("plug_in_hybrid", ("Plug-in hybrid", "ප්ලග්-ඉන් හයිබ්‍රිඩ්", "பிளக்-இன் ஹைபிரிட்")),
        ("electric", ("Electric", "විදුලි", "மின்சாரம்")),
        ("cng_lpg", ("Gas (CNG / LPG)", "ගෑස් (CNG / LPG)", "எரிவாயு (CNG / LPG)")),
    ],
    "transmission": [
        ("automatic", ("Automatic", "ස්වයංක්‍රීය", "தானியங்கி")),
        ("manual", ("Manual", "අතින් (මැනුවල්)", "கைமுறை (மெனுவல்)")),
        ("tiptronic", ("Tiptronic", "ටිප්ට්‍රොනික්", "டிப்ட்ரோனிக்")),
    ],
    "body_type": [
        ("hatchback", ("Hatchback", "හැච්බැක්", "ஹேட்ச்பேக்")),
        ("saloon", ("Saloon / sedan", "සැලූන් / සෙඩාන්", "சலூன் / செடான்")),
        ("estate", ("Estate / wagon", "එස්ටේට් / වැගන්", "எஸ்டேட் / வேகன்")),
        ("suv", ("SUV", "SUV", "SUV")),
        ("coupe", ("Coupé", "කූපේ", "கூபே")),
        ("convertible", ("Convertible", "කන්වර්ටිබල්", "கன்வர்ட்டிபிள்")),
        ("mpv", ("MPV / people carrier", "MPV", "MPV")),
        ("pickup", ("Pickup / double cab", "පිකප් / ඩබල් කැබ්", "பிக்கப் / டபிள் கேப்")),
    ],
    "colour": [
        ("white", ("White", "සුදු", "வெள்ளை")),
        ("black", ("Black", "කළු", "கறுப்பு")),
        ("silver", ("Silver", "රිදී", "வெள்ளி")),
        ("grey", ("Grey", "අළු", "சாம்பல்")),
        ("blue", ("Blue", "නිල්", "நீலம்")),
        ("red", ("Red", "රතු", "சிவப்பு")),
        ("green", ("Green", "කොළ", "பச்சை")),
        ("brown", ("Brown", "දුඹුරු", "மண்ணிறம்")),
        ("beige", ("Beige / gold", "බෙස් / රන්වන්", "பழுப்பு / தங்க நிறம்")),
        ("yellow", ("Yellow", "කහ", "மஞ்சள்")),
        ("orange", ("Orange", "තැඹිලි", "செம்மஞ்சள்")),
        ("purple", ("Purple", "දම්", "ஊதா")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "vehicle_features": [
        ("ac", ("Air conditioning", "වායු සමීකරණය (A/C)", "குளிரூட்டி (A/C)")),
        ("power_steering", ("Power steering", "පවර් ස්ටියරින්", "பவர் ஸ்டீயரிங்")),
        ("power_windows", ("Power windows (power shutters)", "පවර් ෂටර් (ජනේල)", "பவர் ஷட்டர் (ஜன்னல்கள்)")),
        ("reverse_camera", ("Reverse camera", "රිවර්ස් කැමරාව", "ரிவர்ஸ் கேமரா")),
        ("airbags", ("Airbags", "එයාර් බෑග්", "ஏர்பேக்குகள்")),
        ("abs", ("ABS brakes", "ABS තිරිංග", "ABS பிரேக்")),
        ("alloy_wheels", ("Alloy wheels", "ඇලෝයි රෝද", "அலாய் சக்கரங்கள்")),
        ("sunroof", ("Sunroof", "සන්රූෆ්", "சன்ரூஃப்")),
        ("push_start", ("Push start", "පුෂ් ස්ටාර්ට්", "புஷ் ஸ்டார்ட்")),
    ],
    "leasing": [
        ("no_lease", ("No lease", "ලීසිං නැත", "லீசிங் இல்லை")),
        ("seller_settles", ("Lease to be settled by seller", "ලීසිං එක විකුණුම්කරු විසින් පියවයි", "லீசிங்கை விற்பனையாளர் செலுத்தி முடிப்பார்")),
        ("transferable", ("Lease can be transferred", "ලීසිං එක පවරා ගත හැක", "லீசிங்கை மாற்றிக்கொள்ளலாம்")),
    ],
    "truck_body": [
        ("tipper", ("Tipper", "ටිපර්", "டிப்பர்")),
        ("freezer", ("Freezer", "ශීතකරණ", "குளிரூட்டப்பட்டது")),
        ("flatbed", ("Flatbed", "පැතලි බඳ", "தட்டையான பெட்டி")),
        ("box", ("Box body", "කොටු බඳ", "பெட்டி உடல்")),
        ("crew_cab", ("Crew cab", "ක්‍රූ කැබ්", "குரூ கேப்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "machinery_type": [
        ("excavator", ("Excavator", "එක්ස්කැවේටරය (බැකෝ)", "அகழ்வு இயந்திரம்")),
        ("backhoe", ("Backhoe loader (JCB)", "බැක්හෝ ලෝඩර් (JCB)", "பேக்ஹோ லோடர் (JCB)")),
        ("tractor_2w", ("Two-wheel tractor (land master)", "අත් ට්‍රැක්ටරය (ලෑන්ඩ් මාස්ටර්)", "இரு சக்கர உழவு இயந்திரம் (லேண்ட் மாஸ்டர்)")),
        ("tractor_4w", ("Four-wheel tractor", "රෝද හතරේ ට්‍රැක්ටරය", "நான்கு சக்கர உழவு இயந்திரம்")),
        ("forklift", ("Forklift", "ෆෝක්ලිෆ්ට්", "ஃபோர்க்லிஃப்ட்")),
        ("roller", ("Road roller", "රෝලරය", "உருளை இயந்திரம்")),
        ("crane", ("Crane", "දොඹකරය", "பாரந்தூக்கி")),
        ("harvester", ("Harvester", "අස්වනු නෙළන යන්ත්‍රය", "அறுவடை இயந்திரம்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "bike_type": [
        ("motorbike", ("Motorbike", "යතුරුපැදිය", "மோட்டார் சைக்கிள்")),
        ("scooter", ("Scooter", "ස්කූටරය", "ஸ்கூட்டர்")),
        ("sports", ("Sports bike", "ස්පෝට්ස් බයික්", "ஸ்போர்ட்ஸ் பைக்")),
        ("off_road", ("Off-road / trail", "ඕෆ්-රෝඩ් / ට්‍රේල්", "ஓஃப்-ரோட் / டிரெயில்")),
        ("e_bike", ("Electric bike", "විදුලි බයික්", "மின்சார பைக்")),
    ],
    "start_type": [
        ("kick", ("Kick start", "කික් ස්ටාර්ට්", "கிக் ஸ்டார்ட்")),
        ("electric", ("Self start", "සෙල්ෆ් ස්ටාර්ට්", "செல்ஃப் ஸ்டார்ட்")),
        ("both", ("Both", "දෙකම", "இரண்டும்")),
    ],
    "stroke": [
        ("two", ("2-stroke", "ස්ට්‍රෝක් 2", "2-ஸ்ட்ரோக்")),
        ("four", ("4-stroke", "ස්ට්‍රෝක් 4", "4-ஸ்ட்ரோக்")),
    ],
    "bicycle_type": [
        ("mountain", ("Mountain", "කඳු (Mountain)", "மலை (Mountain)")),
        ("road", ("Road / racing", "රේසිං", "பந்தய")),
        ("city", ("City / everyday", "සාමාන්‍ය", "சாதாரண")),
        ("kids", ("Children's", "ළමා", "சிறுவர்")),
        ("electric", ("Electric", "විදුලි", "மின்சார")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "boat_type": [
        ("fishing", ("Fishing boat", "ධීවර බෝට්ටුව", "மீன்பிடிப் படகு")),
        ("oru", ("Oru / canoe", "ඔරුව", "தோணி")),
        ("dinghy", ("Dinghy / fibre boat", "ෆයිබර් බෝට්ටුව", "ஃபைபர் படகு")),
        ("leisure", ("Leisure / speed boat", "විනෝද / වේගවත් බෝට්ටුව", "உல்லாச / வேகப் படகு")),
        ("engine", ("Outboard engine", "බෝට්ටු එන්ජිම", "படகு இயந்திரம்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "part_type": [
        ("engine", ("Engine and gearbox parts", "එන්ජින් සහ ගියර් කොටස්", "இயந்திர மற்றும் கியர் பாகங்கள்")),
        ("body", ("Body parts", "බඳ කොටස්", "உடல் பாகங்கள்")),
        ("lights", ("Lights", "ලයිට්", "விளக்குகள்")),
        ("electrical", ("Electrical parts", "විදුලි කොටස්", "மின் பாகங்கள்")),
        ("tyres_wheels", ("Tyres and wheels", "ටයර් සහ රෝද", "டயர்கள் மற்றும் சக்கரங்கள்")),
        ("battery", ("Batteries", "බැටරි", "பற்றரிகள்")),
        ("audio", ("Audio and electronics", "ශ්‍රව්‍ය සහ ඉලෙක්ට්‍රොනික", "ஒலி மற்றும் இலத்திரனியல்")),
        ("interior", ("Interior and seats", "ඇතුළත කොටස් සහ ආසන", "உட்புற பாகங்கள் மற்றும் இருக்கைகள்")),
        ("suspension_brakes", ("Suspension and brakes", "සස්පෙන්ෂන් සහ තිරිංග", "சஸ்பென்ஷன் மற்றும் பிரேக்")),
        ("oils", ("Oils and fluids", "තෙල් සහ ද්‍රව", "எண்ணெய்கள் மற்றும் திரவங்கள்")),
        ("accessories", ("Accessories", "උපාංග", "துணைக்கருவிகள்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "part_vehicle_type": [
        ("car", ("Car / SUV / van", "කාර් / SUV / වෑන්", "கார் / SUV / வேன்")),
        ("motorbike", ("Motorbike / scooter", "යතුරුපැදි / ස්කූටර්", "மோட்டார் சைக்கிள் / ஸ்கூட்டர்")),
        ("three_wheeler", ("Three-wheeler", "ත්‍රිරෝද රථය", "முச்சக்கர வண்டி")),
        ("lorry_bus", ("Lorry / bus", "ලොරි / බස්", "லொறி / பேருந்து")),
        ("machinery", ("Machinery / tractor", "යන්ත්‍ර / ට්‍රැක්ටර්", "இயந்திரம் / உழவு இயந்திரம்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "part_origin": [
        ("genuine", ("Genuine", "ප්‍රකෘති (Genuine)", "அசல் (Genuine)")),
        ("aftermarket", ("After-market", "වෙනත් නිෂ්පාදන", "பிற தயாரிப்பு")),
    ],
    "rental_vehicle_type": [
        ("car", ("Car", "කාර්", "கார்")),
        ("van", ("Van", "වෑන්", "வேன்")),
        ("suv", ("SUV / jeep", "SUV / ජීප්", "SUV / ஜீப்")),
        ("bus", ("Bus", "බස්", "பேருந்து")),
        ("lorry", ("Lorry", "ලොරි", "லொறி")),
        ("motorbike", ("Motorbike / scooter", "යතුරුපැදි / ස්කූටර්", "மோட்டார் சைக்கிள் / ஸ்கூட்டர்")),
        ("three_wheeler", ("Three-wheeler", "ත්‍රිරෝද රථය", "முச்சக்கர வண்டி")),
        ("machinery", ("Machinery", "යන්ත්‍රෝපකරණ", "இயந்திரங்கள்")),
    ],
    "driver_option": [
        ("with_driver", ("With driver", "රියදුරු සමඟ", "சாரதியுடன்")),
        ("self_drive", ("Self-drive", "රියදුරු රහිතව", "சாரதி இல்லாமல்")),
        ("either", ("Either", "ඕනෑම එකක්", "எதுவும்")),
    ],
    "rate_period": [
        ("hour", ("Hour", "පැයකට", "மணித்தியாலத்துக்கு")),
        ("day", ("Day", "දිනකට", "நாளுக்கு")),
        ("week", ("Week", "සතියකට", "வாரத்துக்கு")),
        ("month", ("Month", "මාසයකට", "மாதத்துக்கு")),
        ("km", ("Kilometre", "කිලෝමීටරයකට", "கிலோமீட்டருக்கு")),
    ],
    "vehicle_service_type": [
        ("repair", ("Repairs and servicing", "අලුත්වැඩියා සහ සර්විස්", "பழுதுபார்ப்பு மற்றும் சேவிஸ்")),
        ("body_paint", ("Body and paint", "බොඩි සහ පේන්ට්", "பொடி மற்றும் பெயின்ட்")),
        ("detailing", ("Cleaning and detailing", "පිරිසිදු කිරීම", "சுத்தம் செய்தல்")),
        ("towing", ("Towing", "ඇදගෙන යාම (ටෝයිං)", "இழுத்துச் செல்லல்")),
        ("inspection", ("Inspection", "පරීක්ෂා කිරීම", "பரிசோதனை")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    # property
    "property_type": [
        ("house", ("House", "නිවස", "வீடு")),
        ("villa", ("Villa", "විලා", "வில்லா")),
        ("bungalow", ("Bungalow", "බංගලාව", "பங்களா")),
        ("annex", ("Annex", "ඇනෙක්ස්", "அனெக்ஸ்")),
        ("apartment", ("Apartment", "මහල් නිවාසය", "அடுக்குமாடி வீடு")),
        ("penthouse", ("Penthouse", "පෙන්ට්හවුස්", "பென்ட்ஹவுஸ்")),
        ("room", ("Room", "කාමරය", "அறை")),
        ("boarding", ("Boarding place", "බෝඩිම", "தங்குமிடம் (போடிங்)")),
    ],
    "furnishing": [
        ("unfurnished", ("Unfurnished", "ගෘහ භාණ්ඩ නැත", "தளபாடங்கள் இல்லை")),
        ("semi", ("Semi-furnished", "අර්ධ වශයෙන් ගෘහ භාණ්ඩ සහිත", "பகுதி தளபாடங்களுடன்")),
        ("furnished", ("Furnished", "ගෘහ භාණ්ඩ සහිත", "தளபாடங்களுடன்")),
    ],
    "building_age": [
        ("under_construction", ("Under construction", "ඉදිවෙමින් පවතී", "கட்டுமானத்தில் உள்ளது")),
        ("new", ("New", "අලුත්", "புதியது")),
        ("1_5", ("1–5 years", "අවුරුදු 1–5", "1–5 வருடங்கள்")),
        ("6_10", ("6–10 years", "අවුරුදු 6–10", "6–10 வருடங்கள்")),
        ("11_20", ("11–20 years", "අවුරුදු 11–20", "11–20 வருடங்கள்")),
        ("20_plus", ("Over 20 years", "අවුරුදු 20 ට වැඩි", "20 வருடங்களுக்கு மேல்")),
    ],
    "deed_type": [
        ("clear", ("Clear deed", "පැහැදිලි ඔප්පුව", "தெளிவான உறுதி")),
        ("other", ("Other (explain in description)", "වෙනත් (විස්තරයේ සඳහන් කරන්න)", "பிற (விளக்கத்தில் குறிப்பிடவும்)")),
    ],
    "advertised_by": [
        ("owner", ("Owner", "අයිතිකරු", "உரிமையாளர்")),
        ("agent", ("Agent", "තැරැව්කරු", "தரகர்")),
        ("developer", ("Developer", "සංවර්ධක සමාගම", "அபிவிருத்தியாளர்")),
    ],
    "property_features": [
        ("ac", ("Air conditioning", "වායු සමීකරණය", "குளிரூட்டி")),
        ("hot_water", ("Hot water", "උණු වතුර", "சுடுநீர்")),
        ("garden", ("Garden", "වත්ත", "தோட்டம்")),
        ("pool", ("Swimming pool", "පිහිනුම් තටාකය", "நீச்சல் தடாகம்")),
        ("lift", ("Lift", "සෝපානය", "மின்தூக்கி")),
        ("generator", ("Generator", "ජනක යන්ත්‍රය", "மின்பிறப்பாக்கி")),
        ("security", ("Security / CCTV", "ආරක්ෂාව / CCTV", "பாதுகாப்பு / CCTV")),
        ("mains_water", ("Mains water", "නළ ජලය", "குழாய் நீர்")),
        ("well", ("Well", "ළිඳ", "கிணறு")),
        ("solar", ("Solar power", "සූර්ය බලශක්තිය", "சூரிய சக்தி")),
        ("gym", ("Gym", "ව්‍යායාම ශාලාව", "உடற்பயிற்சிக் கூடம்")),
    ],
    "land_type": [
        ("residential", ("Residential", "නේවාසික", "குடியிருப்பு")),
        ("commercial", ("Commercial", "වාණිජ", "வணிக")),
        ("agricultural", ("Agricultural", "කෘෂිකාර්මික", "விவசாய")),
        ("estate", ("Coconut / tea / rubber land", "පොල් / තේ / රබර් ඉඩම", "தென்னை / தேயிலை / இறப்பர் காணி")),
        ("paddy", ("Paddy land", "කුඹුරු ඉඩම", "வயல் காணி")),
        ("bare", ("Bare land", "හිස් ඉඩම", "வெற்றுக் காணி")),
    ],
    "price_basis": [
        ("total", ("Total price", "සම්පූර්ණ මිල", "மொத்த விலை")),
        ("per_perch", ("Per perch", "පර්චසයකට", "ஒரு பேர்ச்சுக்கு")),
        ("per_acre", ("Per acre", "අක්කරයකට", "ஒரு ஏக்கருக்கு")),
    ],
    "rent_period": [
        ("night", ("Night", "රාත්‍රියකට", "இரவுக்கு")),
        ("day", ("Day", "දිනකට", "நாளுக்கு")),
        ("month", ("Month", "මාසයකට", "மாதத்துக்கு")),
        ("year", ("Year", "වසරකට", "வருடத்துக்கு")),
    ],
    "suitable_for": [
        ("family", ("Family", "පවුල", "குடும்பம்")),
        ("students", ("Students", "සිසුන්", "மாணவர்கள்")),
        ("professionals", ("Working professionals", "රැකියා කරන අය", "தொழில் புரிபவர்கள்")),
        ("women", ("Women only", "කාන්තාවන්ට පමණි", "பெண்களுக்கு மட்டும்")),
        ("men", ("Men only", "පිරිමින්ට පමණි", "ஆண்களுக்கு மட்டும்")),
        ("any", ("Anyone", "ඕනෑම අයෙකුට", "எவருக்கும்")),
    ],
    "commercial_type": [
        ("shop", ("Shop", "කඩය / සාප්පුව", "கடை")),
        ("office", ("Office", "කාර්යාලය", "அலுவலகம்")),
        ("warehouse", ("Warehouse / store", "ගබඩාව", "களஞ்சியம்")),
        ("factory", ("Factory", "කර්මාන්තශාලාව", "தொழிற்சாலை")),
        ("hotel", ("Hotel / guest house", "හෝටලය / ආගන්තුක නිවාසය", "ஹோட்டல் / விருந்தினர் இல்லம்")),
        ("building", ("Whole building", "සම්පූර්ණ ගොඩනැගිල්ල", "முழுக் கட்டடம்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    # mobiles and electronics
    "storage": [
        ("16", ("16 GB", "16 GB", "16 GB")), ("32", ("32 GB", "32 GB", "32 GB")), ("64", ("64 GB", "64 GB", "64 GB")),
        ("128", ("128 GB", "128 GB", "128 GB")), ("256", ("256 GB", "256 GB", "256 GB")), ("512", ("512 GB", "512 GB", "512 GB")),
        ("1024", ("1 TB", "1 TB", "1 TB")), ("2048", ("2 TB or more", "2 TB හෝ වැඩි", "2 TB அல்லது அதிகம்")),
    ],
    "ram": [
        ("2", ("2 GB", "2 GB", "2 GB")), ("3", ("3 GB", "3 GB", "3 GB")), ("4", ("4 GB", "4 GB", "4 GB")),
        ("6", ("6 GB", "6 GB", "6 GB")), ("8", ("8 GB", "8 GB", "8 GB")), ("12", ("12 GB", "12 GB", "12 GB")),
        ("16", ("16 GB", "16 GB", "16 GB")), ("24", ("24 GB", "24 GB", "24 GB")), ("32", ("32 GB", "32 GB", "32 GB")),
        ("64", ("64 GB or more", "64 GB හෝ වැඩි", "64 GB அல்லது அதிகம்")),
    ],
    "warranty": [
        ("none", ("No warranty", "වගකීමක් නැත", "உத்தரவாதம் இல்லை")),
        ("shop", ("Shop warranty", "කඩේ වගකීම", "கடை உத்தரவாதம்")),
        ("company", ("Company (agent) warranty", "සමාගම් (නියෝජිත) වගකීම", "நிறுவன (முகவர்) உத்தரவாதம்")),
    ],
    "network": [
        ("4g", ("4G", "4G", "4G")),
        ("5g", ("5G", "5G", "5G")),
    ],
    "included_items": [
        ("box", ("Box", "පෙට්ටිය", "பெட்டி")),
        ("charger", ("Charger", "චාජරය", "சார்ஜர்")),
        ("receipt", ("Receipt / bill", "රිසිට්පත / බිල", "ரசீது / பில்")),
        ("earphones", ("Earphones", "ඉයර්ෆෝන්", "இயர்போன்")),
    ],
    "mobile_accessory_type": [
        ("case", ("Case / cover", "කවරය", "கவர்")),
        ("screen_protector", ("Screen protector", "තිර ආරක්ෂකය", "திரைப் பாதுகாப்பு")),
        ("charger", ("Charger / cable", "චාජර් / කේබල්", "சார்ஜர் / கேபிள்")),
        ("power_bank", ("Power bank", "පවර් බැංකුව", "பவர் பேங்க்")),
        ("headphones", ("Earphones / headphones", "ඉයර්ෆෝන් / හෙඩ්ෆෝන්", "இயர்போன் / ஹெட்போன்")),
        ("memory_card", ("Memory card", "මතක කාඩ්පත", "மெமரி கார்ட்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "mobile_part_type": [
        ("display", ("Display", "ඩිස්ප්ලේ", "டிஸ்ப்ளே")),
        ("battery", ("Battery", "බැටරිය", "பற்றரி")),
        ("back_cover", ("Back cover / housing", "පසු කවරය", "பின் கவர்")),
        ("camera", ("Camera", "කැමරාව", "கேமரா")),
        ("charging_port", ("Charging port", "චාජින් පෝට්", "சார்ஜிங் போர்ட்")),
        ("board", ("Board", "බෝඩ් එක", "போர்ட்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "processor": [
        ("intel_celeron_pentium", ("Intel Celeron / Pentium", "Intel Celeron / Pentium", "Intel Celeron / Pentium")),
        ("intel_i3", ("Intel Core i3", "Intel Core i3", "Intel Core i3")),
        ("intel_i5", ("Intel Core i5", "Intel Core i5", "Intel Core i5")),
        ("intel_i7", ("Intel Core i7", "Intel Core i7", "Intel Core i7")),
        ("intel_i9", ("Intel Core i9", "Intel Core i9", "Intel Core i9")),
        ("intel_ultra", ("Intel Core Ultra", "Intel Core Ultra", "Intel Core Ultra")),
        ("amd_ryzen_3", ("AMD Ryzen 3", "AMD Ryzen 3", "AMD Ryzen 3")),
        ("amd_ryzen_5", ("AMD Ryzen 5", "AMD Ryzen 5", "AMD Ryzen 5")),
        ("amd_ryzen_7", ("AMD Ryzen 7", "AMD Ryzen 7", "AMD Ryzen 7")),
        ("amd_ryzen_9", ("AMD Ryzen 9", "AMD Ryzen 9", "AMD Ryzen 9")),
        ("apple_m", ("Apple M series", "Apple M ශ්‍රේණිය", "Apple M தொடர்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "storage_type": [
        ("ssd", ("SSD", "SSD", "SSD")),
        ("hdd", ("HDD", "HDD", "HDD")),
        ("both", ("SSD + HDD", "SSD + HDD", "SSD + HDD")),
    ],
    "graphics": [
        ("integrated", ("Integrated", "ඒකාබද්ධ (Integrated)", "ஒருங்கிணைந்த (Integrated)")),
        ("dedicated", ("Dedicated graphics card", "වෙනම ග්‍රැෆික්ස් කාඩ්පත", "தனி கிராஃபிக்ஸ் அட்டை")),
    ],
    "computer_part_type": [
        ("monitor", ("Monitor", "මොනිටරය", "மொனிட்டர்")),
        ("keyboard_mouse", ("Keyboard / mouse", "යතුරු පුවරුව / මවුසය", "விசைப்பலகை / மவுஸ்")),
        ("printer", ("Printer / scanner", "මුද්‍රණ යන්ත්‍රය / ස්කෑනරය", "அச்சுப்பொறி / ஸ்கேனர்")),
        ("storage", ("Hard disk / SSD", "හාඩ් ඩිස්ක් / SSD", "ஹார்ட் டிஸ்க் / SSD")),
        ("ram", ("RAM", "RAM", "RAM")),
        ("graphics_card", ("Graphics card", "ග්‍රැෆික්ස් කාඩ්පත", "கிராஃபிக்ஸ் அட்டை")),
        ("cpu_board", ("Processor / motherboard", "ප්‍රොසෙසරය / මදර්බෝඩ්", "செயலி / மதர்போர்ட்")),
        ("networking", ("Router / networking", "රවුටර් / ජාල උපකරණ", "ரவுட்டர் / வலையமைப்பு")),
        ("ups", ("UPS", "UPS", "UPS")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "tv_type": [
        ("led", ("LED / LCD", "LED / LCD", "LED / LCD")),
        ("oled", ("OLED", "OLED", "OLED")),
        ("qled", ("QLED", "QLED", "QLED")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "audio_type": [
        ("speaker", ("Speakers", "ස්පීකර්", "ஸ்பீக்கர்")),
        ("home_theatre", ("Home theatre / soundbar", "හෝම් තියටර් / සවුන්ඩ්බාර්", "ஹோம் தியேட்டர் / சவுண்ட்பார்")),
        ("headphones", ("Headphones / earbuds", "හෙඩ්ෆෝන් / ඉයර්බඩ්ස්", "ஹெட்போன் / இயர்பட்ஸ்")),
        ("amplifier", ("Amplifier / mixer", "ඇම්ප්ලිෆයර් / මික්සර්", "ஆம்ப்ளிஃபையர் / மிக்சர்")),
        ("microphone", ("Microphone", "මයික්‍රෆෝනය", "ஒலிவாங்கி")),
        ("car_audio", ("Car audio", "වාහන ශ්‍රව්‍ය", "வாகன ஒலி")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "camera_type": [
        ("dslr", ("DSLR", "DSLR", "DSLR")),
        ("mirrorless", ("Mirrorless", "මිරර්ලස්", "மிரர்லெஸ்")),
        ("compact", ("Compact", "කොම්පැක්ට්", "கொம்பாக்ட்")),
        ("action", ("Action camera", "ඇක්ෂන් කැමරාව", "ஆக்ஷன் கேமரா")),
        ("drone", ("Drone", "ඩ්‍රෝන", "ட்ரோன்")),
        ("cctv", ("CCTV", "CCTV", "CCTV")),
        ("lens", ("Lens", "කාචය (ලෙන්ස්)", "லென்ஸ்")),
        ("accessory", ("Accessory", "උපාංග", "துணைக்கருவி")),
    ],
    "console_type": [
        ("console", ("Console", "කොන්සෝලය", "கன்சோல்")),
        ("game", ("Game", "ක්‍රීඩාව", "விளையாட்டு")),
        ("accessory", ("Controller / accessory", "කන්ට්‍රෝලර් / උපාංග", "கண்ட்ரோலர் / துணைக்கருவி")),
    ],
    "appliance_type": [
        ("fridge", ("Refrigerator / freezer", "ශීතකරණය / ෆ්‍රීසරය", "குளிர்சாதனப் பெட்டி / உறைவிப்பான்")),
        ("washing_machine", ("Washing machine", "රෙදි සෝදන යන්ත්‍රය", "சலவை இயந்திரம்")),
        ("cooker", ("Cooker / oven", "කුකරය / උදුන", "குக்கர் / அடுப்பு")),
        ("microwave", ("Microwave", "මයික්‍රෝවේව්", "மைக்ரோவேவ்")),
        ("rice_cooker", ("Rice cooker", "රයිස් කුකර්", "ரைஸ் குக்கர்")),
        ("blender", ("Blender / grinder", "බ්ලෙන්ඩරය / ග්‍රයින්ඩරය", "பிளெண்டர் / கிரைண்டர்")),
        ("fan", ("Fan", "විදුලි පංකාව", "மின்விசிறி")),
        ("water_heater", ("Water heater", "වතුර හීටරය", "நீர் சூடாக்கி")),
        ("iron", ("Iron", "ඉස්ත්‍රික්කය", "அயன் பெட்டி")),
        ("vacuum", ("Vacuum cleaner", "වැකියුම් ක්ලීනරය", "வெற்றிட சுத்திகரிப்பான்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "capacity_btu": [
        ("9000", ("9,000 BTU", "BTU 9,000", "9,000 BTU")),
        ("12000", ("12,000 BTU", "BTU 12,000", "12,000 BTU")),
        ("18000", ("18,000 BTU", "BTU 18,000", "18,000 BTU")),
        ("24000", ("24,000 BTU", "BTU 24,000", "24,000 BTU")),
        ("36000", ("36,000 BTU or more", "BTU 36,000 හෝ වැඩි", "36,000 BTU அல்லது அதிகம்")),
    ],
    "ac_type": [
        ("inverter", ("Inverter", "ඉන්වර්ටර්", "இன்வெர்ட்டர்")),
        ("non_inverter", ("Non-inverter", "ඉන්වර්ටර් නොවන", "இன்வெர்ட்டர் அல்லாத")),
    ],
    "furniture_type": [
        ("sofa", ("Sofa / settee", "සෝෆා / සෙටිය", "சோபா / செட்டி")),
        ("bed", ("Bed / mattress", "ඇඳ / මෙට්ටය", "கட்டில் / மெத்தை")),
        ("table", ("Table", "මේසය", "மேசை")),
        ("chair", ("Chair", "පුටුව", "கதிரை")),
        ("wardrobe", ("Wardrobe / cupboard", "ඇඳුම් අල්මාරිය / කබඩ්", "அலுமாரி")),
        ("office", ("Office furniture", "කාර්යාල ගෘහ භාණ්ඩ", "அலுவலகத் தளபாடங்கள்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "material": [
        ("teak", ("Teak", "තේක්ක", "தேக்கு")),
        ("mahogany", ("Mahogany", "මහෝගනී", "மஹோகனி")),
        ("other_wood", ("Other wood", "වෙනත් ලී", "பிற மரம்")),
        ("steel", ("Steel / metal", "වානේ / ලෝහ", "உருக்கு / உலோகம்")),
        ("plastic", ("Plastic", "ප්ලාස්ටික්", "பிளாஸ்டிக்")),
        ("fabric", ("Fabric / leather", "රෙදි / සම්", "துணி / தோல்")),
        ("rattan", ("Rattan / cane", "වේවැල්", "பிரம்பு")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "for_whom": [
        ("men", ("Men", "පිරිමි", "ஆண்கள்")),
        ("women", ("Women", "කාන්තා", "பெண்கள்")),
        ("boys", ("Boys", "පිරිමි ළමයි", "சிறுவர்கள்")),
        ("girls", ("Girls", "ගැහැණු ළමයි", "சிறுமிகள்")),
        ("unisex", ("Anyone", "ඕනෑම අයෙකුට", "எவருக்கும்")),
    ],
    "clothing_type": [
        ("shirts", ("Shirts / T-shirts", "කමිස / ටී-ෂර්ට්", "சட்டைகள் / டி-சேர்ட்")),
        ("trousers", ("Trousers / jeans", "කලිසම් / ජීන්ස්", "காற்சட்டை / ஜீன்ஸ்")),
        ("dresses", ("Dresses / frocks", "ගවුම්", "கவுன்கள் / ஃப்ரொக்")),
        ("sarees", ("Sarees", "සාරි", "சேலைகள்")),
        ("sarongs", ("Sarongs", "සරම්", "சாரங்கள்")),
        ("kurta", ("Kurta / shalwar", "කුර්තා / ෂල්වාර්", "குர்தா / சல்வார்")),
        ("jackets", ("Jackets", "ජැකට්", "ஜாக்கெட்")),
        ("sportswear", ("Sportswear", "ක්‍රීඩා ඇඳුම්", "விளையாட்டு ஆடைகள்")),
        ("uniforms", ("School and work uniforms", "පාසල් සහ රැකියා නිල ඇඳුම්", "பாடசாலை மற்றும் வேலைச் சீருடைகள்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "jewellery_material": [
        ("gold", ("Gold", "රන්", "தங்கம்")),
        ("silver", ("Silver", "රිදී", "வெள்ளி")),
        ("gem", ("Gemstone", "මැණික්", "இரத்தினக்கல்")),
        ("artificial", ("Artificial / fashion", "කෘත්‍රිම", "செயற்கை")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "age_group": [
        ("0_1", ("Under 1 year", "අවුරුද්දට අඩු", "1 வயதுக்குக் கீழ்")),
        ("1_3", ("1–3 years", "අවුරුදු 1–3", "1–3 வயது")),
        ("3_6", ("3–6 years", "අවුරුදු 3–6", "3–6 வயது")),
        ("6_12", ("6–12 years", "අවුරුදු 6–12", "6–12 வயது")),
        ("12_plus", ("Over 12 years", "අවුරුදු 12 ට වැඩි", "12 வயதுக்கு மேல்")),
    ],
    "power_source": [
        ("electric", ("Electric", "විදුලි", "மின்சாரம்")),
        ("petrol", ("Petrol", "පෙට්‍රල්", "பெற்றோல்")),
        ("diesel", ("Diesel", "ඩීසල්", "டீசல்")),
        ("solar", ("Solar", "සූර්ය", "சூரிய சக்தி")),
        ("manual", ("Manual", "අතින් ක්‍රියාකරන", "கையால் இயக்கும்")),
    ],
    "building_material": [
        ("cement", ("Cement", "සිමෙන්ති", "சீமெந்து")),
        ("sand", ("Sand", "වැලි", "மணல்")),
        ("metal", ("Metal / aggregate", "මෙටල් (ගල් කැට)", "கருங்கல் சல்லி")),
        ("bricks", ("Bricks / blocks", "ගඩොල් / බ්ලොක් ගල්", "செங்கற்கள் / கற்கள்")),
        ("roofing", ("Roofing sheets / tiles", "වහල තහඩු / උළු", "கூரைத் தகடுகள் / ஓடுகள்")),
        ("floor_tiles", ("Floor and wall tiles", "බිම් සහ බිත්ති ටයිල්", "தரை மற்றும் சுவர் ஓடுகள்")),
        ("timber", ("Timber", "දැව", "மரம்")),
        ("steel", ("Steel bars", "යකඩ කම්බි", "இரும்புக் கம்பிகள்")),
        ("paint", ("Paint", "තීන්ත", "பெயின்ட்")),
        ("plumbing_electrical", ("Plumbing and electrical", "ජල නල සහ විදුලි", "குழாய் மற்றும் மின்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "sale_unit": [
        ("bag", ("Bag", "බෑගයට", "பைக்கு")),
        ("cube", ("Cube", "කියුබ් එකට", "கியூப்புக்கு")),
        ("sheet", ("Sheet", "තහඩුවට", "தகட்டுக்கு")),
        ("foot", ("Foot", "අඩියට", "அடிக்கு")),
        ("piece", ("Piece", "එකකට", "ஒன்றுக்கு")),
        ("kg", ("Kilogram", "කිලෝවට", "கிலோவுக்கு")),
        ("lot", ("Whole lot", "සම්පූර්ණ තොගය", "முழுத் தொகை")),
    ],
    "power_product_type": [
        ("solar_system", ("Complete solar system", "සම්පූර්ණ සූර්ය පද්ධතිය", "முழுமையான சூரிய சக்தி அமைப்பு")),
        ("solar_panel", ("Solar panels", "සූර්ය පැනල", "சூரியத் தகடுகள்")),
        ("inverter", ("Inverter", "ඉන්වර්ටරය", "இன்வெர்ட்டர்")),
        ("battery", ("Battery", "බැටරිය", "பற்றரி")),
        ("generator", ("Generator", "ජනක යන්ත්‍රය", "மின்பிறப்பாக்கி")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "animal_type": [
        ("dog", ("Dog", "බල්ලා", "நாய்")),
        ("cat", ("Cat", "බළලා", "பூனை")),
        ("bird", ("Bird", "කුරුල්ලා", "பறவை")),
        ("fish", ("Fish", "මාළු", "மீன்")),
        ("rabbit", ("Rabbit", "හාවා", "முயல்")),
        ("cattle", ("Cattle", "ගව", "மாடு")),
        ("goat", ("Goat", "එළු", "ஆடு")),
        ("poultry", ("Poultry", "කුකුළු", "கோழி")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "sex": [
        ("male", ("Male", "පිරිමි", "ஆண்")),
        ("female", ("Female", "ගැහැණු", "பெண்")),
        ("pair", ("Pair", "යුගලය", "ஜோடி")),
    ],
    "education_level": [
        ("primary", ("Primary (Grade 1–5)", "ප්‍රාථමික (1–5 ශ්‍රේණි)", "ஆரம்பப் பிரிவு (தரம் 1–5)")),
        ("secondary", ("Secondary (Grade 6–9)", "ද්විතීයික (6–9 ශ්‍රේණි)", "இடைநிலை (தரம் 6–9)")),
        ("o_level", ("O/L", "සාමාන්‍ය පෙළ", "சாதாரண தரம்")),
        ("a_level", ("A/L", "උසස් පෙළ", "உயர் தரம்")),
        ("university", ("University", "විශ්වවිද්‍යාල", "பல்கலைக்கழகம்")),
        ("professional", ("Professional", "වෘත්තීය", "தொழில்சார்")),
        ("language", ("Language", "භාෂා", "மொழி")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "teaching_mode": [
        ("home", ("Home visits", "නිවසට පැමිණ", "வீட்டுக்கு வந்து")),
        ("class", ("Class", "පන්තිය", "வகுப்பு")),
        ("online", ("Online", "මාර්ගගත", "நிகழ்நிலை")),
    ],
    "medium": [
        ("sinhala", ("Sinhala", "සිංහල", "சிங்களம்")),
        ("tamil", ("Tamil", "දෙමළ", "தமிழ்")),
        ("english", ("English", "ඉංග්‍රීසි", "ஆங்கிலம்")),
    ],
    # services (K-5-18)
    "service_type": [
        ("electrical", ("Electricians", "විදුලි කාර්මිකයින්", "மின்னியலாளர்கள்")),
        ("plumbing", ("Plumbers", "ජලනල කාර්මිකයින්", "குழாய் வேலையாட்கள்")),
        ("masonry", ("Masons and builders", "මේසන් සහ ගොඩනැගිලි වැඩ", "மேசன் மற்றும் கட்டிட வேலை")),
        ("carpentry", ("Carpenters", "වඩු වැඩ", "தச்சு வேலை")),
        ("painting", ("Painters", "තීන්ත ආලේප කිරීම", "வர்ணம் பூசுதல்")),
        ("welding", ("Welding and metal work", "වෙල්ඩින් සහ යකඩ වැඩ", "வெல்டிங் மற்றும் இரும்பு வேலை")),
        ("tiling", ("Tiling and flooring", "ටයිල් සහ බිම් ඇතිරීම", "டைல்ஸ் மற்றும் தரை வேலை")),
        ("roofing", ("Roofing and ceilings", "වහල සහ සිවිලිම්", "கூரை மற்றும் சீலிங்")),
        ("aluminium", ("Aluminium and glass work", "ඇලුමිනියම් සහ වීදුරු වැඩ", "அலுமினியம் மற்றும் கண்ணாடி வேலை")),
        ("ac_refrigeration", ("AC and fridge repairs", "AC සහ ශීතකරණ අලුත්වැඩියා", "AC மற்றும் குளிர்சாதனப் பெட்டி பழுதுபார்ப்பு")),
        ("appliance_repair", ("Electronics and appliance repairs", "ඉලෙක්ට්‍රොනික සහ ගෘහ උපකරණ අලුත්වැඩියා", "இலத்திரனியல் மற்றும் வீட்டு உபகரணப் பழுதுபார்ப்பு")),
        ("cctv", ("CCTV and security systems", "CCTV සහ ආරක්ෂක පද්ධති", "CCTV மற்றும் பாதுகாப்பு அமைப்புகள்")),
        ("computer_it", ("Computer and IT services", "පරිගණක සහ තොරතුරු තාක්ෂණ සේවා", "கணினி மற்றும் தகவல் தொழில்நுட்ப சேவைகள்")),
        ("solar", ("Solar power installation", "සූර්ය බල පද්ධති සවි කිරීම", "சூரிய மின்சக்தி பொருத்துதல்")),
        ("cleaning", ("Cleaning", "පිරිසිදු කිරීම", "சுத்தம் செய்தல்")),
        ("house_help", ("Housemaids and home help", "ගෘහ සේවිකාවන් සහ ගෙදර වැඩ", "வீட்டுப் பணியாளர்கள்")),
        ("child_care", ("Child care", "ළමයින් රැකබලා ගැනීම", "குழந்தை பராமரிப்பு")),
        ("elder_care", ("Elder care", "වැඩිහිටියන් රැකබලා ගැනීම", "முதியோர் பராமரிப்பு")),
        ("cooking", ("Cooks", "ආහාර පිසීම", "சமையல்")),
        ("gardening", ("Gardening", "ගෙවතු වැඩ", "தோட்ட வேலை")),
        ("pest_control", ("Pest control", "පළිබෝධ පාලනය", "பூச்சிக் கட்டுப்பாடு")),
        ("laundry", ("Laundry", "රෙදි සේදීම", "சலவை")),
        ("drivers", ("Drivers", "රියදුරන්", "சாரதிகள்")),
        ("movers", ("House moving and transport", "ගෙවල් මාරු කිරීම සහ ප්‍රවාහනය", "வீடு மாற்றுதல் மற்றும் போக்குவரத்து")),
        ("security", ("Security guards", "ආරක්ෂක සේවා", "பாதுகாப்புச் சேவை")),
        ("photography", ("Photography and video", "ඡායාරූප සහ වීඩියෝ", "புகைப்படம் மற்றும் வீடியோ")),
        ("catering", ("Catering", "ආහාර සැපයීම (කේටරින්)", "உணவு வழங்கல் (கேட்டரிங்)")),
        ("decoration", ("Decorations and flowers", "සැරසිලි සහ මල්", "அலங்காரம் மற்றும் மலர்கள்")),
        ("music_sound", ("Music, DJ and sound", "සංගීතය, DJ සහ ශබ්ද", "இசை, DJ மற்றும் ஒலி")),
        ("performers", ("Dancers and performers", "නැටුම් සහ රංගන ශිල්පීන්", "நடனக் கலைஞர்கள் மற்றும் கலைஞர்கள்")),
        ("bridal", ("Bridal dressing and make-up", "මනාලියන් හැඩගැන්වීම", "மணப்பெண் அலங்காரம்")),
        ("venues", ("Halls and venues", "ශාලා සහ උත්සව ස්ථාන", "மண்டபங்கள் மற்றும் நிகழ்விடங்கள்")),
        ("event_planning", ("Event planning", "උත්සව සංවිධානය", "நிகழ்வு ஒழுங்கமைப்பு")),
        ("cakes", ("Cakes and sweets", "කේක් සහ රසකැවිලි", "கேக் மற்றும் இனிப்புகள்")),
        ("event_hire", ("Chairs, tents and equipment hire", "පුටු, කූඩාරම් සහ උපකරණ කුලියට", "கதிரைகள், கூடாரங்கள் மற்றும் உபகரண வாடகை")),
        ("salon", ("Hair and beauty salons", "කොණ්ඩා සහ රූපලාවන්‍ය සැලෝන්", "முடி மற்றும் அழகு நிலையங்கள்")),
        ("ayurveda", ("Ayurveda treatment", "ආයුර්වේද ප්‍රතිකාර", "ஆயுர்வேத சிகிச்சை")),
        ("fitness", ("Gyms and fitness training", "ව්‍යායාම ශාලා සහ පුහුණුව", "உடற்பயிற்சிக் கூடங்கள் மற்றும் பயிற்சி")),
        ("yoga", ("Yoga and meditation", "යෝග සහ භාවනා", "யோகா மற்றும் தியானம்")),
        ("physiotherapy", ("Physiotherapy", "භෞත චිකිත්සාව", "இயன்முறை மருத்துவம்")),
        ("home_nursing", ("Home nursing", "නිවසේ හෙද සේවා", "வீட்டுத் தாதியர் சேவை")),
        ("counselling", ("Counselling", "උපදේශන සේවා", "ஆலோசனை சேவை")),
        ("nutrition", ("Diet and nutrition advice", "ආහාර සහ පෝෂණ උපදෙස්", "உணவு மற்றும் ஊட்டச்சத்து ஆலோசனை")),
        ("tours", ("Tour packages", "සංචාර පැකේජ", "சுற்றுலாப் பொதிகள்")),
        ("tour_guides", ("Tour guides", "සංචාරක මාර්ගෝපදේශකයින්", "சுற்றுலா வழிகாட்டிகள்")),
        ("airport_transfers", ("Airport transfers", "ගුවන්තොටුපළ ප්‍රවාහනය", "விமான நிலையப் போக்குவரத்து")),
        ("air_tickets", ("Air tickets", "ගුවන් ටිකට්පත්", "விமானச் சீட்டுகள்")),
        ("hotel_booking", ("Hotel and room booking", "හෝටල් සහ කාමර වෙන් කිරීම", "ஹோட்டல் மற்றும் அறை முன்பதிவு")),
        ("safaris", ("Safaris and excursions", "සෆාරි සහ විනෝද චාරිකා", "சஃபாரி மற்றும் உல்லாசப் பயணங்கள்")),
        ("pilgrimages", ("Pilgrimage tours", "වන්දනා චාරිකා", "யாத்திரைப் பயணங்கள்")),
        ("other", ("Other", "වෙනත්", "பிற")),
    ],
    "service_area": [
        ("ampara", ("Ampara", "අම්පාර", "அம்பாறை")),
        ("anuradhapura", ("Anuradhapura", "අනුරාධපුරය", "அனுராதபுரம்")),
        ("badulla", ("Badulla", "බදුල්ල", "பதுளை")),
        ("batticaloa", ("Batticaloa", "මඩකලපුව", "மட்டக்களப்பு")),
        ("colombo", ("Colombo", "කොළඹ", "கொழும்பு")),
        ("galle", ("Galle", "ගාල්ල", "காலி")),
        ("gampaha", ("Gampaha", "ගම්පහ", "கம்பஹா")),
        ("hambantota", ("Hambantota", "හම්බන්තොට", "அம்பாந்தோட்டை")),
        ("jaffna", ("Jaffna", "යාපනය", "யாழ்ப்பாணம்")),
        ("kalutara", ("Kalutara", "කළුතර", "களுத்துறை")),
        ("kandy", ("Kandy", "මහනුවර", "கண்டி")),
        ("kegalle", ("Kegalle", "කෑගල්ල", "கேகாலை")),
        ("kilinochchi", ("Kilinochchi", "කිලිනොච්චිය", "கிளிநொச்சி")),
        ("kurunegala", ("Kurunegala", "කුරුණෑගල", "குருணாகல்")),
        ("mannar", ("Mannar", "මන්නාරම", "மன்னார்")),
        ("matale", ("Matale", "මාතලේ", "மாத்தளை")),
        ("matara", ("Matara", "මාතර", "மாத்தறை")),
        ("monaragala", ("Monaragala", "මොණරාගල", "மொணராகலை")),
        ("mullaitivu", ("Mullaitivu", "මුලතිව්", "முல்லைத்தீவு")),
        ("nuwara_eliya", ("Nuwara Eliya", "නුවර එළිය", "நுவரேலியா")),
        ("polonnaruwa", ("Polonnaruwa", "පොළොන්නරුව", "பொலன்னறுவை")),
        ("puttalam", ("Puttalam", "පුත්තලම", "புத்தளம்")),
        ("ratnapura", ("Ratnapura", "රත්නපුර", "இரத்தினபுரி")),
        ("trincomalee", ("Trincomalee", "ත්‍රිකුණාමලය", "திருகோணமலை")),
        ("vavuniya", ("Vavuniya", "වව්නියාව", "வவுனியா")),
    ],
}
