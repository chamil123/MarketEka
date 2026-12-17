# 07 — Category and attribute architecture

Research date: **25 Nov 2026**. Labels as defined in `01-market-overview.md`.

**Status of this document.** ikman's category tree was read in full [V] (`_research-notes/A` §1.3) and is used as market evidence of what Sri Lankans list. The attribute lists below are **our design [R]**. ikman's own posting form is behind login and riyasewana and patpat were unreadable, so the attribute lists must be checked against those sites by hand before launch (`18-open-questions-and-decisions.md`, Q3).

## 1. Design principles

1. **Categories, attributes, options, units, filters and rules are rows in the database.** Adding "Electric scooters" or a "Battery health" field needs no deployment.
2. **The posting form and the filter panel are generated** from those rows. The frontend has one form renderer and one filter renderer, and no category-specific screens.
3. **A small set of fixed columns** exists on every ad (title, description, price, location, type, condition), because every search and every list needs them and they must be fast.
4. **Everything else is a typed attribute value** stored as JSON on the ad and copied into the search index for filtering.
5. **Every name is trilingual** (English, Sinhala, Tamil), including option values, so an ad written in one language still shows its facts in the other two.
6. **Attribute sets are versioned** by never deleting: an attribute or option is retired, and old ads keep their values.

## 2. Building blocks

### 2.1 Ad types

| Type | Meaning | Price label |
|---|---|---|
| `sell` | Offering an item | Price |
| `rent` | Offering something for rent | Price per day / month / year |
| `wanted` | Looking for something | Budget (optional) |
| `service` | Offering a service | Price, or "from", or per hour/day |
| `job` | A vacancy (not at launch) | Salary range (optional) |

Each category lists which types it allows.

### 2.2 Attribute data types

| Type | Stored as | Filter generated | Example |
|---|---|---|---|
| `select` | option id | Checkbox list / dropdown | Fuel type |
| `multiselect` | array of option ids | Checkbox list | Features (A/C, power steering) |
| `dependent_select` | option id with a parent option | Cascading dropdown | Model (depends on Brand) |
| `integer` | number | Range (min–max) | Mileage, bedrooms |
| `decimal` | number + unit | Range | Land size |
| `year` | number | Range | Year of manufacture |
| `boolean` | true/false | Toggle | Negotiable, parking |
| `text` | short string | Not filterable | Trim / edition |
| `date` | date | Range | Available from |
| `location` | a map point (lat, lng) | Not filterable | Where a plot of land is; shown rounded to about 500 m |

### 2.3 Attribute definition fields

| Field | Purpose |
|---|---|
| `key` | Stable machine name (`mileage_km`); never changes |
| `label_en / _si / _ta` | Shown to users |
| `type` | From 2.2 |
| `unit` and allowed units | km; perches / acres; sq ft |
| `is_required` | Per category and per ad type |
| `is_filterable`, `is_sortable` | Whether a filter or sort is generated |
| `show_on_card`, `show_in_title_hint` | Up to three attributes shown on the ad card |
| `validation` | min, max, step, regex, allowed years |
| `help_text` (trilingual) | Under the field |
| `visible_when` | Show only when another attribute has a value (for example "Battery range" when Fuel = Electric) |
| `is_private` | Collected but never shown publicly (IMEI, chassis number) |
| `position`, `group` | Order and grouping in the form |
| `status` | active / retired |

### 2.4 Inheritance

A category inherits its parent's attributes and may add, hide or re-require them. "Cars", "Vans" and "SUVs" share the Vehicle set; "Cars" adds body type.

### 2.5 Fixed fields on every ad

| Field | Rule |
|---|---|
| Title | 10–70 graphemes; no phone numbers or links; not all capitals |
| Description | 20–4,000 graphemes; phone numbers and links removed with a notice |
| Price | Required where the category says so; whole rupees; a lower and upper sanity bound per category |
| Negotiable | Yes / No |
| Ad type | From 2.1 |
| Condition | New / Used / Reconditioned, where the category uses it |
| District and city | Required |
| Photos | 1–10; at least one required except for `wanted` and some services |
| Seller kind | Private / Trader (from the account; shown on the ad) |
| Contact | Verified numbers of the account; chat on by default |

## 3. Category tree

Launch status: **Depth** = full attribute work and marketing focus at launch. **Open** = available at launch with a basic attribute set. **Later** = not at launch, with the reason.

Reason for the focus [R]: Vehicles, Property, Mobiles and Electronics hold about 79% of ikman's ads [V], and the documented scams concentrate in phones and electronics [O].

| # | Top category | Subcategories | Types | Launch |
|---|---|---|---|---|
| 1 | **Vehicles** | Cars; SUVs & Jeeps; Vans; Motorbikes & Scooters; Three-wheelers; Lorries & Trucks; Buses; Heavy machinery & Tractors; Bicycles; Boats; Vehicle rentals; Parts & accessories; Vehicle services | sell, rent, wanted, service | Depth |
| 2 | **Property** | Houses for sale; Apartments for sale; Land for sale; Commercial property for sale; Houses for rent; Apartments for rent; Rooms & annexes; Commercial property for rent; Land for rent/lease; Holiday & short-term rentals | sell, rent, wanted | Depth |
| 3 | **Mobiles & Tablets** | Mobile phones; Tablets; Smart watches & bands; Accessories; Spare parts | sell, wanted | Depth |
| 4 | **Electronics** | Laptops; Desktop computers; Computer accessories & parts; TVs; Audio; Cameras; Home appliances; Air conditioners; Video games & consoles; Other electronics | sell, wanted | Depth |
| 5 | **Home & Garden** | Furniture; Kitchen items; Home décor; Bathroom & sanitary ware; Garden; Other home items | sell, wanted | Open |
| 6 | **Fashion & Beauty** | Clothing; Shoes; Bags & luggage; Watches; Jewellery; Beauty products; Other | sell, wanted | Open |
| 7 | **Hobbies, Sports & Kids** | Musical instruments; Sports & fitness; Art & collectibles; Books, music & films; Children's items; Other | sell, wanted | Open |
| 8 | **Business & Industry** | Office equipment; Industrial tools & machinery; Solar & generators; Building materials & tools; Raw materials & wholesale; Medical equipment (gated); Other | sell, rent, wanted | Open |
| 9 | **Agriculture** | Crops, seeds & plants; Farming tools & machinery; Farm produce; Other | sell, wanted | Open |
| 10 | **Animals & Pets** | Pets; Pet food & accessories; Farm animals; Veterinary services | sell, service | Open, **gated** (manual review; no protected species) |
| 11 | **Education** | Tuition; Higher education; Vocational courses; Textbooks | service, sell | Open |
| 12 | **Services** | Trade services; Domestic services; Events; Health & wellbeing; Travel & tourism; Other | service | Later (R2): needs reviews and business verification to be trustworthy. **Opened 16 Dec 2026 (K-5-18)** with these six, every ad read by a person [A] |
| 13 | **Jobs** | By job function | job | Later (R3 at the earliest): fake job ads are a documented problem [C][O]; overseas jobs need SLBFE approval [O] |
| 14 | **Other** | — | sell, wanted | Open |

## 4. Attribute sets

R = required, O = optional. F = generates a search filter. C = shown on the ad card. "Private" = collected, never shown.

### 4.1 Vehicles — common set (Cars, SUVs, Vans, Lorries, Buses)

| Attribute | Type | R/O | F | C | Validation / notes |
|---|---|---|---|---|---|
| Brand | select | R | F | — | Managed list; "Other" allowed and reported to staff |
| Model | dependent_select | R | F | — | Depends on Brand |
| Trim / edition | text | O | — | — | 0–40 graphemes |
| Year of manufacture | year | R | F | C | 1950 – current year + 1 |
| Year of registration | year | O | F | — | ≥ year of manufacture |
| Condition | select | R | F | — | Brand new (unregistered) / Registered (used) / Reconditioned (unregistered) |
| Mileage | integer (km) | R unless brand new | F | C | 0 – 1,500,000 |
| Fuel type | select | R | F | C | Petrol / Diesel / Hybrid / Plug-in hybrid / Electric / CNG-LPG |
| Transmission | select | R | F | — | Automatic / Manual / Tiptronic |
| Engine capacity | integer (cc) | R unless electric | F | — | 50 – 20,000 |
| Battery capacity | decimal (kWh) | O | — | — | Visible when fuel is Electric or Plug-in hybrid |
| Body type | select | R for Cars/SUVs | F | — | Hatchback / Saloon / Estate / SUV / Coupé / Convertible / MPV / Pickup |
| Colour | select | O | F | — | — |
| Number of previous owners | integer | O | F | — | 0 – 20 |
| Seller is the registered owner | boolean | R | F | — | Shown on the ad. Basis: Department of Motor Traffic warnings about "open papers" [O] |
| Registration number prefix | text | O | — | — | Province letters and series only (for example "CBA-"), not the full plate |
| Chassis number | text | O | — | — | **Private**; used only to detect the same vehicle on several accounts |
| Features | multiselect | O | F | — | A/C, power steering, power windows, reverse camera, airbags, ABS, alloy wheels, sunroof |
| Leasing | select | O | F | — | No lease / Lease to be settled by seller / Lease can be transferred |
| Exchange considered | boolean | O | F | — | — |

Price: required; sanity range Rs. 50,000 – 500,000,000.

**Motorbikes & Scooters** — Brand R, Model R, Year R, Mileage R, Engine capacity R (cc), Type (Scooter / Motorbike / Sports / Off-road / E-bike) R, Fuel (Petrol / Electric) R, Condition R, Registered owner R, Start type (kick / electric) O.

**Three-wheelers** — Brand R (Bajaj, Piaggio, TVS, other), Model R, Year R, Mileage R, Fuel (Petrol / Diesel / Electric / LPG) R, Stroke (2 / 4) O, Condition R, Registered owner R, Meter fitted O.

**Lorries, Trucks, Buses, Heavy machinery** — common set plus Payload (kg) or Seats O, Body (tipper, freezer, flatbed, box) O, Operating hours for machinery O.

**Parts & accessories** — Part type (select) R, Vehicle type R, Compatible brand O, Compatible model O, Condition (New / Used / Reconditioned) R, Genuine / After-market O.

**Vehicle rentals** — Vehicle type R, With driver / Self-drive R, Rate period (day / week / month) R, Deposit O.

### 4.2 Property

Units: land in **perches** or **acres**; floor area in **square feet** [A — confirm local convention by hand].

**Houses and apartments for sale**

| Attribute | Type | R/O | F | C | Validation / notes |
|---|---|---|---|---|---|
| Property type | select | R | F | — | House / Apartment / Villa / Bungalow / Annex |
| Bedrooms | integer | R | F | C | 0 – 20 (0 = studio) |
| Bathrooms | integer | R | F | C | 0 – 20 |
| Floor area | decimal (sq ft) | R | F | C | 100 – 100,000 |
| Land size | decimal (perches / acres) | R for houses | F | — | > 0 |
| Floors | integer | O | F | — | 1 – 100 |
| Floor number | integer | O (apartments) | — | — | — |
| Furnishing | select | O | F | — | Unfurnished / Semi-furnished / Furnished |
| Parking spaces | integer | O | F | — | 0 – 20 |
| Age of building | select | O | F | — | Under construction / New / 1–5 / 6–10 / 11–20 / 20+ years |
| Deed type | select | O | F | — | Clear deed / Other; explained in help text |
| Advertised by | select | R | F | — | Owner / Agent / Developer. Basis: complaints about agents posing as owners [C] |
| Features | multiselect | O | F | — | A/C, hot water, garden, pool, lift, generator, security, mains water |
| Road access width | decimal (ft) | O | — | — | — |
| Map pin | location | O | — | — | Approximate; never the exact house |

**Land for sale** — Land type (Residential / Commercial / Agricultural / Bare) R, Land size R (perches or acres), Price basis (Total / Per perch / Per acre) R, Road frontage O, Electricity available O, Water available O, Deed type O, Advertised by R.

**Rentals (houses, apartments, rooms & annexes)** — the sale attributes that apply, plus: Rent period (Month / Year / Day) R, **Advance / key money (months)** R, Minimum lease (months) O, Available from (date) O, Suitable for (Family / Students / Professionals / Any) O, Bills included O. Basis for requiring the advance: complaints about misleading rental ads [C].

**Commercial property** — Type (Shop / Office / Warehouse / Factory / Hotel / Building) R, Floor area R, Land size O, Parking O, Advertised by R.

**Holiday & short-term rentals** — Sleeps (persons) R, Bedrooms R, Rate per night R, Minimum nights O.

Price: required; sanity range for sale Rs. 100,000 – 10,000,000,000.

### 4.3 Mobiles & Tablets

| Attribute | Type | R/O | F | C | Validation / notes |
|---|---|---|---|---|---|
| Brand | select | R | F | — | — |
| Model | dependent_select | R | F | — | — |
| Condition | select | R | F | C | Brand new (sealed) / Used / Refurbished |
| Storage | select | R | F | C | 16 GB … 1 TB |
| RAM | select | O | F | — | — |
| Colour | select | O | — | — | — |
| Warranty | select | R | F | — | None / Shop warranty / Company warranty; months when not None |
| Network | select | O | F | — | 4G / 5G |
| Dual SIM | boolean | O | F | — | — |
| Battery health (%) | integer | O | — | — | 1 – 100; visible when Used |
| Box and accessories included | multiselect | O | — | — | Box, charger, receipt |
| IMEI | text | O | — | — | **Private**; 15 digits; used only to detect the same handset on several accounts. No public stolen-phone registry was found for Sri Lanka [NV] |

Accessories and spare parts — Type R, Compatible brand O, Condition R.

Price: required; sanity range Rs. 500 – 2,000,000. Ads priced far below the median for the same model are held for review once enough data exists (`TRS-03`).

### 4.4 Electronics

**Laptops and desktops** — Brand R, Model O, Condition R, Processor (select family) R, RAM R, Storage size R, Storage type (SSD / HDD / both) O, Screen size O, Graphics (integrated / dedicated) O, Warranty R.

**TVs** — Brand R, Screen size (inches) R, Type (LED / OLED / QLED) O, Smart TV O, Condition R, Warranty R.

**Home appliances** — Appliance type (Fridge / Washing machine / Cooker / Microwave / Fan / Other) R, Brand R, Capacity (litres / kg) O, Condition R, Warranty R.

**Air conditioners** — Brand R, Capacity (BTU) R, Type (Inverter / Non-inverter) R, Condition R, Installation included O.

**Cameras, audio, consoles** — Brand R, Model O, Type R, Condition R, Warranty O.

### 4.5 Home & Garden

**Furniture** — Type (Sofa / Bed / Table / Chair / Wardrobe / Office / Other) R, Material (Teak / Mahogany / Other wood / Steel / Plastic / Fabric) O, Condition R, Delivery available O.

Other subcategories — Type R, Condition R, Brand O.

### 4.6 Fashion & Beauty

**Clothing** — For (Men / Women / Boys / Girls / Unisex) R, Type R, Size O, Condition R, Brand O.

**Shoes, bags, watches, jewellery** — For R, Type R, Brand O, Condition R. Jewellery: Material O. (Note: PayHere does not onboard gem and jewellery merchants [V]; this affects paid features for such businesses, not free ads.)

### 4.7 Hobbies, Sports & Kids

**Musical instruments** — Instrument type R, Brand O, Condition R.
**Sports & fitness** — Sport / equipment type R, Brand O, Condition R.
**Art & collectibles** — Type R, Age / period O.
**Children's items** — Type R, Age group O, Condition R.

### 4.8 Business & Industry, Agriculture

**Industrial tools & machinery / Farming machinery** — Type R, Brand O, Condition R, Power source O, Year O.
**Building materials** — Material type R, Unit (bag / cube / sheet / foot) R, Delivery available O. Category safety notice shown [O police warning, 17 Aug 2026].
**Solar & generators** — Type R, Capacity (kW / kVA) R, Brand O, Condition R.
**Crops, seeds, produce** — Type R, Quantity and unit O, Organic O.

### 4.9 Animals & Pets (gated)

Animal type R (Dog / Cat / Bird / Fish / Rabbit / Cattle / Goat / Poultry / Other), Breed O, Age R, Sex O, Vaccinated O. Manual review of every ad; protected and wild species prohibited (legal detail not verified [NV] — confirm with a lawyer).

### 4.10 Education and Services

**Tuition** — Subject R, Level (Primary / O-Level / A-Level / University / Professional / Language) R, Mode (Home visit / Class / Online) R, Medium (Sinhala / Tamil / English) R.

**Services (R2)** — Service type R, Service area (districts, multiselect) R, Experience (years) O, Business registration O. As built (K-5-18): one service-type list, of which each subcategory offers its own part; "Registered business" is a yes/no the advertiser states, not checked by Marketeka; the types are listed in `data/catalogue/src/fields.py` [A].

### 4.11 Jobs (R3 at the earliest)

Job function R, Employment type (Full-time / Part-time / Contract / Internship) R, Salary range O, Experience O, Employer name R, **Local / Overseas** R. If Overseas: SLBFE licence number R, SLBFE approval reference R, manual review [O — SLBFE Act s.37A as summarised].

## 5. Validation rules that apply everywhere

| Rule | Reason |
|---|---|
| Price within the category's sanity range; otherwise the seller is asked to confirm | Catches "Rs. 1" bait prices and missing zeros |
| No phone numbers, emails or links in title or description | Contact goes through verified numbers and chat |
| At least one photo; no photo that is mostly text or a phone number (R3 check) | Keeps results clean |
| Dependent selects must match (model belongs to brand) | Data quality for filters |
| Year of registration ≥ year of manufacture; mileage plausible for age (warning only) | Odometer fraud is a known problem [O]; we can only warn |
| Required attributes may differ by ad type (`wanted` requires fewer) | A buyer does not know the mileage they will get |
| Free-text "Other" values are logged for staff to turn into options | Lists stay current |

## 6. Category rules stored as data

| Rule field | Example |
|---|---|
| `status` | active / hidden / retired |
| `allowed_ad_types` | sell, wanted |
| `review_mode` | `risk_based` (default), `always_manual` (Pets), `blocked` (Firearms) |
| `required_verification` | none / phone / id / business (overseas jobs: business) |
| `price_required`, `price_min`, `price_max` | — |
| `free_active_ads_private` | Not set at launch: no limit (owner's decision). Proposed later values: Vehicles 3, Property 3, others 20 |
| `ad_lifetime_days` | 60 (default), 30 (rentals) |
| `safety_notice_id` | Building materials → construction-scam notice |
| `photo_min`, `photo_max` | 1 / 10 |

**Free ad limits for private accounts.** The owner decided on 25 Nov 2026 to start with everything free and no limits, and to enable packages once the site grows. The setting therefore exists but is empty at launch. The proposal for later [R]: a private account may hold up to 3 live ads in Vehicles and 3 in Property. Beyond that the account is asked to become a business account (free during the launch period). Reason: it separates dealers from private sellers honestly, which the CAA direction asks for [O] and which keeps results from being crowded; it is not a paywall. The numbers are a starting point to adjust from data.

## 7. Worked example — how one category is defined

```json
{
  "category": "vehicles/cars",
  "inherits": "vehicles/_common",
  "allowed_ad_types": ["sell", "wanted"],
  "review_mode": "risk_based",
  "price": { "required": true, "min": 50000, "max": 500000000 },
  "attributes": [
    { "key": "brand", "type": "select", "required": true, "filterable": true },
    { "key": "model", "type": "dependent_select", "depends_on": "brand", "required": true, "filterable": true },
    { "key": "year_made", "type": "year", "required": true, "filterable": true, "show_on_card": true,
      "validation": { "min": 1950, "max": "current_year+1" } },
    { "key": "mileage_km", "type": "integer", "unit": "km", "filterable": true, "show_on_card": true,
      "required_unless": { "condition": "brand_new" }, "validation": { "min": 0, "max": 1500000 } },
    { "key": "fuel", "type": "select", "required": true, "filterable": true, "show_on_card": true },
    { "key": "battery_kwh", "type": "decimal", "unit": "kWh",
      "visible_when": { "fuel": ["electric", "plug_in_hybrid"] } },
    { "key": "registered_owner", "type": "boolean", "required": true, "filterable": true },
    { "key": "chassis_no", "type": "text", "private": true }
  ]
}
```

The same definition drives four things: the posting form, the filter panel, the ad page's facts table, and the fields sent to the search index.

## 8. What staff can change without a developer

Add, rename, reorder or retire categories; add attributes and options; change required flags, filters, validation ranges, review mode, free limits and safety notices; manage brand and model lists; manage synonyms for search (`ADM-01`, `ADM-10`). Every change is written to the audit log.

**As built (K-1-19, K-1-20, 27 Nov 2026).** The editors cover places, categories, form fields, attributes and options; synonyms come with search (`ADM-10`).
- Some things are fixed once made, because ads, links and the search index refer to them: keys and slugs, a category's or place's parent, an attribute's type and dependency, and an option's value. A change to one of these needs a new row, plus a redirect where it is a web address.
- A new category starts hidden with its parent's rules, and can copy another category's fields.
- Once staff have edited the catalogue, the database is the source of truth, and the seed in `data/` is no longer re-imported over it.

**Validation engine (K-1-21, 27 Nov 2026).** One engine (`AttributeRules`) checks values for the API, the back office's preview and, later, posting and search filters.
- Stored forms of values: option values for choices; numbers as numbers; a number with several units as `{value, unit, base}`, with `base` in the first unit (land in perches, 1 acre = 160); dates as `Y-m-d`; map points as `{lat, lng}`.
- Numbers may be typed with any grouping ("1,50,000").
- `current_year` in a range is the year in the market's time zone.
- Hidden fields are ignored rather than refused.
- Not built yet from §5: the free-text "Other" log, and warnings such as mileage for the age.
