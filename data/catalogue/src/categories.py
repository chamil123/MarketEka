"""Category tree and per-category field rules for catalogue v1 (K-0-12).

Tree and launch status: 07-category-and-attribute-architecture.md §3.
Field sets: 07 §4. Where this file goes beyond 07, the 'Open questions'
sheet of the review workbook says so.
"""

# --------------------------------------------------------------- field rules
# r(attribute, req, f, c, opts, unless, vis)
#   req   ad types for which the field is required, e.g. "sell" or "sell,wanted"
#   f     generates a search filter        c   shown on the ad card (max 3)
#   opts  only these option keys are offered in this category
#   unless  {attr: [option keys]}: not required when that attribute has one of these values


def r(attr, req="", f=False, c=False, opts=None, unless=None):
    return dict(attr=attr, req=req, f=f, c=c, opts=opts, unless=unless)


NEW_USED = ["new", "used"]
NEW_USED_RECON = ["new", "used", "reconditioned"]
NEW_USED_REFURB = ["new", "used", "refurbished"]
ALL_FUELS = None


def vehicle_common(extra_after_model=(), extra_end=()):
    return [
        r("condition", "sell", True, False, NEW_USED_RECON),
        r("vehicle_brand", "sell,wanted", True),
        r("vehicle_model", "sell", True),
        *extra_after_model,
        r("trim"),
        r("year_made", "sell", True, True),
        r("year_registered", "", True),
        r("mileage_km", "sell", True, True, unless={"condition": ["new"]}),
        r("fuel", "sell", True, True),
        r("transmission", "sell", True),
        r("engine_cc", "sell", True, unless={"fuel": ["electric"]}),
        r("battery_kwh"),
        r("colour", "", True),
        r("previous_owners", "", True),
        r("registered_owner", "sell", True),
        r("reg_prefix"),
        r("vehicle_features", "", True),
        r("leasing", "", True),
        r("exchange", "", True),
        *extra_end,
        r("chassis_no"),
    ]


# Every services subcategory asks these after its service type (07 §4.10).
SERVICE_COMMON = [
    r("service_area", "service", True, True),
    r("experience_years", "", False, True),
    r("business_registered", "", True),
]

SETS = {
    # ---------------- vehicles
    "cars": vehicle_common([r("body_type", "sell", True, opts=["hatchback", "saloon", "estate", "coupe", "convertible", "mpv"])]),
    "suvs": vehicle_common([r("body_type", "sell", True, opts=["suv", "pickup"])]),
    "vans": vehicle_common(extra_end=[r("seats", "", True)]),
    "lorries": vehicle_common(extra_end=[r("truck_body", "", True), r("payload_kg", "", True)]),
    "buses": vehicle_common(extra_end=[r("seats", "", True)]),
    "machinery": [
        r("condition", "sell", True, False, NEW_USED_RECON),
        r("machinery_type", "sell,wanted", True, True),
        r("brand_text"),
        r("model_text"),
        r("year_made", "", True, True),
        r("operating_hours", "", True, True),
    ],
    "motorbikes": [
        r("condition", "sell", True, False, NEW_USED_RECON),
        r("motorbike_brand", "sell,wanted", True),
        r("motorbike_model", "sell", True),
        r("bike_type", "sell", True),
        r("year_made", "sell", True, True),
        r("mileage_km", "sell", True, True, unless={"condition": ["new"]}),
        r("engine_cc", "sell", True, True, unless={"fuel": ["electric"]}),
        r("fuel", "sell", True, False, ["petrol", "electric"]),
        r("registered_owner", "sell", True),
        r("start_type", "", True),
        r("colour", "", True),
        r("leasing", "", True),
        r("chassis_no"),
    ],
    "three_wheelers": [
        r("condition", "sell", True, False, NEW_USED_RECON),
        r("three_wheeler_brand", "sell,wanted", True),
        r("three_wheeler_model", "sell", True),
        r("year_made", "sell", True, True),
        r("mileage_km", "sell", True, True, unless={"condition": ["new"]}),
        r("fuel", "sell", True, True, ["petrol", "diesel", "electric", "cng_lpg"]),
        r("stroke", "", True),
        r("registered_owner", "sell", True),
        r("meter_fitted", "", True),
        r("leasing", "", True),
        r("chassis_no"),
    ],
    "bicycles": [
        r("condition", "sell", True, True, NEW_USED),
        r("bicycle_type", "sell,wanted", True, True),
        r("brand_text"),
    ],
    "boats": [
        r("condition", "sell", True, True, NEW_USED),
        r("boat_type", "sell,wanted", True, True),
        r("brand_text"),
        r("year_made", "", True, True),
    ],
    "vehicle_rentals": [
        r("rental_vehicle_type", "rent,wanted", True, True),
        r("driver_option", "rent", True, True),
        r("rate_period", "rent", True, True),
        r("model_text"),
        r("seats", "", True),
        r("deposit"),
    ],
    "vehicle_parts": [
        r("condition", "sell", True, True, NEW_USED_RECON),
        r("part_type", "sell,wanted", True, True),
        r("part_vehicle_type", "sell,wanted", True, True),
        r("compatible_brand"),
        r("compatible_model"),
        r("part_origin", "", True),
    ],
    "vehicle_services": [
        r("vehicle_service_type", "service", True, True),
        r("part_vehicle_type", "", True, True),
    ],
    # ---------------- property
    "house_sale": [
        r("property_type", "sell", True, False, ["house", "villa", "bungalow", "annex"]),
        r("bedrooms", "sell", True, True),
        r("bathrooms", "sell", True),
        r("floor_area_sqft", "sell", True, True),
        r("land_size", "sell", True),
        r("floors", "", True),
        r("furnishing", "", True),
        r("parking_spaces", "", True),
        r("building_age", "", True),
        r("deed_type", "", True),
        r("advertised_by", "sell,wanted", True, True),
        r("property_features", "", True),
        r("road_access_ft"),
        r("map_pin"),
    ],
    "apartment_sale": [
        r("property_type", "sell", True, False, ["apartment", "penthouse"]),
        r("bedrooms", "sell", True, True),
        r("bathrooms", "sell", True),
        r("floor_area_sqft", "sell", True, True),
        r("floor_number", ""),
        r("furnishing", "", True),
        r("parking_spaces", "", True),
        r("building_age", "", True),
        r("deed_type", "", True),
        r("advertised_by", "sell,wanted", True, True),
        r("property_features", "", True),
        r("map_pin"),
    ],
    "land_sale": [
        r("land_type", "sell", True, True),
        r("land_size", "sell", True, True),
        r("price_basis", "sell", True, True),
        r("road_frontage_ft"),
        r("road_access_ft"),
        r("electricity", "", True),
        r("water", "", True),
        r("deed_type", "", True),
        r("advertised_by", "sell,wanted", True),
        r("map_pin"),
    ],
    "commercial_sale": [
        r("commercial_type", "sell", True, True),
        r("floor_area_sqft", "sell", True, True),
        r("land_size", "", True),
        r("parking_spaces", "", True),
        r("deed_type", "", True),
        r("advertised_by", "sell,wanted", True, True),
        r("map_pin"),
    ],
    "house_rent": [
        r("property_type", "rent", True, False, ["house", "villa", "bungalow", "annex"]),
        r("bedrooms", "rent", True, True),
        r("bathrooms", "rent", True),
        r("rent_period", "rent", False, False, ["month", "year"]),
        r("advance_months", "rent", True, True),
        r("floor_area_sqft", "", True),
        r("furnishing", "", True),
        r("parking_spaces", "", True),
        r("min_lease_months", "", True),
        r("available_from", "", True),
        r("suitable_for", "", True),
        r("bills_included", "", True),
        r("advertised_by", "rent,wanted", True, True),
        r("property_features", "", True),
        r("map_pin"),
    ],
    "apartment_rent": [
        r("property_type", "rent", True, False, ["apartment", "penthouse"]),
        r("bedrooms", "rent", True, True),
        r("bathrooms", "rent", True),
        r("rent_period", "rent", False, False, ["month", "year"]),
        r("advance_months", "rent", True, True),
        r("floor_area_sqft", "", True),
        r("floor_number", ""),
        r("furnishing", "", True),
        r("parking_spaces", "", True),
        r("min_lease_months", "", True),
        r("available_from", "", True),
        r("suitable_for", "", True),
        r("bills_included", "", True),
        r("advertised_by", "rent,wanted", True, True),
        r("property_features", "", True),
        r("map_pin"),
    ],
    "rooms": [
        r("property_type", "rent", True, False, ["room", "annex", "boarding"]),
        r("rent_period", "rent", False, False, ["day", "month"]),
        r("advance_months", "rent", True, True),
        r("suitable_for", "", True, True),
        r("bills_included", "", True, True),
        r("bedrooms", "", True),
        r("bathrooms", "", True),
        r("furnishing", "", True),
        r("available_from", "", True),
        r("advertised_by", "rent,wanted", True),
        r("map_pin"),
    ],
    "commercial_rent": [
        r("commercial_type", "rent", True, True),
        r("floor_area_sqft", "rent", True, True),
        r("rent_period", "rent", False, False, ["month", "year"]),
        r("advance_months", "rent", True, True),
        r("parking_spaces", "", True),
        r("min_lease_months", "", True),
        r("available_from", "", True),
        r("advertised_by", "rent,wanted", True),
        r("map_pin"),
    ],
    "land_rent": [
        r("land_type", "rent", True, True),
        r("land_size", "rent", True, True),
        r("rent_period", "rent", False, False, ["month", "year"]),
        r("advance_months", "", True, True),
        r("min_lease_months", "", True),
        r("electricity", "", True),
        r("water", "", True),
        r("advertised_by", "rent,wanted", True),
        r("map_pin"),
    ],
    "holiday_rent": [
        r("property_type", "", True, False, ["house", "villa", "bungalow", "apartment", "room"]),
        r("sleeps", "rent", True, True),
        r("bedrooms", "rent", True, True),
        r("rent_period", "rent", False, False, ["night"]),
        r("min_nights", "", True, True),
        r("property_features", "", True),
        r("advertised_by", "rent", True),
        r("map_pin"),
    ],
    # ---------------- mobiles and tablets
    "phones": [
        r("condition", "sell", True, True, NEW_USED_REFURB),
        r("mobile_brand", "sell,wanted", True),
        r("mobile_model", "sell", True),
        r("storage", "sell", True, True),
        r("ram", "", True),
        r("warranty", "sell", True),
        r("warranty_months"),
        r("colour", "", False),
        r("network", "", True),
        r("dual_sim", "", True),
        r("battery_health"),
        r("included_items"),
        r("imei"),
    ],
    "tablets": [
        r("condition", "sell", True, True, NEW_USED_REFURB),
        r("mobile_brand", "sell,wanted", True),
        r("mobile_model", "sell", True),
        r("storage", "sell", True, True),
        r("ram", "", True),
        r("warranty", "sell", True),
        r("warranty_months"),
        r("network", "", True),
        r("battery_health"),
        r("included_items"),
        r("imei"),
    ],
    "watches_bands": [
        r("condition", "sell", True, True, NEW_USED_REFURB),
        r("mobile_brand", "sell,wanted", True),
        r("mobile_model", "", True),
        r("warranty", "", True),
        r("warranty_months"),
    ],
    "mobile_accessories": [
        r("condition", "sell", True, True, NEW_USED),
        r("mobile_accessory_type", "sell,wanted", True, True),
        r("compatible_brand"),
        r("compatible_model"),
    ],
    "mobile_parts": [
        r("condition", "sell", True, True, NEW_USED),
        r("mobile_part_type", "sell,wanted", True, True),
        r("compatible_brand", "sell"),
        r("compatible_model"),
    ],
    # ---------------- electronics
    "laptops": [
        r("condition", "sell", True, True, NEW_USED_REFURB),
        r("computer_brand", "sell,wanted", True),
        r("model_text"),
        r("processor", "sell", True, True),
        r("ram", "sell", True, True, ["4", "8", "12", "16", "24", "32", "64"]),
        r("storage", "sell", True, False, ["128", "256", "512", "1024", "2048"]),
        r("storage_type", "", True),
        r("screen_size_in", "", True),
        r("graphics", "", True),
        r("warranty", "sell", True),
        r("warranty_months"),
    ],
    "desktops": [
        r("condition", "sell", True, True, NEW_USED_REFURB),
        r("computer_brand", "", True),
        r("model_text"),
        r("processor", "sell", True, True),
        r("ram", "sell", True, True, ["4", "8", "12", "16", "24", "32", "64"]),
        r("storage", "sell", True, False, ["128", "256", "512", "1024", "2048"]),
        r("storage_type", "", True),
        r("graphics", "", True),
        r("warranty", "sell", True),
        r("warranty_months"),
    ],
    "computer_parts": [
        r("condition", "sell", True, True, NEW_USED_REFURB),
        r("computer_part_type", "sell,wanted", True, True),
        r("brand_text"),
        r("model_text"),
        r("warranty", "", True),
    ],
    "tvs": [
        r("condition", "sell", True, True, NEW_USED),
        r("tv_brand", "sell,wanted", True),
        r("screen_size_in", "sell", True, True),
        r("tv_type", "", True),
        r("smart_tv", "", True, True),
        r("warranty", "sell", True),
        r("warranty_months"),
    ],
    "audio": [
        r("condition", "sell", True, True, NEW_USED),
        r("audio_type", "sell,wanted", True, True),
        r("brand_text", "sell"),
        r("model_text"),
        r("warranty", "", True),
    ],
    "cameras": [
        r("condition", "sell", True, True, NEW_USED),
        r("camera_type", "sell,wanted", True, True),
        r("brand_text", "sell"),
        r("model_text"),
        r("warranty", "", True),
    ],
    "appliances": [
        r("condition", "sell", True, True, NEW_USED),
        r("appliance_type", "sell,wanted", True, True),
        r("appliance_brand", "sell", True),
        r("capacity", "", True),
        r("warranty", "sell", True),
        r("warranty_months"),
    ],
    "air_conditioners": [
        r("condition", "sell", True, True, NEW_USED),
        r("ac_brand", "sell,wanted", True),
        r("capacity_btu", "sell", True, True),
        r("ac_type", "sell", True, True),
        r("installation_included", "", True),
        r("warranty", "", True),
        r("warranty_months"),
    ],
    "consoles": [
        r("condition", "sell", True, True, NEW_USED),
        r("console_type", "sell,wanted", True, True),
        r("brand_text", "sell"),
        r("model_text"),
        r("warranty", "", True),
    ],
    # ---------------- open categories: basic sets
    "generic": [
        r("condition", "sell", True, True, NEW_USED),
        r("item_type", "sell,wanted"),
        r("brand_text"),
    ],
    "furniture": [
        r("condition", "sell", True, True, NEW_USED),
        r("furniture_type", "sell,wanted", True, True),
        r("material", "", True),
        r("delivery_available", "", True),
    ],
    "clothing": [
        r("condition", "sell", True, True, NEW_USED),
        r("for_whom", "sell,wanted", True, True),
        r("clothing_type", "sell,wanted", True, True),
        r("size"),
        r("brand_text"),
    ],
    "fashion_items": [
        r("condition", "sell", True, True, NEW_USED),
        r("for_whom", "sell,wanted", True, True),
        r("item_type", "sell,wanted"),
        r("brand_text"),
    ],
    "jewellery": [
        r("condition", "sell", True, True, NEW_USED),
        r("for_whom", "sell,wanted", True),
        r("item_type", "sell,wanted"),
        r("jewellery_material", "", True, True),
    ],
    "beauty": [
        r("condition", "sell", True, False, ["new"]),
        r("item_type", "sell,wanted"),
        r("brand_text"),
    ],
    "art": [
        r("item_type", "sell,wanted"),
        r("age_period"),
    ],
    "kids": [
        r("condition", "sell", True, True, NEW_USED),
        r("item_type", "sell,wanted"),
        r("age_group", "", True, True),
    ],
    "industrial": [
        r("condition", "sell", True, True, NEW_USED_RECON),
        r("item_type", "sell,wanted"),
        r("brand_text"),
        r("power_source", "", True, True),
        r("year_made", "", True),
    ],
    "building_materials": [
        r("building_material", "sell,wanted", True, True),
        r("sale_unit", "sell", True, True),
        r("delivery_available", "", True, True),
    ],
    "solar_generators": [
        r("condition", "sell", True, True, NEW_USED),
        r("power_product_type", "sell,wanted", True, True),
        r("power_capacity", "sell", True, True),
        r("brand_text"),
        r("warranty", "", True),
    ],
    "raw_materials": [
        r("item_type", "sell,wanted"),
        r("quantity"),
    ],
    "produce": [
        r("item_type", "sell,wanted"),
        r("quantity"),
        r("organic", "", True, True),
    ],
    "pets": [
        r("animal_type", "sell,wanted", True, True, ["dog", "cat", "bird", "fish", "rabbit", "other"]),
        r("breed"),
        r("animal_age", "sell", True, True),
        r("sex", "", True),
        r("vaccinated", "", True, True),
    ],
    "farm_animals": [
        r("animal_type", "sell,wanted", True, True, ["cattle", "goat", "poultry", "other"]),
        r("breed"),
        r("animal_age", "sell", True, True),
        r("sex", "", True),
        r("vaccinated", "", True, True),
    ],
    "vet_services": [
        r("animal_type", "", True, True),
    ],
    "tuition": [
        r("education_level", "service", True, True),
        r("subject", "service"),
        r("teaching_mode", "service", True, True),
        r("medium", "service", True, True),
    ],
    "courses": [
        r("course_field", "service"),
        r("teaching_mode", "service", True, True),
        r("medium", "service", True, True),
        r("duration_months", "", True, True),
    ],
    "textbooks": [
        r("condition", "sell", True, True, NEW_USED),
        r("education_level", "", True, True),
        r("medium", "", True, True),
    ],
    # ---------------- services (K-5-18; 07 §4.10). Each subcategory offers its own part of the
    # one "service type" list; "other" closes every part.
    "services_trade": [
        r("service_type", "service", True, True, ["electrical", "plumbing", "masonry", "carpentry", "painting", "welding", "tiling", "roofing",
                                                  "aluminium", "ac_refrigeration", "appliance_repair", "cctv", "computer_it", "solar", "other"]),
        *SERVICE_COMMON,
    ],
    "services_domestic": [
        r("service_type", "service", True, True, ["cleaning", "house_help", "child_care", "elder_care", "cooking", "gardening", "pest_control",
                                                  "laundry", "drivers", "movers", "security", "other"]),
        *SERVICE_COMMON,
    ],
    "services_events": [
        r("service_type", "service", True, True, ["photography", "catering", "decoration", "music_sound", "performers", "bridal", "venues",
                                                  "event_planning", "cakes", "event_hire", "other"]),
        *SERVICE_COMMON,
    ],
    "services_health": [
        r("service_type", "service", True, True, ["salon", "ayurveda", "fitness", "yoga", "physiotherapy", "home_nursing", "counselling",
                                                  "nutrition", "other"]),
        *SERVICE_COMMON,
    ],
    "services_travel": [
        r("service_type", "service", True, True, ["tours", "tour_guides", "airport_transfers", "air_tickets", "hotel_booking", "safaris",
                                                  "pilgrimages", "other"]),
        *SERVICE_COMMON,
    ],
    "services_other": [*SERVICE_COMMON],
    "none": [],
}

# --------------------------------------------------------------- categories
# key, parent, (en, si, ta), launch, ad types, field set, then optional rule overrides.
# launch: depth / open / later (07 §3).
# Price ranges marked "07" come from the blueprint; "proposal" values are Claude's [A].

VEH = dict(price=(50_000, 500_000_000, "07"), safety="vehicle")
DEFAULTS = dict(review="risk_based", verification="phone", price_required=True, lifetime=60, photo_min=1, photo_max=10)

C = []


def cat(key, parent, label, launch, types, fields, **kw):
    row = dict(DEFAULTS)
    row.update(key=key, parent=parent, label=label, launch=launch, types=types, fields=fields)
    row.update(kw)
    C.append(row)


GEN = dict(price=(50, 50_000_000, "proposal"), safety="general")

# 1 Vehicles
cat("vehicles", None, ("Vehicles", "වාහන", "வாகனங்கள்"), "depth", "sell,rent,wanted,service", "none", **VEH)
cat("vehicles.cars", "vehicles", ("Cars", "කාර්", "கார்கள்"), "depth", "sell,wanted", "cars", **VEH)
cat("vehicles.suvs", "vehicles", ("SUVs & Jeeps", "SUV සහ ජීප්", "SUV மற்றும் ஜீப்கள்"), "depth", "sell,wanted", "suvs", **VEH)
cat("vehicles.vans", "vehicles", ("Vans", "වෑන්", "வேன்கள்"), "depth", "sell,wanted", "vans", **VEH)
cat("vehicles.motorbikes", "vehicles", ("Motorbikes & Scooters", "යතුරුපැදි සහ ස්කූටර්", "மோட்டார் சைக்கிள்கள் மற்றும் ஸ்கூட்டர்கள்"), "depth", "sell,wanted",
    "motorbikes", price=(20_000, 50_000_000, "proposal"), safety="vehicle")
cat("vehicles.three_wheelers", "vehicles", ("Three-wheelers", "ත්‍රිරෝද රථ", "முச்சக்கர வண்டிகள்"), "depth", "sell,wanted",
    "three_wheelers", price=(50_000, 10_000_000, "proposal"), safety="vehicle")
cat("vehicles.lorries", "vehicles", ("Lorries & Trucks", "ලොරි සහ ට්‍රක්", "லொறிகள் மற்றும் டிரக்குகள்"), "depth", "sell,wanted", "lorries", **VEH)
cat("vehicles.buses", "vehicles", ("Buses", "බස් රථ", "பேருந்துகள்"), "depth", "sell,wanted", "buses", **VEH)
cat("vehicles.machinery", "vehicles", ("Heavy machinery & Tractors", "බර යන්ත්‍රෝපකරණ සහ ට්‍රැක්ටර්", "கனரக இயந்திரங்கள் மற்றும் உழவு இயந்திரங்கள்"), "depth",
    "sell,rent,wanted", "machinery", **VEH)
cat("vehicles.bicycles", "vehicles", ("Bicycles", "බයිසිකල්", "சைக்கிள்கள்"), "depth", "sell,wanted", "bicycles",
    price=(1_000, 5_000_000, "proposal"), safety="general")
cat("vehicles.boats", "vehicles", ("Boats", "බෝට්ටු", "படகுகள்"), "depth", "sell,wanted", "boats",
    price=(10_000, 500_000_000, "proposal"), safety="vehicle")
cat("vehicles.rentals", "vehicles", ("Vehicle rentals", "කුලියට වාහන", "வாடகைக்கு வாகனங்கள்"), "depth", "rent,wanted", "vehicle_rentals",
    price=(500, 5_000_000, "proposal"), safety="rental")
cat("vehicles.parts", "vehicles", ("Parts & accessories", "අමතර කොටස් සහ උපාංග", "உதிரிப் பாகங்கள் மற்றும் துணைக்கருவிகள்"), "depth", "sell,wanted",
    "vehicle_parts", price=(100, 20_000_000, "proposal"), safety="general")
cat("vehicles.services", "vehicles", ("Vehicle services", "වාහන සේවා", "வாகன சேவைகள்"), "open", "service", "vehicle_services",
    review="always_manual", price_required=False, price=(None, None, ""), photo_min=0, safety="services",
    note="Opened with Services (K-5-18, 16 Dec 2026): ikman lists 'Auto Services' under Vehicles (research note A). Every ad is read by a person [A].")

# 2 Property
PS = dict(price=(100_000, 10_000_000_000, "07"), safety="property_sale")
PR = dict(price=(1_000, 50_000_000, "proposal"), safety="rental", lifetime=30)
cat("property", None, ("Property", "දේපළ", "சொத்துக்கள்"), "depth", "sell,rent,wanted", "none", **PS)
cat("property.houses_sale", "property", ("Houses for sale", "විකිණීමට නිවාස", "விற்பனைக்கு வீடுகள்"), "depth", "sell,wanted", "house_sale", **PS)
cat("property.apartments_sale", "property", ("Apartments for sale", "විකිණීමට මහල් නිවාස", "விற்பனைக்கு அடுக்குமாடி வீடுகள்"), "depth", "sell,wanted", "apartment_sale", **PS)
cat("property.land_sale", "property", ("Land for sale", "විකිණීමට ඉඩම්", "விற்பனைக்கு காணிகள்"), "depth", "sell,wanted", "land_sale", **PS)
cat("property.commercial_sale", "property", ("Commercial property for sale", "විකිණීමට වාණිජ දේපළ", "விற்பனைக்கு வணிகச் சொத்துக்கள்"), "depth", "sell,wanted",
    "commercial_sale", **PS)
cat("property.houses_rent", "property", ("Houses for rent", "කුලියට නිවාස", "வாடகைக்கு வீடுகள்"), "depth", "rent,wanted", "house_rent", **PR)
cat("property.apartments_rent", "property", ("Apartments for rent", "කුලියට මහල් නිවාස", "வாடகைக்கு அடுக்குமாடி வீடுகள்"), "depth", "rent,wanted",
    "apartment_rent", **PR)
cat("property.rooms", "property", ("Rooms & annexes", "කාමර සහ ඇනෙක්ස්", "அறைகள் மற்றும் அனெக்ஸ்"), "depth", "rent,wanted", "rooms", **PR)
cat("property.commercial_rent", "property", ("Commercial property for rent", "කුලියට වාණිජ දේපළ", "வாடகைக்கு வணிகச் சொத்துக்கள்"), "depth", "rent,wanted",
    "commercial_rent", **PR)
cat("property.land_rent", "property", ("Land for rent or lease", "කුලියට හෝ බද්දට ඉඩම්", "வாடகைக்கு அல்லது குத்தகைக்கு காணிகள்"), "depth", "rent,wanted",
    "land_rent", **PR)
cat("property.holiday", "property", ("Holiday & short-term rentals", "නිවාඩු සහ කෙටිකාලීන කුලී", "விடுமுறை மற்றும் குறுகிய கால வாடகை"), "depth", "rent",
    "holiday_rent", price=(1_000, 5_000_000, "proposal"), safety="rental")

# 3 Mobiles & Tablets
MOB = dict(price=(500, 2_000_000, "07"), safety="electronics")
ACC = dict(price=(100, 500_000, "proposal"), safety="electronics")
cat("mobiles", None, ("Mobiles & Tablets", "ජංගම දුරකථන සහ ටැබ්ලට්", "கைபேசிகள் மற்றும் டேப்லெட்கள்"), "depth", "sell,wanted", "none", **MOB)
cat("mobiles.phones", "mobiles", ("Mobile phones", "ජංගම දුරකථන", "கைபேசிகள்"), "depth", "sell,wanted", "phones", **MOB)
cat("mobiles.tablets", "mobiles", ("Tablets", "ටැබ්ලට්", "டேப்லெட்கள்"), "depth", "sell,wanted", "tablets", **MOB)
cat("mobiles.watches", "mobiles", ("Smart watches & bands", "ස්මාර්ට් ඔරලෝසු සහ පටි", "ஸ்மார்ட் கடிகாரங்கள் மற்றும் பட்டிகள்"), "depth", "sell,wanted",
    "watches_bands", **MOB)
cat("mobiles.accessories", "mobiles", ("Accessories", "උපාංග", "துணைக்கருவிகள்"), "depth", "sell,wanted", "mobile_accessories", **ACC)
cat("mobiles.parts", "mobiles", ("Spare parts", "අමතර කොටස්", "உதிரிப் பாகங்கள்"), "depth", "sell,wanted", "mobile_parts", **ACC)

# 4 Electronics
EL = dict(price=(500, 10_000_000, "proposal"), safety="electronics")
cat("electronics", None, ("Electronics", "ඉලෙක්ට්‍රොනික", "இலத்திரனியல்"), "depth", "sell,wanted", "none", **EL)
cat("electronics.laptops", "electronics", ("Laptops", "ලැප්ටොප්", "மடிக்கணினிகள்"), "depth", "sell,wanted", "laptops", **EL)
cat("electronics.desktops", "electronics", ("Desktop computers", "ඩෙස්ක්ටොප් පරිගණක", "மேசைக் கணினிகள்"), "depth", "sell,wanted", "desktops", **EL)
cat("electronics.computer_parts", "electronics", ("Computer accessories & parts", "පරිගණක උපාංග සහ කොටස්", "கணினித் துணைக்கருவிகள் மற்றும் பாகங்கள்"), "depth",
    "sell,wanted", "computer_parts", **EL)
cat("electronics.tvs", "electronics", ("TVs", "රූපවාහිනී", "தொலைக்காட்சிகள்"), "depth", "sell,wanted", "tvs", **EL)
cat("electronics.audio", "electronics", ("Audio", "ශ්‍රව්‍ය උපකරණ", "ஒலிச் சாதனங்கள்"), "depth", "sell,wanted", "audio", **EL)
cat("electronics.cameras", "electronics", ("Cameras", "කැමරා", "கேமராக்கள்"), "depth", "sell,wanted", "cameras", **EL)
cat("electronics.appliances", "electronics", ("Home appliances", "ගෘහ උපකරණ", "வீட்டு உபகரணங்கள்"), "depth", "sell,wanted", "appliances", **EL)
cat("electronics.air_conditioners", "electronics", ("Air conditioners", "වායු සමීකරණ", "குளிரூட்டிகள்"), "depth", "sell,wanted", "air_conditioners", **EL)
cat("electronics.consoles", "electronics", ("Video games & consoles", "වීඩියෝ ක්‍රීඩා සහ කොන්සෝල", "வீடியோ கேம்கள் மற்றும் கன்சோல்கள்"), "depth",
    "sell,wanted", "consoles", **EL)
cat("electronics.other", "electronics", ("Other electronics", "වෙනත් ඉලෙක්ට්‍රොනික", "பிற இலத்திரனியல்"), "depth", "sell,wanted", "generic", **EL)

# 5 Home & Garden
cat("home", None, ("Home & Garden", "නිවස සහ වත්ත", "வீடு மற்றும் தோட்டம்"), "open", "sell,wanted", "none", **GEN)
cat("home.furniture", "home", ("Furniture", "ගෘහ භාණ්ඩ", "தளபாடங்கள்"), "open", "sell,wanted", "furniture", **GEN)
cat("home.kitchen", "home", ("Kitchen items", "මුළුතැන්ගෙයි භාණ්ඩ", "சமையலறைப் பொருட்கள்"), "open", "sell,wanted", "generic", **GEN)
cat("home.decor", "home", ("Home décor", "නිවාස අලංකරණ", "வீட்டு அலங்காரம்"), "open", "sell,wanted", "generic", **GEN)
cat("home.bathroom", "home", ("Bathroom & sanitary ware", "නාන කාමර සහ සනීපාරක්ෂක භාණ්ඩ", "குளியலறை மற்றும் சுகாதாரப் பொருட்கள்"), "open", "sell,wanted",
    "generic", **GEN)
cat("home.garden", "home", ("Garden", "වත්ත", "தோட்டம்"), "open", "sell,wanted", "generic", **GEN)
cat("home.other", "home", ("Other home items", "වෙනත් ගෘහ භාණ්ඩ", "பிற வீட்டுப் பொருட்கள்"), "open", "sell,wanted", "generic", **GEN)

# 6 Fashion & Beauty
cat("fashion", None, ("Fashion & Beauty", "විලාසිතා සහ රූපලාවන්‍ය", "ஆடை அணிகலன்கள் மற்றும் அழகு"), "open", "sell,wanted", "none", **GEN)
cat("fashion.clothing", "fashion", ("Clothing", "ඇඳුම්", "ஆடைகள்"), "open", "sell,wanted", "clothing", **GEN)
cat("fashion.shoes", "fashion", ("Shoes", "පාවහන්", "காலணிகள்"), "open", "sell,wanted", "fashion_items", **GEN)
cat("fashion.bags", "fashion", ("Bags & luggage", "බෑග් සහ ගමන් මලු", "பைகள் மற்றும் பயணப் பைகள்"), "open", "sell,wanted", "fashion_items", **GEN)
cat("fashion.watches", "fashion", ("Watches", "ඔරලෝසු", "கைக்கடிகாரங்கள்"), "open", "sell,wanted", "fashion_items", **GEN)
cat("fashion.jewellery", "fashion", ("Jewellery", "ස්වර්ණාභරණ", "நகைகள்"), "open", "sell,wanted", "jewellery", **GEN)
cat("fashion.beauty", "fashion", ("Beauty products", "රූපලාවන්‍ය නිෂ්පාදන", "அழகுசாதனப் பொருட்கள்"), "open", "sell,wanted", "beauty", **GEN)
cat("fashion.other", "fashion", ("Other fashion", "වෙනත් විලාසිතා", "பிற ஆடை அணிகலன்கள்"), "open", "sell,wanted", "generic", **GEN)

# 7 Hobbies, Sports & Kids
cat("hobbies", None, ("Hobbies, Sports & Kids", "විනෝදාංශ, ක්‍රීඩා සහ ළමා", "பொழுதுபோக்கு, விளையாட்டு மற்றும் குழந்தைகள்"), "open", "sell,wanted", "none", **GEN)
cat("hobbies.instruments", "hobbies", ("Musical instruments", "සංගීත භාණ්ඩ", "இசைக்கருவிகள்"), "open", "sell,wanted", "generic", **GEN)
cat("hobbies.sports", "hobbies", ("Sports & fitness", "ක්‍රීඩා සහ ව්‍යායාම", "விளையாட்டு மற்றும் உடற்பயிற்சி"), "open", "sell,wanted", "generic", **GEN)
cat("hobbies.art", "hobbies", ("Art & collectibles", "කලා කෘති සහ එකතු", "கலை மற்றும் சேகரிப்புகள்"), "open", "sell,wanted", "art", **GEN)
cat("hobbies.books", "hobbies", ("Books, music & films", "පොත්, සංගීතය සහ චිත්‍රපට", "புத்தகங்கள், இசை மற்றும் திரைப்படங்கள்"), "open", "sell,wanted",
    "generic", **GEN)
cat("hobbies.kids", "hobbies", ("Children's items", "ළමා භාණ්ඩ", "குழந்தைப் பொருட்கள்"), "open", "sell,wanted", "kids", **GEN)
cat("hobbies.other", "hobbies", ("Other hobbies", "වෙනත් විනෝදාංශ", "பிற பொழுதுபோக்கு"), "open", "sell,wanted", "generic", **GEN)

# 8 Business & Industry
cat("business", None, ("Business & Industry", "ව්‍යාපාර සහ කර්මාන්ත", "வணிகம் மற்றும் கைத்தொழில்"), "open", "sell,rent,wanted", "none", **GEN)
cat("business.office", "business", ("Office equipment", "කාර්යාල උපකරණ", "அலுவலக உபகரணங்கள்"), "open", "sell,wanted", "generic", **GEN)
cat("business.industrial", "business", ("Industrial tools & machinery", "කාර්මික මෙවලම් සහ යන්ත්‍රෝපකරණ", "கைத்தொழில் கருவிகள் மற்றும் இயந்திரங்கள்"), "open",
    "sell,rent,wanted", "industrial", **GEN)
cat("business.solar", "business", ("Solar & generators", "සූර්ය බලශක්ති සහ ජනක යන්ත්‍ර", "சூரிய சக்தி மற்றும் மின்பிறப்பாக்கிகள்"), "open",
    "sell,rent,wanted", "solar_generators", **GEN)
cat("business.building", "business", ("Building materials & tools", "ඉදිකිරීම් ද්‍රව්‍ය සහ මෙවලම්", "கட்டுமானப் பொருட்கள் மற்றும் கருவிகள்"), "open",
    "sell,wanted", "building_materials", price=(50, 50_000_000, "proposal"), safety="construction")
cat("business.wholesale", "business", ("Raw materials & wholesale", "අමුද්‍රව්‍ය සහ තොග", "மூலப்பொருட்கள் மற்றும் மொத்த விற்பனை"), "open", "sell,wanted",
    "raw_materials", **GEN)
cat("business.medical", "business", ("Medical equipment", "වෛද්‍ය උපකරණ", "மருத்துவ உபகரணங்கள்"), "open", "sell,rent,wanted", "generic",
    review="always_manual", note="Gated (07 §3): every ad reviewed by a person. Medicines are not allowed here (posting rules, K-0-14).", **GEN)
cat("business.other", "business", ("Other business items", "වෙනත් ව්‍යාපාරික භාණ්ඩ", "பிற வணிகப் பொருட்கள்"), "open", "sell,wanted", "generic", **GEN)

# 9 Agriculture
cat("agriculture", None, ("Agriculture", "කෘෂිකර්මය", "விவசாயம்"), "open", "sell,rent,wanted", "none", **GEN)
cat("agriculture.crops", "agriculture", ("Crops, seeds & plants", "බෝග, බීජ සහ පැළ", "பயிர்கள், விதைகள் மற்றும் கன்றுகள்"), "open", "sell,wanted", "produce", **GEN)
cat("agriculture.machinery", "agriculture", ("Farming tools & machinery", "ගොවිතැන් මෙවලම් සහ යන්ත්‍රෝපකරණ", "விவசாயக் கருவிகள் மற்றும் இயந்திரங்கள்"), "open",
    "sell,rent,wanted", "industrial", **GEN)
cat("agriculture.produce", "agriculture", ("Farm produce", "ගොවි නිෂ්පාදන", "பண்ணை உற்பத்திகள்"), "open", "sell,wanted", "produce", **GEN)
cat("agriculture.other", "agriculture", ("Other agriculture", "වෙනත් කෘෂිකාර්මික", "பிற விவசாயம்"), "open", "sell,wanted", "generic", **GEN)

# 10 Animals & Pets (gated)
AN = dict(review="always_manual", price=(0, 10_000_000, "proposal"), safety="pets",
          note="Gated (07 §3): every ad reviewed by a person; protected and wild species prohibited.")
cat("animals", None, ("Animals & Pets", "සතුන් සහ සුරතල් සතුන්", "விலங்குகள் மற்றும் செல்லப்பிராணிகள்"), "open", "sell,wanted,service", "none", **AN)
cat("animals.pets", "animals", ("Pets", "සුරතල් සතුන්", "செல்லப்பிராணிகள்"), "open", "sell,wanted", "pets", **AN)
cat("animals.pet_supplies", "animals", ("Pet food & accessories", "සුරතල් සතුන්ගේ ආහාර සහ උපාංග", "செல்லப்பிராணி உணவு மற்றும் துணைப்பொருட்கள்"), "open",
    "sell,wanted", "generic", **GEN)
cat("animals.farm", "animals", ("Farm animals", "ගොවිපළ සතුන්", "பண்ணை விலங்குகள்"), "open", "sell,wanted", "farm_animals", **AN)
cat("animals.vet", "animals", ("Veterinary services", "පශු වෛද්‍ය සේවා", "கால்நடை மருத்துவ சேவைகள்"), "open", "service", "vet_services",
    review="always_manual", price_required=False, price=(None, None, ""), photo_min=0, safety="general",
    note="Uses the 'service' ad type; Services itself opened in K-5-18.")

# 11 Education
ED = dict(price_required=False, price=(100, 10_000_000, "proposal"), photo_min=0, safety="general")
cat("education", None, ("Education", "අධ්‍යාපනය", "கல்வி"), "open", "service,sell,wanted", "none", **ED)
cat("education.tuition", "education", ("Tuition", "උපකාරක පන්ති", "தனியார் வகுப்புகள்"), "open", "service", "tuition", **ED)
cat("education.higher", "education", ("Higher education", "උසස් අධ්‍යාපනය", "உயர் கல்வி"), "open", "service", "courses", **ED)
cat("education.vocational", "education", ("Vocational courses", "වෘත්තීය පාඨමාලා", "தொழிற்பயிற்சிக் கற்கைநெறிகள்"), "open", "service", "courses", **ED)
cat("education.textbooks", "education", ("Textbooks", "පෙළ පොත්", "பாடப்புத்தகங்கள்"), "open", "sell,wanted", "textbooks",
    price=(50, 500_000, "proposal"), safety="general")

# 12 Services (R2; opened in K-5-18, 16 Dec 2026). The six subcategories are the ones ikman.lk uses
# (research note A-sri-lanka-competitors, Services) and 07 §3 row 12 proposes. Every services ad is
# read by a person before it shows (always_manual) [A]: 07 §3 says the category needs reviews and
# business checks to be trustworthy. A price is optional (many services quote per job).
SV = dict(review="always_manual", price_required=False, price=(100, 10_000_000, "proposal"), photo_min=0, safety="services")
cat("services", None, ("Services", "සේවා", "சேவைகள்"), "open", "service", "none", **SV)
cat("services.trade", "services", ("Trade services", "කාර්මික සේවා", "தொழில்நுட்ப வேலைச் சேவைகள்"), "open", "service", "services_trade", **SV)
cat("services.domestic", "services", ("Domestic services", "ගෘහ සේවා", "வீட்டுச் சேவைகள்"), "open", "service", "services_domestic", **SV)
cat("services.events", "services", ("Events & entertainment", "උත්සව සහ විනෝදාස්වාදය", "நிகழ்வுகள் மற்றும் பொழுதுபோக்கு"), "open", "service",
    "services_events", **SV)
cat("services.health", "services", ("Health & wellbeing", "සෞඛ්‍ය සහ යහපැවැත්ම", "சுகாதாரம் மற்றும் நல்வாழ்வு"), "open", "service",
    "services_health", **SV, note="No 'spa' or 'massage' type on purpose (rule P on sexual services); a real one posts under Other [A].")
cat("services.travel", "services", ("Travel & tourism", "ගමන් සහ සංචාරක සේවා", "பயணம் மற்றும் சுற்றுலா"), "open", "service",
    "services_travel", **SV, note="No visa or foreign-job type on purpose: foreign employment needs an SLBFE licence (07 §4.11) [A].")
cat("services.other", "services", ("Other services", "වෙනත් සේවා", "பிற சேவைகள்"), "open", "service", "services_other", **SV)

# 13 Jobs (R3 at the earliest), 14 Other
cat("jobs", None, ("Jobs", "රැකියා", "வேலைவாய்ப்புகள்"), "later", "job", "none", review="blocked", price_required=False, price=(None, None, ""),
    photo_min=0, safety="general", note="R3 at the earliest: fake job ads; overseas jobs need SLBFE approval (07 §3, §4.11).")
cat("other", None, ("Other", "වෙනත්", "பிற"), "open", "sell,wanted", "generic", **GEN)

CATEGORIES = C

# The icon each top category starts with on the website (its home page tiles): a key of the icon
# set (src/icons.py, drawings in src/icons/). Staff can choose another in the back office.
# Subcategories have none. A category without one shows the price tag.
ICONS = {
    "vehicles": "car", "property": "house", "mobiles": "mobile", "electronics": "monitor",
    "home": "sofa", "fashion": "shirt", "hobbies": "cricket", "business": "briefcase",
    "agriculture": "sprout", "animals": "dog", "education": "cap", "services": "tools",
    "jobs": "idCard", "other": "box",
}

# Safety-notice keys referenced above; their texts are written in K-0-14 (posting rules).
SAFETY_NOTICES = {
    "vehicle": "See the vehicle and the registration book in person; never pay an advance; check the transfer papers.",
    "property_sale": "Visit the property; check the deeds with a lawyer; never pay an advance to 'hold' it.",
    "rental": "Visit before paying any advance or key money; get a written agreement and a receipt.",
    "electronics": "Meet in a public place and test the item; never pay in advance; beware of fake payment receipts.",
    "construction": "Do not pay in advance for materials or labour; check the supplier (police warning, 17 Aug 2026).",
    "pets": "See the animal in person; never pay in advance for delivery.",
    "general": "Meet in a public place; never pay in advance.",
    "services": "Agree the work and the price in writing first; never pay the full amount before the work is done.",
}
