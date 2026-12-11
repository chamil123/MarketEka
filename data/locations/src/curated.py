"""Hand-written additions to the location seed (K-0-13).

Written by Claude from general knowledge; NOT reviewed by a native speaker.
Spelling variants that differ only in w/v, th/t, double letters or long
vowels are NOT listed: search folds those already (spikes/search). Only
genuinely different names people use belong here.
"""

LAUNCH_DISTRICTS = ["Colombo", "Gampaha", "Kandy"]  # 07 §3, owner decision D2

# English name in the dataset -> other names people type (Latin script).
# Keys may be a district or a city; "district:" prefix forces the district.
ALIASES = {
    # Colombo postal areas: how people name them (06 §3)
    "Colombo 1": ["Fort", "Colombo Fort", "Kotuwa"],
    "Colombo 2": ["Slave Island", "Kompannavidiya", "Kompanna Veediya", "Union Place"],
    "Colombo 3": ["Kollupitiya", "Colpetty"],
    "Colombo 4": ["Bambalapitiya"],
    "Colombo 5": ["Havelock Town", "Thimbirigasyaya", "Kirulapone"],
    "Colombo 6": ["Wellawatte", "Wellawatta", "Pamankada", "Kirulapone"],
    "Colombo 7": ["Cinnamon Gardens", "Kurunduwatta"],
    "Colombo 8": ["Borella"],
    "Colombo 9": ["Dematagoda"],
    "Colombo 10": ["Maradana", "Panchikawatte"],
    "Colombo 11": ["Pettah", "Pitakotuwa"],
    "Colombo 12": ["Hulftsdorp", "Aluthkade"],
    "Colombo 13": ["Kotahena", "Kochchikade"],
    "Colombo 14": ["Grandpass"],
    "Colombo 15": ["Modara", "Mattakkuliya", "Mutwal"],
    # places with a second name
    "Mount Lavinia": ["Galkissa"],
    "Sri Jayawardenepura": ["Kotte", "Sri Jayewardenepura Kotte"],
    "Kirulapana": ["Kirulapone"],
    "Dehiwala": ["Dehiwela"],
    "district:Kandy": ["Mahanuwara", "Nuwara", "Senkadagala"],
    "Negombo": ["Meegamuwa", "Migamuwa", "Neerkolumbu"],
    "district:Jaffna": ["Yalpanam", "Yapanaya"],
    "district:Trincomalee": ["Trinco", "Thirukonamalai", "Trikunamalaya"],
    "district:Batticaloa": ["Batti", "Madakalapuwa", "Mattakkalappu"],
    "district:Galle": ["Galla", "Gaalla"],
    "district:Nuwara Eliya": ["Nuwaraeliya"],
    "district:Monaragala": ["Moneragala"],
    "district:Kurunegala": ["Kurunagala"],
    "district:Hambantota": ["Ambanthottai"],
    "district:Kegalle": ["Kegalla"],
    "district:Mullaitivu": ["Mullaithivu"],
    "Ja-Ela": ["Jaela", "Ja Ela"],
}

# Words that mark a postal delivery point (a post office's sub-area, building
# or street), not a place a seller would pick. Rows matching these are
# excluded from the seed and listed for review.
DELIVERY_POINT_WORDS = [
    "street", "road", "mawatha", "square", "museum", "hospital", "university", "parliament", "army camp",
    "camp", "secretariat", "secretariant", "kachcheri", "bus stand", "labour", "gem & jewelry", "plats",
    "ministry", "department", "office", "college", "school", "estate office", "air force", "navy", "base",
    "prison", "airport", "harbour", "port", "station", "post office",
]
# Real villages whose names contain one of the words above.
DELIVERY_POINT_EXCEPTIONS = ["Central Camp", "Madhu Road"]

# Coordinates corrected by hand: English name -> (lat, lng, reason).
COORDINATE_OVERRIDES = {
    "Colombo 1": (6.9344, 79.8428, "Dataset point (6.876, 79.861) is in Wellawatte, about 6.5 km south of Fort."),
}

# Provinces where most place names are Tamil: romanised Tamil names are added
# as aliases only here (Tamil script does not mark voicing, so a Tamil
# rendering of a Sinhala name romanises badly, e.g. கண்டி -> "kanti").
TAMIL_ALIAS_PROVINCES = ["Northern", "Eastern"]
