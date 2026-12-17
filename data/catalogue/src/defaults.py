"""What follows from an option: values implied by a model (AI-PHOTO-SUGGESTIONS.md §6, D29).

When the photo reader suggests a model, these values are suggested with it, marked as
following from the model, never over a value the seller gave or the photos suggested.
Every Aqua is a hybrid automatic hatchback, so a seller who confirms "Toyota Aqua" has three
more fields filled. The seller still checks and can change every one.

Rule for this data: give a value only where it holds for nearly every unit of that model on
Sri Lankan roads. An Axio is automatic but comes as petrol and hybrid, so its fuel is left out;
a Wagon R's fuel is left out because sellers call the mild-hybrid kei cars "hybrid". Engine
capacity is left out everywhere in this first version: most models come with more than one
engine, and sellers know their own.

Source: Claude's general knowledge of the Sri Lankan market. NOT verified. Staff correct it in
the back office when they find it wrong (the editor does not show it yet: until then, change it
here and run `php artisan catalogue:vision`, which loads only these values and the photo
prompts and keeps every other edit staff made).

Format: attribute key -> {option: {implied attribute key: implied option key}}. An option of a
model list is written (brand key, model name as in brands.py); build.py turns it into the
option key ("toyota_aqua") and checks every name and value. An implied value must be an option
of its field in at least one category that has both fields: a Hilux's "pickup" is a body type
only on the SUV form, so it is dropped on the car form, where pickups are not offered.
"""

AUTO = "automatic"
MANUAL = "manual"

IMPLIES = {
    "vehicle_model": {
        # Toyota
        ("toyota", "Allion"): dict(fuel="petrol", transmission=AUTO, body_type="saloon"),
        ("toyota", "Aqua"): dict(fuel="hybrid", transmission=AUTO, body_type="hatchback"),
        ("toyota", "Axio"): dict(transmission=AUTO, body_type="saloon"),
        ("toyota", "Belta"): dict(fuel="petrol", transmission=AUTO, body_type="saloon"),
        ("toyota", "Camry"): dict(transmission=AUTO, body_type="saloon"),
        ("toyota", "C-HR"): dict(transmission=AUTO, body_type="suv"),
        ("toyota", "Corolla Cross"): dict(transmission=AUTO, body_type="suv"),
        ("toyota", "Coaster"): dict(fuel="diesel", transmission=MANUAL),
        ("toyota", "Dyna"): dict(fuel="diesel", transmission=MANUAL),
        ("toyota", "Fortuner"): dict(body_type="suv"),
        ("toyota", "Hilux"): dict(fuel="diesel", body_type="pickup"),
        ("toyota", "KDH"): dict(fuel="diesel"),
        ("toyota", "Land Cruiser"): dict(body_type="suv"),
        ("toyota", "Land Cruiser Prado"): dict(body_type="suv"),
        ("toyota", "Noah"): dict(transmission=AUTO, body_type="mpv"),
        ("toyota", "Passo"): dict(fuel="petrol", transmission=AUTO, body_type="hatchback"),
        ("toyota", "Premio"): dict(fuel="petrol", transmission=AUTO, body_type="saloon"),
        ("toyota", "Prius"): dict(fuel="hybrid", transmission=AUTO, body_type="hatchback"),
        ("toyota", "Raize"): dict(transmission=AUTO, body_type="suv"),
        ("toyota", "Roomy"): dict(fuel="petrol", transmission=AUTO),
        ("toyota", "Rush"): dict(fuel="petrol", body_type="suv"),
        ("toyota", "Vitz"): dict(fuel="petrol", transmission=AUTO, body_type="hatchback"),
        ("toyota", "Voxy"): dict(transmission=AUTO, body_type="mpv"),
        # Nissan
        ("nissan", "Atlas"): dict(fuel="diesel", transmission=MANUAL),
        ("nissan", "Bluebird Sylphy"): dict(fuel="petrol", transmission=AUTO, body_type="saloon"),
        ("nissan", "Clipper"): dict(fuel="petrol"),
        ("nissan", "Dayz"): dict(fuel="petrol", transmission=AUTO, body_type="hatchback"),
        ("nissan", "Kicks"): dict(transmission=AUTO, body_type="suv"),
        ("nissan", "Leaf"): dict(fuel="electric", transmission=AUTO, body_type="hatchback"),
        ("nissan", "March"): dict(fuel="petrol", transmission=AUTO, body_type="hatchback"),
        ("nissan", "Navara"): dict(fuel="diesel", body_type="pickup"),
        ("nissan", "Note"): dict(transmission=AUTO, body_type="hatchback"),
        ("nissan", "Sunny"): dict(fuel="petrol", body_type="saloon"),
        ("nissan", "Tiida"): dict(fuel="petrol", transmission=AUTO),
        ("nissan", "X-Trail"): dict(transmission=AUTO, body_type="suv"),
        # Honda
        ("honda", "City"): dict(fuel="petrol", body_type="saloon"),
        ("honda", "CR-V"): dict(transmission=AUTO, body_type="suv"),
        ("honda", "Fit"): dict(transmission=AUTO, body_type="hatchback"),
        ("honda", "Freed"): dict(transmission=AUTO, body_type="mpv"),
        ("honda", "Grace"): dict(transmission=AUTO, body_type="saloon"),
        ("honda", "Insight"): dict(fuel="hybrid", transmission=AUTO),
        ("honda", "N-Box"): dict(fuel="petrol", transmission=AUTO, body_type="hatchback"),
        ("honda", "N-WGN"): dict(fuel="petrol", transmission=AUTO, body_type="hatchback"),
        ("honda", "Shuttle"): dict(transmission=AUTO, body_type="estate"),
        ("honda", "Vezel"): dict(fuel="hybrid", transmission=AUTO, body_type="suv"),
        ("honda", "WR-V"): dict(body_type="suv"),
        # Suzuki
        ("suzuki", "A-Star"): dict(fuel="petrol", body_type="hatchback"),
        ("suzuki", "Alto"): dict(fuel="petrol", body_type="hatchback"),
        ("suzuki", "Celerio"): dict(fuel="petrol", body_type="hatchback"),
        ("suzuki", "Dzire"): dict(fuel="petrol", body_type="saloon"),
        ("suzuki", "Ertiga"): dict(fuel="petrol", body_type="mpv"),
        ("suzuki", "Estilo"): dict(fuel="petrol", body_type="hatchback"),
        ("suzuki", "Every"): dict(fuel="petrol"),
        ("suzuki", "Hustler"): dict(transmission=AUTO),
        ("suzuki", "Jimny"): dict(fuel="petrol", body_type="suv"),
        ("suzuki", "Maruti 800"): dict(fuel="petrol", transmission=MANUAL, body_type="hatchback"),
        ("suzuki", "Spacia"): dict(transmission=AUTO),
        ("suzuki", "Swift"): dict(body_type="hatchback"),
        ("suzuki", "Vitara"): dict(body_type="suv"),
        ("suzuki", "Wagon R"): dict(body_type="hatchback"),
        # Mitsubishi
        ("mitsubishi", "ASX"): dict(fuel="petrol", body_type="suv"),
        ("mitsubishi", "Attrage"): dict(fuel="petrol", body_type="saloon"),
        ("mitsubishi", "Canter"): dict(fuel="diesel", transmission=MANUAL),
        ("mitsubishi", "eK Wagon"): dict(fuel="petrol", transmission=AUTO, body_type="hatchback"),
        ("mitsubishi", "L200"): dict(fuel="diesel", body_type="pickup"),
        ("mitsubishi", "Lancer"): dict(fuel="petrol", body_type="saloon"),
        ("mitsubishi", "Montero"): dict(body_type="suv"),
        ("mitsubishi", "Outlander"): dict(transmission=AUTO, body_type="suv"),
        ("mitsubishi", "Pajero"): dict(body_type="suv"),
        ("mitsubishi", "Rosa"): dict(fuel="diesel", transmission=MANUAL),
        # Mazda
        ("mazda", "CX-3"): dict(transmission=AUTO, body_type="suv"),
        ("mazda", "CX-5"): dict(transmission=AUTO, body_type="suv"),
        ("mazda", "Demio"): dict(transmission=AUTO, body_type="hatchback"),
        # Daihatsu
        ("daihatsu", "Hijet"): dict(fuel="petrol"),
        ("daihatsu", "Mira"): dict(fuel="petrol", body_type="hatchback"),
        ("daihatsu", "Move"): dict(fuel="petrol", transmission=AUTO, body_type="hatchback"),
        ("daihatsu", "Rocky"): dict(transmission=AUTO, body_type="suv"),
        ("daihatsu", "Tanto"): dict(fuel="petrol", transmission=AUTO, body_type="hatchback"),
        ("daihatsu", "Terios"): dict(fuel="petrol", body_type="suv"),
        # Subaru
        ("subaru", "Forester"): dict(body_type="suv"),
        ("subaru", "XV"): dict(transmission=AUTO, body_type="suv"),
        # Isuzu
        ("isuzu", "D-Max"): dict(fuel="diesel", body_type="pickup"),
        ("isuzu", "Elf"): dict(fuel="diesel", transmission=MANUAL),
        ("isuzu", "MU-X"): dict(fuel="diesel", body_type="suv"),
        # Micro
        ("micro", "Actyon"): dict(body_type="suv"),
        ("micro", "MX7"): dict(body_type="suv"),
        ("micro", "Panda"): dict(fuel="petrol", body_type="hatchback"),
        ("micro", "Trend"): dict(fuel="petrol", body_type="hatchback"),
        # Perodua
        ("perodua", "Axia"): dict(fuel="petrol", body_type="hatchback"),
        ("perodua", "Bezza"): dict(fuel="petrol", body_type="saloon"),
        ("perodua", "Kelisa"): dict(fuel="petrol", body_type="hatchback"),
        ("perodua", "Myvi"): dict(fuel="petrol", body_type="hatchback"),
        ("perodua", "Viva"): dict(fuel="petrol", body_type="hatchback"),
        # Proton
        ("proton", "Exora"): dict(fuel="petrol", body_type="mpv"),
        ("proton", "Persona"): dict(fuel="petrol", body_type="saloon"),
        ("proton", "Saga"): dict(fuel="petrol", body_type="saloon"),
        # Tata
        ("tata", "Ace"): dict(fuel="diesel", transmission=MANUAL),
        ("tata", "Indica"): dict(body_type="hatchback"),
        ("tata", "Nano"): dict(fuel="petrol", body_type="hatchback"),
        ("tata", "Super Ace"): dict(fuel="diesel", transmission=MANUAL),
        ("tata", "Xenon"): dict(fuel="diesel", body_type="pickup"),
        # Mahindra
        ("mahindra", "Bolero"): dict(fuel="diesel", transmission=MANUAL),
        ("mahindra", "Maxximo"): dict(fuel="diesel", transmission=MANUAL),
        ("mahindra", "Scorpio"): dict(fuel="diesel", body_type="suv"),
        # Hyundai
        ("hyundai", "Elantra"): dict(fuel="petrol", body_type="saloon"),
        ("hyundai", "Eon"): dict(fuel="petrol", transmission=MANUAL, body_type="hatchback"),
        ("hyundai", "Grand i10"): dict(fuel="petrol", body_type="hatchback"),
        ("hyundai", "Santa Fe"): dict(body_type="suv"),
        ("hyundai", "Tucson"): dict(body_type="suv"),
        # Kia
        ("kia", "Picanto"): dict(fuel="petrol", body_type="hatchback"),
        ("kia", "Sorento"): dict(body_type="suv"),
        ("kia", "Sportage"): dict(body_type="suv"),
        # Mercedes-Benz, BMW, Audi, Lexus, Land Rover
        ("mercedes", "A-Class"): dict(transmission=AUTO, body_type="hatchback"),
        ("mercedes", "GLA"): dict(transmission=AUTO, body_type="suv"),
        ("mercedes", "GLC"): dict(transmission=AUTO, body_type="suv"),
        ("mercedes", "S-Class"): dict(transmission=AUTO, body_type="saloon"),
        ("bmw", "1 Series"): dict(body_type="hatchback"),
        ("bmw", "i3"): dict(transmission=AUTO, body_type="hatchback"),
        ("bmw", "X1"): dict(transmission=AUTO, body_type="suv"),
        ("bmw", "X3"): dict(transmission=AUTO, body_type="suv"),
        ("bmw", "X5"): dict(transmission=AUTO, body_type="suv"),
        ("audi", "Q3"): dict(transmission=AUTO, body_type="suv"),
        ("audi", "Q5"): dict(transmission=AUTO, body_type="suv"),
        ("audi", "Q7"): dict(transmission=AUTO, body_type="suv"),
        ("lexus", "CT 200h"): dict(fuel="hybrid", transmission=AUTO, body_type="hatchback"),
        ("lexus", "NX"): dict(transmission=AUTO, body_type="suv"),
        ("lexus", "RX"): dict(transmission=AUTO, body_type="suv"),
        ("land_rover", "Defender"): dict(body_type="suv"),
        ("land_rover", "Discovery"): dict(body_type="suv"),
        ("land_rover", "Range Rover"): dict(transmission=AUTO, body_type="suv"),
        ("land_rover", "Range Rover Evoque"): dict(transmission=AUTO, body_type="suv"),
        ("land_rover", "Range Rover Sport"): dict(transmission=AUTO, body_type="suv"),
        # Ford, Volkswagen, Peugeot, Renault, MG, BYD, Chery
        ("ford", "Everest"): dict(fuel="diesel", body_type="suv"),
        ("ford", "Ranger"): dict(fuel="diesel", body_type="pickup"),
        ("volkswagen", "Golf"): dict(body_type="hatchback"),
        ("volkswagen", "Polo"): dict(fuel="petrol", body_type="hatchback"),
        ("peugeot", "2008"): dict(body_type="suv"),
        ("peugeot", "3008"): dict(body_type="suv"),
        ("peugeot", "406"): dict(body_type="saloon"),
        ("renault", "Kwid"): dict(fuel="petrol", body_type="hatchback"),
        ("mg", "MG3"): dict(body_type="hatchback"),
        ("mg", "ZS"): dict(fuel="petrol", body_type="suv"),
        ("mg", "ZS EV"): dict(fuel="electric", transmission=AUTO, body_type="suv"),
        ("byd", "Atto 3"): dict(fuel="electric", transmission=AUTO, body_type="suv"),
        ("byd", "Dolphin"): dict(fuel="electric", transmission=AUTO, body_type="hatchback"),
        ("byd", "Seal"): dict(fuel="electric", transmission=AUTO, body_type="saloon"),
        ("chery", "QQ"): dict(fuel="petrol", body_type="hatchback"),
        ("chery", "Tiggo"): dict(body_type="suv"),
        # Lorries and buses
        ("ashok_leyland", "Dost"): dict(fuel="diesel", transmission=MANUAL),
        ("ashok_leyland", "Viking"): dict(fuel="diesel", transmission=MANUAL),
        ("hino", "300 Series"): dict(fuel="diesel"),
        ("hino", "500 Series"): dict(fuel="diesel"),
    },
    # Motorbikes: the form has fuel (petrol or electric) and the bike's type, not a gearbox.
    "motorbike_model": {
        ("bajaj", "Avenger"): dict(fuel="petrol", bike_type="motorbike"),
        ("bajaj", "CT100"): dict(fuel="petrol", bike_type="motorbike"),
        ("bajaj", "Discover 125"): dict(fuel="petrol", bike_type="motorbike"),
        ("bajaj", "Platina"): dict(fuel="petrol", bike_type="motorbike"),
        ("bajaj", "Pulsar 150"): dict(fuel="petrol", bike_type="motorbike"),
        ("bajaj", "Pulsar N160"): dict(fuel="petrol", bike_type="motorbike"),
        ("bajaj", "Pulsar NS200"): dict(fuel="petrol"),
        ("honda", "CB Shine"): dict(fuel="petrol", bike_type="motorbike"),
        ("honda", "CD 125"): dict(fuel="petrol", bike_type="motorbike"),
        ("honda", "Dio"): dict(fuel="petrol", bike_type="scooter"),
        ("honda", "Grazia"): dict(fuel="petrol", bike_type="scooter"),
        ("honda", "Hornet"): dict(fuel="petrol", bike_type="motorbike"),
        ("honda", "Unicorn"): dict(fuel="petrol", bike_type="motorbike"),
        ("honda", "X-Blade"): dict(fuel="petrol", bike_type="motorbike"),
        ("tvs", "Apache RTR 160"): dict(fuel="petrol"),
        ("tvs", "Jupiter"): dict(fuel="petrol", bike_type="scooter"),
        ("tvs", "Metro"): dict(fuel="petrol", bike_type="motorbike"),
        ("tvs", "Ntorq"): dict(fuel="petrol", bike_type="scooter"),
        ("tvs", "Scooty Pep+"): dict(fuel="petrol", bike_type="scooter"),
        ("tvs", "Wego"): dict(fuel="petrol", bike_type="scooter"),
        ("yamaha", "Fascino"): dict(fuel="petrol", bike_type="scooter"),
        ("yamaha", "FZ"): dict(fuel="petrol", bike_type="motorbike"),
        ("yamaha", "FZ-S"): dict(fuel="petrol", bike_type="motorbike"),
        ("yamaha", "MT-15"): dict(fuel="petrol"),
        ("yamaha", "R15"): dict(fuel="petrol", bike_type="sports"),
        ("yamaha", "Ray ZR"): dict(fuel="petrol", bike_type="scooter"),
        ("hero", "Dash"): dict(fuel="petrol", bike_type="scooter"),
        ("hero", "Hunk"): dict(fuel="petrol", bike_type="motorbike"),
        ("hero", "Maestro"): dict(fuel="petrol", bike_type="scooter"),
        ("hero", "Pleasure"): dict(fuel="petrol", bike_type="scooter"),
        ("hero", "Splendor"): dict(fuel="petrol", bike_type="motorbike"),
        ("hero", "Xpulse"): dict(fuel="petrol", bike_type="off_road"),
        ("suzuki", "Access"): dict(fuel="petrol", bike_type="scooter"),
        ("suzuki", "Burgman"): dict(fuel="petrol", bike_type="scooter"),
        ("suzuki", "Gixxer"): dict(fuel="petrol"),
        ("royal_enfield", "Bullet"): dict(fuel="petrol", bike_type="motorbike"),
        ("royal_enfield", "Classic 350"): dict(fuel="petrol", bike_type="motorbike"),
        ("royal_enfield", "Himalayan"): dict(fuel="petrol", bike_type="off_road"),
        ("royal_enfield", "Meteor 350"): dict(fuel="petrol", bike_type="motorbike"),
        ("kawasaki", "Ninja"): dict(fuel="petrol", bike_type="sports"),
        ("ktm", "Duke 200"): dict(fuel="petrol"),
        ("ktm", "Duke 390"): dict(fuel="petrol"),
        ("ktm", "RC 200"): dict(fuel="petrol", bike_type="sports"),
    },
    # Three-wheelers: fuel and engine stroke.
    "three_wheeler_model": {
        ("bajaj", "RE 2-stroke"): dict(fuel="petrol", stroke="two"),
        ("bajaj", "RE 4-stroke"): dict(fuel="petrol", stroke="four"),
        ("bajaj", "Maxima"): dict(stroke="four"),
        ("tvs", "King"): dict(fuel="petrol", stroke="four"),
        ("mahindra", "Alfa"): dict(fuel="diesel", stroke="four"),
    },
}
