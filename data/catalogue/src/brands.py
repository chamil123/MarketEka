"""Brand and model lists for catalogue v1 (K-0-12).

Brand and model names are proper nouns: they are shown the same way in all
three languages, and Sinhala / Tamil spellings people type belong in the
search synonym dictionary (SRC-02), not here.

Source: Claude's general knowledge of the Sri Lankan market. NOT verified
against ikman's, riyasewana's or patpat's model lists (questions Q3, Q4 in
18-open-questions-and-decisions.md). Staff extend these lists in the back
office; every brand also gets an "Other model" option automatically, and the
brand list ends with "Other", whose free-text values are logged for staff.

Format: brand attribute -> list of (brand key, display name, [models] or None).
None means the brand attribute has no dependent model list.
"""

BRANDS = {
    "vehicle_brand": [
        ("toyota", "Toyota", ["Allion", "Aqua", "Axio", "Belta", "Camry", "C-HR", "Corolla", "Corolla Cross", "Dyna", "Fortuner",
                              "Hiace", "Hilux", "KDH", "Land Cruiser", "Land Cruiser Prado", "Noah", "Passo", "Premio", "Prius",
                              "Raize", "Roomy", "Rush", "Townace", "Vitz", "Voxy", "Yaris", "Coaster"]),
        ("nissan", "Nissan", ["Atlas", "Bluebird Sylphy", "Caravan", "Clipper", "Dayz", "Kicks", "Leaf", "March", "Navara", "Note",
                              "Sunny", "Tiida", "Vanette", "X-Trail"]),
        ("honda", "Honda", ["City", "Civic", "CR-V", "Fit", "Freed", "Grace", "Insight", "N-Box", "N-WGN", "Shuttle", "Vezel", "WR-V"]),
        ("suzuki", "Suzuki", ["A-Star", "Alto", "Baleno", "Celerio", "Dzire", "Ertiga", "Estilo", "Every", "Hustler", "Jimny",
                              "Maruti 800", "Spacia", "Swift", "Vitara", "Wagon R"]),
        ("mitsubishi", "Mitsubishi", ["ASX", "Attrage", "Canter", "eK Wagon", "L200", "Lancer", "Montero", "Outlander", "Pajero", "Rosa"]),
        ("mazda", "Mazda", ["Axela", "Bongo", "CX-3", "CX-5", "Demio", "Familia"]),
        ("daihatsu", "Daihatsu", ["Hijet", "Mira", "Move", "Rocky", "Tanto", "Terios"]),
        ("subaru", "Subaru", ["Forester", "Impreza", "Legacy", "XV"]),
        ("isuzu", "Isuzu", ["D-Max", "Elf", "MU-X"]),
        ("micro", "Micro", ["Actyon", "MX7", "Panda", "Trend"]),
        ("perodua", "Perodua", ["Axia", "Bezza", "Kelisa", "Myvi", "Viva"]),
        ("proton", "Proton", ["Exora", "Persona", "Saga"]),
        ("tata", "Tata", ["Ace", "Indica", "Nano", "Super Ace", "Xenon"]),
        ("mahindra", "Mahindra", ["Bolero", "KUV100", "Maxximo", "Scorpio"]),
        ("hyundai", "Hyundai", ["Accent", "Elantra", "Eon", "Grand i10", "Santa Fe", "Tucson"]),
        ("kia", "Kia", ["Cerato", "Picanto", "Rio", "Sorento", "Sportage"]),
        ("mercedes", "Mercedes-Benz", ["A-Class", "C-Class", "E-Class", "GLA", "GLC", "S-Class"]),
        ("bmw", "BMW", ["1 Series", "3 Series", "5 Series", "i3", "X1", "X3", "X5"]),
        ("audi", "Audi", ["A3", "A4", "A6", "Q3", "Q5", "Q7"]),
        ("lexus", "Lexus", ["CT 200h", "NX", "RX"]),
        ("land_rover", "Land Rover", ["Defender", "Discovery", "Range Rover", "Range Rover Evoque", "Range Rover Sport"]),
        ("ford", "Ford", ["Everest", "Ranger"]),
        ("volkswagen", "Volkswagen", ["Beetle", "Golf", "Polo"]),
        ("peugeot", "Peugeot", ["2008", "3008", "406"]),
        ("renault", "Renault", ["Kwid"]),
        ("mg", "MG", ["MG3", "ZS", "ZS EV"]),
        ("byd", "BYD", ["Atto 3", "Dolphin", "Seal"]),
        ("chery", "Chery", ["QQ", "Tiggo"]),
        ("dfsk", "DFSK", ["Glory"]),
        ("ashok_leyland", "Ashok Leyland", ["Dost", "Viking"]),
        ("hino", "Hino", ["300 Series", "500 Series"]),
        ("other", "Other", None),
    ],
    "motorbike_brand": [
        ("bajaj", "Bajaj", ["Avenger", "CT100", "Discover 125", "Platina", "Pulsar 150", "Pulsar N160", "Pulsar NS200"]),
        ("honda", "Honda", ["CB Shine", "CD 125", "Dio", "Grazia", "Hornet", "Unicorn", "X-Blade"]),
        ("tvs", "TVS", ["Apache RTR 160", "Jupiter", "Metro", "Ntorq", "Scooty Pep+", "Wego"]),
        ("yamaha", "Yamaha", ["Fascino", "FZ", "FZ-S", "MT-15", "R15", "Ray ZR"]),
        ("hero", "Hero", ["Dash", "Hunk", "Maestro", "Pleasure", "Splendor", "Xpulse"]),
        ("suzuki", "Suzuki", ["Access", "Burgman", "Gixxer"]),
        ("royal_enfield", "Royal Enfield", ["Bullet", "Classic 350", "Himalayan", "Meteor 350"]),
        ("kawasaki", "Kawasaki", ["Ninja"]),
        ("ktm", "KTM", ["Duke 200", "Duke 390", "RC 200"]),
        ("demak", "Demak", []),
        ("other", "Other", None),
    ],
    "three_wheeler_brand": [
        ("bajaj", "Bajaj", ["RE 2-stroke", "RE 4-stroke", "Maxima"]),
        ("tvs", "TVS", ["King"]),
        ("piaggio", "Piaggio", ["Ape"]),
        ("mahindra", "Mahindra", ["Alfa"]),
        ("other", "Other", None),
    ],
    "mobile_brand": [
        ("apple", "Apple", ["iPhone SE", "iPhone X", "iPhone XR", "iPhone 11", "iPhone 11 Pro", "iPhone 11 Pro Max",
                            "iPhone 12", "iPhone 12 Pro", "iPhone 12 Pro Max", "iPhone 13", "iPhone 13 Pro", "iPhone 13 Pro Max",
                            "iPhone 14", "iPhone 14 Plus", "iPhone 14 Pro", "iPhone 14 Pro Max",
                            "iPhone 15", "iPhone 15 Plus", "iPhone 15 Pro", "iPhone 15 Pro Max",
                            "iPhone 16", "iPhone 16 Plus", "iPhone 16 Pro", "iPhone 16 Pro Max", "iPhone 16e",
                            "iPhone 17", "iPhone Air", "iPhone 17 Pro", "iPhone 17 Pro Max",
                            "iPad", "iPad Air", "iPad mini", "iPad Pro", "Apple Watch"]),
        ("samsung", "Samsung", ["Galaxy A05", "Galaxy A06", "Galaxy A15", "Galaxy A16", "Galaxy A25", "Galaxy A26", "Galaxy A35",
                                "Galaxy A36", "Galaxy A55", "Galaxy A56", "Galaxy S23", "Galaxy S23 FE", "Galaxy S23 Ultra",
                                "Galaxy S24", "Galaxy S24 FE", "Galaxy S24 Ultra", "Galaxy S25", "Galaxy S25 Edge", "Galaxy S25 Ultra",
                                "Galaxy Z Flip", "Galaxy Z Fold", "Galaxy Tab A", "Galaxy Tab S", "Galaxy Watch"]),
        ("xiaomi", "Xiaomi / Redmi / POCO", ["Redmi 13C", "Redmi 14C", "Redmi A3", "Redmi Note 12", "Redmi Note 13", "Redmi Note 14",
                                             "POCO X6", "Xiaomi 14", "Xiaomi 15", "Redmi Pad"]),
        ("huawei", "Huawei", ["Nova 9", "Nova 10", "Nova 11", "Nova 12", "P30 Lite", "Y9 Prime", "MatePad"]),
        ("oppo", "Oppo", ["A18", "A38", "A58", "A78", "Reno 10", "Reno 11", "Reno 12"]),
        ("vivo", "Vivo", ["V29", "V30", "Y17s", "Y27", "Y36"]),
        ("realme", "Realme", ["C53", "C55", "11", "12"]),
        ("honor", "Honor", ["90", "X8a", "X9b"]),
        ("google", "Google", ["Pixel 7", "Pixel 7a", "Pixel 8", "Pixel 8a", "Pixel 8 Pro", "Pixel 9", "Pixel 9 Pro"]),
        ("oneplus", "OnePlus", ["Nord CE 3", "Nord CE 4", "12"]),
        ("nokia", "Nokia", ["C32", "G21"]),
        ("infinix", "Infinix", ["Hot 30", "Hot 40", "Smart 8"]),
        ("tecno", "Tecno", ["Camon 20", "Spark 10", "Spark 20"]),
        ("other", "Other", None),
    ],
    "computer_brand": [
        ("hp", "HP", None), ("dell", "Dell", None), ("lenovo", "Lenovo", None), ("asus", "Asus", None), ("acer", "Acer", None),
        ("apple", "Apple", None), ("msi", "MSI", None), ("microsoft", "Microsoft", None), ("samsung", "Samsung", None),
        ("huawei", "Huawei", None), ("toshiba", "Toshiba", None), ("other", "Other", None),
    ],
    "tv_brand": [
        ("samsung", "Samsung", None), ("lg", "LG", None), ("sony", "Sony", None), ("singer", "Singer", None), ("abans", "Abans", None),
        ("tcl", "TCL", None), ("hisense", "Hisense", None), ("panasonic", "Panasonic", None), ("sharp", "Sharp", None),
        ("xiaomi", "Xiaomi", None), ("philips", "Philips", None), ("other", "Other", None),
    ],
    "appliance_brand": [
        ("singer", "Singer", None), ("abans", "Abans", None), ("lg", "LG", None), ("samsung", "Samsung", None),
        ("panasonic", "Panasonic", None), ("sharp", "Sharp", None), ("hitachi", "Hitachi", None), ("toshiba", "Toshiba", None),
        ("whirlpool", "Whirlpool", None), ("haier", "Haier", None), ("midea", "Midea", None), ("philips", "Philips", None),
        ("other", "Other", None),
    ],
    "ac_brand": [
        ("samsung", "Samsung", None), ("lg", "LG", None), ("panasonic", "Panasonic", None), ("daikin", "Daikin", None),
        ("mitsubishi", "Mitsubishi Electric", None), ("midea", "Midea", None), ("gree", "Gree", None), ("haier", "Haier", None),
        ("hitachi", "Hitachi", None), ("singer", "Singer", None), ("abans", "Abans", None), ("carrier", "Carrier", None),
        ("other", "Other", None),
    ],
}

# brand attribute -> its dependent model attribute
MODEL_ATTR = {
    "vehicle_brand": "vehicle_model",
    "motorbike_brand": "motorbike_model",
    "three_wheeler_brand": "three_wheeler_model",
    "mobile_brand": "mobile_model",
}

OTHER_BRAND = ("Other", "වෙනත්", "பிற")
OTHER_MODEL = ("Other model", "වෙනත් මාදිලියක්", "பிற மாடல்")
