"""Posting rules and rule codes, policy pack v1 (backlog K-0-14).

Every moderation decision names one of these codes (08 BR7, FR-T2). Texts are
shown to the seller in their language: title, why, and how to fix.

Written by Claude. Sinhala and Tamil NOT reviewed by native speakers. Legal
basis taken from the blueprint's summaries (06 §9, research notes D §3.6);
the owner decided not to engage a lawyer for now (D6), so every legal point
below is unconfirmed.

decision  return  = the seller fixes the ad and resubmits (no retyping)
          remove  = the ad cannot be published; one appeal
          account = applies to an account or a message, not an ad
severity  minor   = no strike
          major   = one strike (see SANCTIONS)
          severe  = account suspended at once, pending a second staff member's review
detect    how the rule is usually found: manual, keyword (screening terms hold the ad for review),
          risk (risk rules engine, K-2-17), system (prevented by the product), report (user reports)
appealable whether the seller may appeal a decision under the rule (APPEALS); False only where
          another route applies, said in the rule's note
"""

GROUPS = {
    "P": ("Prohibited items", "තහනම් භාණ්ඩ", "தடைசெய்யப்பட்ட பொருட்கள்"),
    "G": ("Categories with extra checks", "අමතර පරීක්ෂා සහිත කාණ්ඩ", "கூடுதல் சோதனையுள்ள பிரிவுகள்"),
    "C": ("Ad content", "දැන්වීමේ අන්තර්ගතය", "விளம்பர உள்ளடக்கம்"),
    "D": ("Duplicates and spam", "අනුපිටපත් සහ ස්පෑම්", "நகல்களும் ஸ்பேமும்"),
    "F": ("Scams and fraud", "වංචා", "மோசடிகள்"),
    "A": ("Accounts and behaviour", "ගිණුම් සහ හැසිරීම", "கணக்குகளும் நடத்தையும்"),
    "L": ("Legal requests", "නීතිමය ඉල්ලීම්", "சட்டக் கோரிக்கைகள்"),
    "R": ("Reviews", "සමාලෝචන", "மதிப்புரைகள்"),
}

FIX_REMOVE = ("This ad cannot be published. Please do not post it again.",
              "මෙම දැන්වීම පළ කළ නොහැක. කරුණාකර එය නැවත පළ නොකරන්න.",
              "இந்த விளம்பரத்தை வெளியிட முடியாது. தயவுசெய்து மீண்டும் பதிவிட வேண்டாம்.")

R = []


def rule(code, decision, severity, title, why, fix=None, basis="", applies="all", detect="manual", note="", appealable=True):
    R.append(dict(code=code, group=code[0], decision=decision, severity=severity, title=title, why=why,
                  fix=fix or (FIX_REMOVE if decision == "remove" else None), basis=basis, applies=applies,
                  detect=detect, note=note, appealable=appealable))


# ---------------------------------------------------------------- P: prohibited items
rule("P01", "remove", "severe",
     ("Weapons and explosives", "ආයුධ සහ පුපුරණ ද්‍රව්‍ය", "ஆயுதங்களும் வெடிபொருட்களும்"),
     ("Firearms, air guns, imitation firearms, ammunition, explosives and their parts are not allowed.",
      "ගිනි අවි, වායු තුවක්කු, ව්‍යාජ ගිනි අවි, උණ්ඩ, පුපුරණ ද්‍රව්‍ය සහ ඒවායේ කොටස් දැන්වීමට ඉඩ නොදේ.",
      "துப்பாக்கிகள், காற்றுத் துப்பாக்கிகள், போலித் துப்பாக்கிகள், தோட்டாக்கள், வெடிபொருட்கள் மற்றும் அவற்றின் பாகங்கள் அனுமதிக்கப்படமாட்டாது."),
     basis="Firearms Ordinance No. 33 of 1916 (06 §9.1 #17) [O]. Air guns and imitations: Marketeka's choice [R].",
     detect="keyword")
rule("P02", "remove", "major",
     ("Tobacco and alcohol", "දුම්කොළ සහ මත්පැන්", "புகையிலையும் மதுபானமும்"),
     ("Cigarettes, cigars, beedi, chewing tobacco, e-cigarettes and vapes, and alcoholic drinks of any kind, including arrack and toddy, are not allowed.",
      "සිගරට්, සුරුට්ටු, බීඩි, හපන දුම්කොළ, ඉලෙක්ට්‍රොනික සිගරට් (vape) සහ අරක්කු, රා ඇතුළු ඕනෑම මත්පැනක් දැන්වීමට ඉඩ නොදේ.",
      "சிகரெட், சுருட்டு, பீடி, மெல்லும் புகையிலை, இலத்திரனியல் சிகரெட் (vape) மற்றும் சாராயம், கள் உட்பட எந்த மதுபானமும் அனுமதிக்கப்படமாட்டாது."),
     basis="NATA Act No. 27 of 2006 s.35: no tobacco or alcohol advertisements (06 §9.1 #15) [O]. E-cigarettes: Marketeka's choice [R].",
     detect="keyword")
rule("P03", "remove", "severe",
     ("Medicines and drugs", "ඖෂධ සහ මත්ද්‍රව්‍ය", "மருந்துகளும் போதைப்பொருட்களும்"),
     ("Medicines of any kind, Western or Ayurvedic, and drugs, including cannabis and products made from it, are not allowed.",
      "බටහිර හෝ ආයුර්වේද ඕනෑම වර්ගයක ඖෂධ, සහ ගංජා හා එයින් සාදන නිෂ්පාදන ඇතුළු මත්ද්‍රව්‍ය දැන්වීමට ඉඩ නොදේ.",
      "மேலைத்தேய அல்லது ஆயுர்வேத எந்த வகை மருந்துகளும், கஞ்சா மற்றும் அதிலிருந்து தயாரிக்கப்படும் பொருட்கள் உட்பட போதைப்பொருட்களும் அனுமதிக்கப்படமாட்டாது."),
     basis="NMRA Act No. 5 of 2015 (06 §9.1 #16) [O]; drugs: criminal law [B]. Blocking all medicines, including Ayurvedic, is Marketeka's choice [R].",
     detect="keyword", note="Severity: severe for drugs; staff may treat a first ad for an ordinary medicine as major.")
rule("P04", "remove", "severe",
     ("Wild animals and wildlife products", "වන සතුන් සහ වනජීවී නිෂ්පාදන", "காட்டு விலங்குகளும் வனவிலங்குப் பொருட்களும்"),
     ("Wild animals, native birds and reptiles taken from the wild (such as parakeets and star tortoises), and products such as ivory, tortoiseshell and coral are not allowed.",
      "වන සතුන්, වනයෙන් අල්ලාගත් දේශීය කුරුල්ලන් සහ උරගයින් (ගිරවුන්, තාරකා ඉබ්බන් වැනි), සහ ඇත් දළ, ඉබි කටු, කොරල් වැනි නිෂ්පාදන දැන්වීමට ඉඩ නොදේ.",
      "காட்டு விலங்குகள், காட்டிலிருந்து பிடிக்கப்பட்ட உள்நாட்டுப் பறவைகள் மற்றும் ஊர்வன (கிளிகள், நட்சத்திர ஆமைகள் போன்றவை), தந்தம், ஆமை ஓடு, பவளம் போன்ற பொருட்கள் அனுமதிக்கப்படமாட்டாது."),
     basis="Fauna and Flora Protection Ordinance (06 §9.1 #18) [NV]: which species are protected was not verified.",
     detect="keyword")
rule("P05", "remove", "severe",
     ("Stolen goods", "සොරකම් කළ භාණ්ඩ", "திருடப்பட்ட பொருட்கள்"),
     ("Items the seller does not own or has no right to sell, including stolen or found items, are not allowed.",
      "විකුණුම්කරුට අයිති නැති හෝ විකිණීමට අයිතියක් නැති භාණ්ඩ, සොරකම් කළ හෝ අහුලාගත් භාණ්ඩ ද ඇතුළුව, දැන්වීමට ඉඩ නොදේ.",
      "விற்பனையாளருக்குச் சொந்தமில்லாத அல்லது விற்க உரிமையில்லாத பொருட்கள், திருடப்பட்ட அல்லது கண்டெடுக்கப்பட்ட பொருட்கள் உட்பட, அனுமதிக்கப்படமாட்டாது."),
     basis="Criminal law [B]. Marketeka cannot verify ownership (05 §E); found through reports, the IMEI and chassis duplicate checks, and police requests.",
     detect="report")
rule("P06", "remove", "major",
     ("Fake branded goods", "ව්‍යාජ සන්නාම භාණ්ඩ", "போலி வர்த்தக நாமப் பொருட்கள்"),
     ("Fake or copied branded goods, including copies described as 'first copy', 'master copy' or 'replica', are not allowed.",
      "'first copy', 'master copy' හෝ 'replica' ලෙස හඳුන්වන පිටපත් ද ඇතුළුව ව්‍යාජ හෝ අනුකරණය කළ සන්නාම භාණ්ඩ දැන්වීමට ඉඩ නොදේ.",
      "'first copy', 'master copy' அல்லது 'replica' என விவரிக்கப்படும் நகல்கள் உட்பட, போலியான அல்லது நகல் செய்யப்பட்ட வர்த்தக நாமப் பொருட்கள் அனுமதிக்கப்படமாட்டாது."),
     basis="Misleading ads: CAA Gazette 2332/15 (06 §9.1 #12) [O]; trademark law [B].", detect="keyword")
rule("P07", "remove", "severe",
     ("Adult content and sexual services", "වැඩිහිටි අන්තර්ගතය සහ ලිංගික සේවා", "வயது வந்தோர் உள்ளடக்கமும் பாலியல் சேவைகளும்"),
     ("Sexual services, escort offers, 'massage' offers of a sexual nature, and pornography are not allowed.",
      "ලිංගික සේවා, සහකාරිය (escort) සේවා, ලිංගික ස්වභාවයේ 'සම්බාහන' දැන්වීම් සහ අසභ්‍ය ද්‍රව්‍ය දැන්වීමට ඉඩ නොදේ.",
      "பாலியல் சேவைகள், துணை (escort) சேவைகள், பாலியல் தன்மையுள்ள 'மசாஜ்' விளம்பரங்கள் மற்றும் ஆபாசப் பொருட்கள் அனுமதிக்கப்படமாட்டாது."),
     basis="Blocked list, 06 §9.2 [R]; obscene publications law [B].", detect="keyword")
rule("P08", "remove", "major",
     ("Loans, investments and money schemes", "ණය, ආයෝජන සහ මුදල් යෝජනා ක්‍රම", "கடன்கள், முதலீடுகள் மற்றும் பணத் திட்டங்கள்"),
     ("Loans, investment and savings offers, crypto trading, pyramid and network-marketing schemes, and 'earn money from home' offers are not allowed.",
      "ණය, ආයෝජන සහ ඉතුරුම් යෝජනා, ක්‍රිප්ටෝ වෙළඳාම, පිරමිඩ සහ ජාල අලෙවි යෝජනා ක්‍රම සහ 'නිවසේ සිට මුදල් උපයන්න' වැනි දැන්වීම්වලට ඉඩ නොදේ.",
      "கடன்கள், முதலீடு மற்றும் சேமிப்புத் திட்டங்கள், கிரிப்டோ வர்த்தகம், பிரமிட் மற்றும் வலையமைப்பு சந்தைப்படுத்தல் திட்டங்கள், 'வீட்டிலிருந்தே பணம் சம்பாதியுங்கள்' போன்ற விளம்பரங்கள் அனுமதிக்கப்படமாட்டாது."),
     basis="CBSL warnings on unlicensed lenders; pyramid schemes prohibited, Banking Act s.83C [B] (research notes D §3.6). "
           "Marketeka cannot check licences, so all are blocked at launch [R].",
     detect="keyword", note="A vehicle or property ad that says 'leasing available' is information about the item, not a loan offer: allowed.")
rule("P09", "remove", "major",
     ("Jobs and recruitment", "රැකියා සහ බඳවා ගැනීම්", "வேலைகளும் ஆட்சேர்ப்பும்"),
     ("Job vacancies and recruitment, including overseas jobs, are not allowed until Marketeka has a Jobs section.",
      "මාකටේකා වෙබ් අඩවියේ රැකියා අංශයක් ඇති වන තුරු, විදේශ රැකියා ඇතුළු රැකියා පුරප්පාඩු සහ බඳවා ගැනීම් දැන්වීමට ඉඩ නොදේ.",
      "மார்க்கெட்டேகா தளத்தில் வேலைவாய்ப்புப் பகுதி வரும் வரை, வெளிநாட்டு வேலைகள் உட்பட வேலை வெற்றிடங்களும் ஆட்சேர்ப்பும் அனுமதிக்கப்படமாட்டாது."),
     fix=("Job ads cannot be published yet. Please do not post them in other categories.",
          "රැකියා දැන්වීම් තවම පළ කළ නොහැක. කරුණාකර ඒවා වෙනත් කාණ්ඩවල පළ නොකරන්න.",
          "வேலை விளம்பரங்களை இன்னும் வெளியிட முடியாது. தயவுசெய்து அவற்றை வேறு பிரிவுகளில் பதிவிட வேண்டாம்."),
     basis="No Jobs category before R3 (07 §3, D10). Overseas jobs need SLBFE approval, SLBFE Act s.37A (06 §9.1 #14) [O].",
     detect="keyword")
rule("P10", "remove", "major",
     ("Documents, SIM cards and accounts", "ලේඛන, SIM කාඩ්පත් සහ ගිණුම්", "ஆவணங்கள், SIM அட்டைகள் மற்றும் கணக்குகள்"),
     ("Identity cards, passports, driving licences, SIM cards registered to someone else, bank accounts, and social media, email or game accounts are not allowed.",
      "හැඳුනුම්පත්, ගමන් බලපත්‍ර, රියදුරු බලපත්‍ර, වෙනත් අයෙකුගේ නමින් ලියාපදිංචි SIM කාඩ්පත්, බැංකු ගිණුම් සහ සමාජ මාධ්‍ය, ඊමේල් හෝ ක්‍රීඩා ගිණුම් දැන්වීමට ඉඩ නොදේ.",
      "அடையாள அட்டைகள், கடவுச்சீட்டுகள், சாரதி அனுமதிப்பத்திரங்கள், வேறொருவரின் பெயரில் பதிவு செய்யப்பட்ட SIM அட்டைகள், வங்கிக் கணக்குகள், சமூக ஊடக, மின்னஞ்சல் அல்லது விளையாட்டுக் கணக்குகள் அனுமதிக்கப்படமாட்டாது."),
     basis="Used for fraud and identity theft [R]; PDPA and Computer Crime Act (06 §9.1) [O]. Online accounts: Marketeka's choice [R].",
     detect="keyword")
rule("P11", "remove", "major",
     ("Fake documents and exam fraud", "ව්‍යාජ ලේඛන සහ විභාග වංචා", "போலி ஆவணங்களும் பரீட்சை மோசடியும்"),
     ("Fake or forged certificates, documents and receipts, and services that sit exams or write assignments for others, are not allowed.",
      "ව්‍යාජ සහතික, ලේඛන සහ රිසිට්පත්, සහ වෙනත් අය වෙනුවෙන් විභාගවලට පෙනී සිටින හෝ පැවරුම් ලියා දෙන සේවා දැන්වීමට ඉඩ නොදේ.",
      "போலியான சான்றிதழ்கள், ஆவணங்கள், பற்றுச்சீட்டுகள், மற்றவர்களுக்காகப் பரீட்சை எழுதும் அல்லது ஒப்படைகளை எழுதிக் கொடுக்கும் சேவைகள் அனுமதிக்கப்படமாட்டாது."),
     basis="Forgery: criminal law [B]. Assignment writing: Marketeka's choice [R].", detect="keyword",
     note="Past exam papers and model papers for revision are allowed (Education > Textbooks).")
rule("P12", "remove", "severe",
     ("Hacking and spying", "හැකින් සහ ඔත්තු බැලීම", "ஹேக்கிங்கும் உளவு பார்த்தலும்"),
     ("Hacking services, tools for stealing data or card details, phone and signal jammers, and hidden devices for secretly recording people are not allowed.",
      "හැකින් සේවා, දත්ත හෝ කාඩ්පත් තොරතුරු සොරකම් කරන මෙවලම්, දුරකථන සහ සංඥා ජෑමර්, සහ රහසිගතව පුද්ගලයින් පටිගත කරන සැඟවුණු උපකරණ දැන්වීමට ඉඩ නොදේ.",
      "ஹேக்கிங் சேவைகள், தரவு அல்லது அட்டைத் தகவல்களைத் திருடும் கருவிகள், தொலைபேசி மற்றும் சமிக்ஞை ஜாமர்கள், இரகசியமாக மனிதர்களைப் பதிவு செய்யும் மறைவான சாதனங்கள் அனுமதிக்கப்படமாட்டாது."),
     basis="Computer Crime Act No. 24 of 2007 (research notes D §3.5) [B]. Jammers and hidden cameras: Marketeka's choice [R].",
     detect="keyword", note="Ordinary CCTV cameras are allowed (Electronics > Cameras).")
rule("P13", "remove", "severe",
     ("Human body parts", "මිනිස් සිරුරේ කොටස්", "மனித உடல் பாகங்கள்"),
     ("Human organs, blood and other parts of the human body are not allowed.",
      "මිනිස් ඉන්ද්‍රියයන්, රුධිරය සහ මිනිස් සිරුරේ වෙනත් කොටස් දැන්වීමට ඉඩ නොදේ.",
      "மனித உறுப்புகள், இரத்தம் மற்றும் மனித உடலின் பிற பாகங்கள் அனுமதிக்கப்படமாட்டாது."),
     basis="Criminal and transplant law [B].", detect="keyword")
rule("P14", "remove", "major",
     ("Gambling", "සූදුව", "சூதாட்டம்"),
     ("Betting, gambling and casino services are not allowed.",
      "ඔට්ටු, සූදු සහ කැසිනෝ සේවා දැන්වීමට ඉඩ නොදේ.",
      "பந்தயம், சூதாட்டம் மற்றும் கசினோ சேவைகள் அனுமதிக்கப்படமாட்டாது."),
     basis="Marketeka's choice [R]; gambling law not researched [NV].", detect="keyword")
rule("P99", "remove", "major",
     ("Other illegal items", "වෙනත් නීති විරෝධී භාණ්ඩ", "பிற சட்டவிரோதப் பொருட்கள்"),
     ("Anything else that is illegal to sell or advertise in Sri Lanka is not allowed.",
      "ශ්‍රී ලංකාවේ විකිණීම හෝ දැන්වීම නීති විරෝධී වෙනත් ඕනෑම දෙයක් දැන්වීමට ඉඩ නොදේ.",
      "இலங்கையில் விற்பனை செய்வது அல்லது விளம்பரம் செய்வது சட்டவிரோதமான வேறு எதுவும் அனுமதிக்கப்படமாட்டாது."),
     basis="Catch-all. Staff record the specific reason in the internal note.")

# ---------------------------------------------------------------- G: categories with extra checks
rule("G01", "return", "minor",
     ("Animal ads: missing details", "සතුන්ගේ දැන්වීම්: තොරතුරු මදි", "விலங்கு விளம்பரங்கள்: விவரங்கள் போதாது"),
     ("Animal ads must show photos of the animal itself and give its age. Animals younger than 8 weeks may not be offered.",
      "සතුන්ගේ දැන්වීම්වල එම සතාගේම ඡායාරූප සහ වයස තිබිය යුතුය. සති 8 ට අඩු සතුන් විකිණීමට ඉදිරිපත් කළ නොහැක.",
      "விலங்கு விளம்பரங்களில் அந்த விலங்கின் சொந்தப் படங்களும் வயதும் இருக்க வேண்டும். 8 வாரங்களுக்குக் குறைவான விலங்குகளை விற்பனைக்கு வழங்க முடியாது."),
     fix=("Add your own photos of the animal and its age, then resubmit.",
          "සතාගේ ඔබේම ඡායාරූප සහ වයස එක් කර නැවත ඉදිරිපත් කරන්න.",
          "விலங்கின் உங்கள் சொந்தப் படங்களையும் வயதையும் சேர்த்து மீண்டும் சமர்ப்பிக்கவும்."),
     basis="Gated category, every ad reviewed by a person (07 §3). The 8-week minimum is a proposal [A].",
     applies=["animals.pets", "animals.farm"])
rule("G02", "return", "minor",
     ("Medical equipment: missing details", "වෛද්‍ය උපකරණ: තොරතුරු මදි", "மருத்துவ உபகரணங்கள்: விவரங்கள் போதாது"),
     ("Medical equipment ads must be for a device, not a medicine, and must give its brand and condition.",
      "වෛද්‍ය උපකරණ දැන්වීම් ඖෂධයක් සඳහා නොව උපකරණයක් සඳහා විය යුතු අතර එහි වෙළඳ නාමය සහ තත්ත්වය සඳහන් කළ යුතුය.",
      "மருத்துவ உபகரண விளம்பரங்கள் மருந்துக்கு அல்ல, ஒரு சாதனத்துக்கானதாக இருக்க வேண்டும்; அதன் வர்த்தக நாமமும் நிலையும் குறிப்பிடப்பட வேண்டும்."),
     fix=("Remove any medicine from the ad, add the brand and condition, then resubmit.",
          "දැන්වීමෙන් ඖෂධ ඉවත් කර, වෙළඳ නාමය සහ තත්ත්වය එක් කර නැවත ඉදිරිපත් කරන්න.",
          "விளம்பரத்திலிருந்து மருந்துகளை நீக்கி, வர்த்தக நாமத்தையும் நிலையையும் சேர்த்து மீண்டும் சமர்ப்பிக்கவும்."),
     basis="Gated category (06 §9.2, 07 §3). NMRA registration of devices [O]: what must be registered was not verified.",
     applies=["business.medical"])

# ---------------------------------------------------------------- C: ad content
rule("C01", "return", "minor",
     ("Wrong category", "වැරදි කාණ්ඩය", "தவறான பிரிவு"),
     ("The category or ad type (for sale, for rent, wanted) does not match the item.",
      "කාණ්ඩය හෝ දැන්වීම් වර්ගය (විකිණීමට, කුලියට, අවශ්‍යයි) භාණ්ඩයට නොගැළපේ.",
      "பிரிவு அல்லது விளம்பர வகை (விற்பனைக்கு, வாடகைக்கு, தேவை) பொருளுடன் பொருந்தவில்லை."),
     fix=("Choose the right category and ad type, then resubmit.",
          "නිවැරදි කාණ්ඩය සහ දැන්වීම් වර්ගය තෝරා නැවත ඉදිරිපත් කරන්න.",
          "சரியான பிரிவையும் விளம்பர வகையையும் தெரிவுசெய்து மீண்டும் சமர்ப்பிக்கவும்."),
     basis="Staff never move an ad themselves (BR6); the seller re-picks the category.")
rule("C02", "return", "minor",
     ("Title does not describe the item", "මාතෘකාව භාණ්ඩය විස්තර නොකරයි", "தலைப்பு பொருளை விவரிக்கவில்லை"),
     ("The title must name the item. Contact details, all capital letters, repeated words and rows of symbols are not allowed.",
      "මාතෘකාවේ භාණ්ඩයේ නම තිබිය යුතුය. සම්බන්ධතා තොරතුරු, සියල්ල කැපිටල් අකුරු, නැවත නැවත යෙදෙන වචන සහ සංකේත පේළිවලට ඉඩ නොදේ.",
      "தலைப்பில் பொருளின் பெயர் இருக்க வேண்டும். தொடர்பு விவரங்கள், முழுவதும் பெரிய எழுத்துகள், திரும்பத் திரும்ப வரும் சொற்கள், குறியீட்டு வரிசைகள் அனுமதிக்கப்படமாட்டாது."),
     fix=("Write a short title that says what the item is, for example 'Toyota Axio 2017', then resubmit.",
          "භාණ්ඩය කුමක්දැයි කියන කෙටි මාතෘකාවක් ලියා (උදා: 'Toyota Axio 2017') නැවත ඉදිරිපත් කරන්න.",
          "பொருள் என்ன என்பதைக் கூறும் சிறிய தலைப்பை எழுதி (உதா: 'Toyota Axio 2017') மீண்டும் சமர்ப்பிக்கவும்."),
     basis="Title rules, 07 §2.5.", detect="risk")
rule("C03", "return", "minor",
     ("Wrong or missing details", "වැරදි හෝ අඩුපාඩු තොරතුරු", "தவறான அல்லது விடுபட்ட விவரங்கள்"),
     ("The details are wrong, leave out important facts, or do not match the photos.",
      "තොරතුරු වැරදියි, වැදගත් කරුණු අතහැර ඇත, නැතහොත් ඡායාරූපවලට නොගැළපේ.",
      "விவரங்கள் தவறானவை, முக்கிய தகவல்கள் விடுபட்டுள்ளன, அல்லது படங்களுடன் பொருந்தவில்லை."),
     fix=("Correct the details so they match the item, then resubmit.",
          "තොරතුරු භාණ්ඩයට ගැළපෙන සේ නිවැරදි කර නැවත ඉදිරිපත් කරන්න.",
          "விவரங்களைப் பொருளுடன் பொருந்தும்படி திருத்தி மீண்டும் சமர்ப்பிக்கவும்."),
     basis="No misleading ads, CAA Gazette 2332/15 (06 §9.1 #12) [O].",
     note="The internal note and the highlighted field must say which detail is wrong (09 §6).")
rule("C04", "return", "minor",
     ("Photos", "ඡායාරූප", "படங்கள்"),
     ("Photos must show the actual item. Photos copied from other sites or ads, photos with contact details or other sites' logos, and unrelated photos are not allowed.",
      "ඡායාරූපවල සැබෑ භාණ්ඩය පෙන්විය යුතුය. වෙනත් වෙබ් අඩවි හෝ දැන්වීම්වලින් පිටපත් කළ ඡායාරූප, සම්බන්ධතා තොරතුරු හෝ වෙනත් වෙබ් අඩවිවල ලාංඡන සහිත ඡායාරූප සහ අදාළ නැති ඡායාරූපවලට ඉඩ නොදේ.",
      "படங்கள் உண்மையான பொருளைக் காட்ட வேண்டும். பிற தளங்கள் அல்லது விளம்பரங்களிலிருந்து நகலெடுத்த படங்கள், தொடர்பு விவரங்கள் அல்லது பிற தளங்களின் இலச்சினைகள் உள்ள படங்கள், தொடர்பில்லாத படங்கள் அனுமதிக்கப்படமாட்டாது."),
     fix=("Upload your own photos of the item, then resubmit.",
          "භාණ්ඩයේ ඔබේම ඡායාරූප උඩුගත කර නැවත ඉදිරිපත් කරන්න.",
          "பொருளின் உங்கள் சொந்தப் படங்களைப் பதிவேற்றி மீண்டும் சமர்ப்பிக்கவும்."),
     basis="07 §5; photo fingerprints find copies (LST-02, LST-09).", detect="risk",
     note="New items sold by a shop may use the maker's photo if the ad says so.")
rule("C05", "return", "minor",
     ("Price", "මිල", "விலை"),
     ("The price must be the real, full price: not Rs. 1, a deposit, a monthly instalment or a lease amount.",
      "මිල සැබෑ, සම්පූර්ණ මිල විය යුතුය: රු. 1, තැන්පතුවක්, මාසික වාරිකයක් හෝ ලීසිං මුදලක් නොවේ.",
      "விலை உண்மையான முழு விலையாக இருக்க வேண்டும்: ரூ. 1, வைப்புத்தொகை, மாதத் தவணை அல்லது லீசிங் தொகை அல்ல."),
     fix=("Enter the full price. You can mention instalments or a lease in the description.",
          "සම්පූර්ණ මිල ඇතුළත් කරන්න. වාරික හෝ ලීසිං ගැන විස්තරයේ සඳහන් කළ හැක.",
          "முழு விலையை உள்ளிடவும். தவணைகள் அல்லது லீசிங் பற்றி விளக்கத்தில் குறிப்பிடலாம்."),
     basis="Transparent prices, CAA Gazette 2332/15 (06 §9.1 #12) [O]; price sanity ranges (07 §5).", detect="risk")
rule("C06", "return", "minor",
     ("Contact details in the ad", "දැන්වීමේ සම්බන්ධතා තොරතුරු", "விளம்பரத்தில் தொடர்பு விவரங்கள்"),
     ("Phone numbers, email addresses and links are not allowed in the title, description or photos. Buyers contact you through your verified number and chat.",
      "මාතෘකාවේ, විස්තරයේ හෝ ඡායාරූපවල දුරකථන අංක, ඊමේල් ලිපින සහ සබැඳිවලට ඉඩ නොදේ. ගැනුම්කරුවන් ඔබ හා සම්බන්ධ වන්නේ ඔබේ තහවුරු කළ අංකය සහ චැට් හරහාය.",
      "தலைப்பு, விளக்கம் அல்லது படங்களில் தொலைபேசி இலக்கங்கள், மின்னஞ்சல் முகவரிகள், இணைப்புகள் அனுமதிக்கப்படமாட்டாது. வாங்குபவர்கள் உங்கள் உறுதிப்படுத்தப்பட்ட இலக்கம் மற்றும் அரட்டை மூலம் உங்களைத் தொடர்புகொள்வார்கள்."),
     fix=("Remove the contact details from the text and photos, then resubmit.",
          "පෙළෙන් සහ ඡායාරූපවලින් සම්බන්ධතා තොරතුරු ඉවත් කර නැවත ඉදිරිපත් කරන්න.",
          "உரையிலும் படங்களிலும் உள்ள தொடர்பு விவரங்களை நீக்கி மீண்டும் சமர்ப்பிக்கவும்."),
     basis="BR5 (verified numbers only); 07 §2.5 and §5.", detect="risk",
     note="Numbers and links typed in the text are removed automatically with a notice; this code is for numbers inside photos.")
rule("C07", "return", "minor",
     ("Several items in one ad", "එක් දැන්වීමක භාණ්ඩ කිහිපයක්", "ஒரே விளம்பரத்தில் பல பொருட்கள்"),
     ("Each ad must be for one item, or for one set sold together.",
      "සෑම දැන්වීමක්ම එක් භාණ්ඩයක් හෝ එකට විකුණන එක් කට්ටලයක් සඳහා විය යුතුය.",
      "ஒவ்வொரு விளம்பரமும் ஒரு பொருளுக்கு, அல்லது ஒன்றாக விற்கப்படும் ஒரு தொகுப்புக்கு மட்டுமே இருக்க வேண்டும்."),
     fix=("Post a separate ad for each item.",
          "සෑම භාණ්ඩයක් සඳහාම වෙනම දැන්වීමක් පළ කරන්න.",
          "ஒவ்வொரு பொருளுக்கும் தனித்தனி விளம்பரம் பதிவிடவும்."),
     basis="Keeps search filters honest [R].")
rule("C08", "return", "major",
     ("Abusive or excluding language", "අපහාසාත්මක හෝ බැහැර කරන භාෂාව", "இழிவான அல்லது ஒதுக்கும் மொழி"),
     ("Ads must not contain abusive language or turn people away because of race, ethnicity, religion or caste.",
      "දැන්වීම්වල අපහාසාත්මක භාෂාව හෝ ජාතිය, වාර්ගිකත්වය, ආගම හෝ කුලය නිසා පුද්ගලයින් බැහැර කිරීම අඩංගු නොවිය යුතුය.",
      "விளம்பரங்களில் இழிவான மொழியோ, இனம், இனத்துவம், மதம் அல்லது சாதி காரணமாக மக்களை ஒதுக்குவதோ இருக்கக்கூடாது."),
     fix=("Remove the abusive or excluding words, then resubmit.",
          "අපහාසාත්මක හෝ බැහැර කරන වචන ඉවත් කර නැවත ඉදිරිපත් කරන්න.",
          "இழிவான அல்லது ஒதுக்கும் சொற்களை நீக்கி மீண்டும் சமர்ப்பிக்கவும்."),
     basis="Marketeka's choice [R]; Online Safety Act 2024 (06 §9.1 #19) [O].",
     note="'Women only' or 'Men only' for a shared room is allowed (catalogue option 'Suitable for').")
rule("C09", "return", "minor",
     ("Wrong place", "වැරදි ස්ථානය", "தவறான இடம்"),
     ("The district or town is not where the item is.",
      "දිස්ත්‍රික්කය හෝ නගරය භාණ්ඩය ඇති ස්ථානය නොවේ.",
      "மாவட்டம் அல்லது நகரம் பொருள் இருக்கும் இடம் அல்ல."),
     fix=("Choose the place where a buyer can see the item, then resubmit.",
          "ගැනුම්කරුවෙකුට භාණ්ඩය බැලිය හැකි ස්ථානය තෝරා නැවත ඉදිරිපත් කරන්න.",
          "வாங்குபவர் பொருளைப் பார்க்கக்கூடிய இடத்தைத் தெரிவுசெய்து மீண்டும் சமர்ப்பிக்கவும்."),
     basis="Location search depends on it (06 §3).")
rule("C10", "return", "major",
     ("Seller type not stated correctly", "විකුණුම්කරුගේ වර්ගය නිවැරදිව සඳහන් කර නැත", "விற்பனையாளர் வகை சரியாகக் குறிப்பிடப்படவில்லை"),
     ("Dealers, shops and agents must not post as private sellers, and property agents must choose 'Agent'.",
      "වෙළෙන්දන්, සාප්පු සහ තැරැව්කරුවන් පෞද්ගලික විකුණුම්කරුවන් ලෙස පළ නොකළ යුතු අතර, දේපළ තැරැව්කරුවන් 'තැරැව්කරු' තෝරාගත යුතුය.",
      "வியாபாரிகள், கடைகள், தரகர்கள் தனிப்பட்ட விற்பனையாளர்களாகப் பதிவிடக்கூடாது; சொத்துத் தரகர்கள் 'தரகர்' என்பதைத் தெரிவுசெய்ய வேண்டும்."),
     fix=("Choose 'Agent' under 'Advertised by', or set your account to 'Trader', then resubmit.",
          "'දැන්වීම පළ කරන්නේ' යටතේ 'තැරැව්කරු' තෝරන්න, නැතහොත් ඔබේ ගිණුම 'වෙළෙන්දා' ලෙස සකසා නැවත ඉදිරිපත් කරන්න.",
          "'விளம்பரம் செய்பவர்' என்பதில் 'தரகர்' என்பதைத் தெரிவுசெய்யவும், அல்லது உங்கள் கணக்கை 'வியாபாரி' என அமைத்து மீண்டும் சமர்ப்பிக்கவும்."),
     basis="Accurate seller identity, CAA Gazette 2332/15 (06 §9.1 #12) [O]; complaints about agents posing as owners [C] (07 §4.2).")

# ---------------------------------------------------------------- D: duplicates and spam
rule("D01", "remove", "minor",
     ("Duplicate ad", "අනුපිටපත් දැන්වීම", "நகல் விளம்பரம்"),
     ("The same item is already advertised from your account.",
      "එම භාණ්ඩයම ඔබේ ගිණුමෙන් දැනටමත් දැන්වීම් කර ඇත.",
      "அதே பொருள் ஏற்கனவே உங்கள் கணக்கிலிருந்து விளம்பரப்படுத்தப்பட்டுள்ளது."),
     fix=("Edit or renew your existing ad instead of posting a new one.",
          "නව දැන්වීමක් පළ කරනවා වෙනුවට ඔබේ පවතින දැන්වීම සංස්කරණය කරන්න හෝ අලුත් කරන්න.",
          "புதிய விளம்பரம் பதிவிடுவதற்குப் பதிலாக உங்கள் தற்போதைய விளம்பரத்தைத் திருத்தவும் அல்லது புதுப்பிக்கவும்."),
     basis="BR4; same-account duplicate check (LST-09).", detect="risk",
     note="Minor the first time; repeated duplicates are D02.")
rule("D02", "remove", "major",
     ("Reposting to appear at the top", "ඉහළට පැමිණීමට නැවත පළ කිරීම", "மேலே வருவதற்காக மீண்டும் பதிவிடுதல்"),
     ("Deleting an ad and posting it again to appear at the top of the results is not allowed.",
      "ප්‍රතිඵලවල ඉහළට පැමිණීම සඳහා දැන්වීමක් මකා නැවත පළ කිරීමට ඉඩ නොදේ.",
      "முடிவுகளில் மேலே வருவதற்காக விளம்பரத்தை நீக்கி மீண்டும் பதிவிடுவது அனுமதிக்கப்படமாட்டாது."),
     fix=("Renew your ad from 'My ads' when it is close to expiry.",
          "කල් ඉකුත් වීමට ආසන්න වූ විට 'මගේ දැන්වීම්' වෙතින් ඔබේ දැන්වීම අලුත් කරන්න.",
          "காலாவதியாகும் நேரம் நெருங்கும்போது 'எனது விளம்பரங்கள்' பகுதியிலிருந்து உங்கள் விளம்பரத்தைப் புதுப்பிக்கவும்."),
     basis="Fairness to other sellers; boosts are the labelled way to the top (BR8).", detect="risk")
rule("D03", "remove", "major",
     ("Not an ad for an item or service", "භාණ්ඩයක් හෝ සේවාවක් සඳහා වූ දැන්වීමක් නොවේ", "பொருள் அல்லது சேவைக்கான விளம்பரம் அல்ல"),
     ("The post promotes something other than an item or service in this category, such as a website, a social media page or a general offer.",
      "මෙම පළ කිරීම මෙම කාණ්ඩයේ භාණ්ඩයක් හෝ සේවාවක් නොව, වෙබ් අඩවියක්, සමාජ මාධ්‍ය පිටුවක් හෝ සාමාන්‍ය ප්‍රවර්ධනයක් වැනි වෙනත් දෙයක් ප්‍රවර්ධනය කරයි.",
      "இந்தப் பதிவு இந்தப் பிரிவிலுள்ள பொருள் அல்லது சேவையை அல்லாமல், இணையதளம், சமூக ஊடகப் பக்கம் அல்லது பொதுவான சலுகை போன்ற வேறொன்றை விளம்பரப்படுத்துகிறது."),
     basis="Spam [R].", detect="risk")

# ---------------------------------------------------------------- F: scams and fraud
rule("F01", "remove", "severe",
     ("Suspected scam", "වංචාවක් ලෙස සැක කෙරේ", "மோசடி என சந்தேகிக்கப்படுகிறது"),
     ("The ad shows signs of a scam, such as a price far below the market, an item that does not exist, or details copied from another ad.",
      "දැන්වීමේ වංචාවක ලකුණු පෙනේ: උදාහරණයක් ලෙස වෙළඳපොළට වඩා බොහෝ අඩු මිලක්, නොපවතින භාණ්ඩයක්, හෝ වෙනත් දැන්වීමකින් පිටපත් කළ තොරතුරු.",
      "விளம்பரத்தில் மோசடியின் அறிகுறிகள் தெரிகின்றன: உதாரணமாக சந்தை விலையை விட மிகக் குறைந்த விலை, இல்லாத பொருள், அல்லது வேறொரு விளம்பரத்திலிருந்து நகலெடுத்த விவரங்கள்."),
     fix=("If you think this is a mistake, appeal and a second person will check.",
          "මෙය වැරැද්දක් යැයි ඔබ සිතන්නේ නම් අභියාචනයක් කරන්න; වෙනත් කෙනෙකු එය පරීක්ෂා කරනු ඇත.",
          "இது தவறு என நீங்கள் நினைத்தால் மேன்முறையீடு செய்யுங்கள்; வேறொருவர் அதைச் சரிபார்ப்பார்."),
     basis="Police warnings on advance-payment scams for phones and electronics (01 §5, Dec 2025) [O].", detect="risk")
rule("F02", "return", "major",
     ("Payment asked before viewing", "බැලීමට පෙර මුදල් ඉල්ලීම", "பார்ப்பதற்கு முன் பணம் கேட்டல்"),
     ("Asking for an advance, deposit or 'reservation' payment before the buyer has seen the item is not allowed. A rent advance paid when the agreement is signed is fine.",
      "ගැනුම්කරු භාණ්ඩය දැකීමට පෙර අත්තිකාරම්, තැන්පතු හෝ 'වෙන් කිරීමේ' මුදලක් ඉල්ලීමට ඉඩ නොදේ. ගිවිසුම අත්සන් කරන විට ගෙවන කුලී අත්තිකාරම ගැටලුවක් නොවේ.",
      "வாங்குபவர் பொருளைப் பார்ப்பதற்கு முன் முற்பணம், வைப்புத்தொகை அல்லது 'முன்பதிவு' பணம் கேட்பது அனுமதிக்கப்படமாட்டாது. ஒப்பந்தம் கைச்சாத்திடும்போது செலுத்தும் வாடகை முற்பணம் பிரச்சினையல்ல."),
     fix=("Remove the request for payment before viewing, then resubmit.",
          "බැලීමට පෙර මුදල් ඉල්ලීම ඉවත් කර නැවත ඉදිරිපත් කරන්න.",
          "பார்ப்பதற்கு முன் பணம் கேட்கும் பகுதியை நீக்கி மீண்டும் சமர்ப்பிக்கவும்."),
     basis="The most common local scam pattern (01 §5) [O].", detect="keyword")
rule("F03", "remove", "severe",
     ("Impersonation", "වෙනත් අයෙකු ලෙස පෙනී සිටීම", "ஆள்மாறாட்டம்"),
     ("Posing as another person or business, or using someone else's ad, photos or name, is not allowed.",
      "වෙනත් පුද්ගලයෙකු හෝ ව්‍යාපාරයක් ලෙස පෙනී සිටීම, හෝ වෙනත් අයෙකුගේ දැන්වීම, ඡායාරූප හෝ නම භාවිත කිරීමට ඉඩ නොදේ.",
      "வேறொருவர் அல்லது வேறொரு வணிகம் போல் நடிப்பதும், மற்றவரின் விளம்பரம், படங்கள் அல்லது பெயரைப் பயன்படுத்துவதும் அனுமதிக்கப்படமாட்டாது."),
     basis="SLCERT warning on people posing as online sellers (01 §5, Dec 2025) [O].", detect="report")
rule("F04", "account", "severe",
     ("Asking for codes or passwords", "කේත හෝ මුරපද ඉල්ලීම", "குறியீடுகள் அல்லது கடவுச்சொற்களைக் கேட்டல்"),
     ("Asking anyone for one-time codes, passwords or card details, or sending links to fake payment pages, is not allowed.",
      "ඕනෑම අයෙකුගෙන් එක් වරක් භාවිත කරන කේත (OTP), මුරපද හෝ කාඩ්පත් තොරතුරු ඉල්ලීම, හෝ ව්‍යාජ ගෙවීම් පිටුවලට සබැඳි යැවීමට ඉඩ නොදේ.",
      "யாரிடமும் ஒருமுறைக் குறியீடுகள் (OTP), கடவுச்சொற்கள் அல்லது அட்டை விவரங்களைக் கேட்பதும், போலிக் கட்டணப் பக்கங்களுக்கான இணைப்புகளை அனுப்புவதும் அனுமதிக்கப்படமாட்டாது."),
     basis="BR11; OTP harvesting and phishing (06 §11) [O].", detect="report")
rule("F05", "account", "severe",
     ("Fake payment proof", "ව්‍යාජ ගෙවීම් සාක්ෂි", "போலிக் கட்டணச் சான்று"),
     ("Sending fake or edited payment receipts or bank screenshots is not allowed.",
      "ව්‍යාජ හෝ සංස්කරණය කළ ගෙවීම් රිසිට්පත් හෝ බැංකු තිර රූ (screenshots) යැවීමට ඉඩ නොදේ.",
      "போலியான அல்லது திருத்தப்பட்ட கட்டணப் பற்றுச்சீட்டுகள் அல்லது வங்கித் திரைப்பிடிப்புகளை (screenshots) அனுப்புவது அனுமதிக்கப்படமாட்டாது."),
     basis="Police warning on AI-made or edited receipts, 11 Oct 2026 (01 §5) [O].", detect="report")

# ---------------------------------------------------------------- A: accounts and behaviour
rule("A01", "account", "major",
     ("Harassment", "හිරිහැර කිරීම", "துன்புறுத்தல்"),
     ("Threats, harassment and abusive messages to other users are not allowed.",
      "අනෙක් පරිශීලකයින්ට තර්ජන, හිරිහැර සහ අපහාසාත්මක පණිවිඩවලට ඉඩ නොදේ.",
      "பிற பயனர்களுக்கு அச்சுறுத்தல்கள், துன்புறுத்தல், இழிவான செய்திகள் அனுமதிக்கப்படமாட்டாது."),
     basis="Online Safety Act 2024 (06 §9.1 #19) [O].", detect="report", note="Threats of violence: treat as severe.")
rule("A02", "account", "severe",
     ("Under 18", "වයස 18 ට අඩු", "18 வயதுக்குக் கீழ்"),
     ("You must be 18 or older to use Marketeka.",
      "මාකටේකා භාවිත කිරීමට ඔබ වයස 18 හෝ ඊට වැඩි විය යුතුය.",
      "மார்க்கெட்டேகாவைப் பயன்படுத்த நீங்கள் 18 வயது அல்லது அதற்கு மேற்பட்டவராக இருக்க வேண்டும்."),
     basis="BR13; children's data is a special category under the PDPA (06 §9.1 #11) [O].", detect="report",
     note="Not a fraud finding: the account is closed and its data deleted under the retention rules, without a ban. Not appealed: the account closes.",
     appealable=False)
rule("A03", "account", "severe",
     ("Several accounts, or a new account after a ban", "ගිණුම් කිහිපයක්, හෝ තහනමකින් පසු නව ගිණුමක්", "பல கணக்குகள், அல்லது தடைக்குப் பின் புதிய கணக்கு"),
     ("Each person may have one account. Opening another account during a suspension or after a ban is not allowed.",
      "එක් පුද්ගලයෙකුට එක් ගිණුමක් පමණි. අත්හිටුවීමක් අතරතුර හෝ තහනමකින් පසු වෙනත් ගිණුමක් විවෘත කිරීමට ඉඩ නොදේ.",
      "ஒருவருக்கு ஒரு கணக்கு மட்டுமே. இடைநிறுத்தத்தின் போது அல்லது தடைக்குப் பின் வேறொரு கணக்கைத் திறப்பது அனுமதிக்கப்படமாட்டாது."),
     basis="BR1; banned numbers kept hashed (11 `users`, `sanctions`).", detect="risk")
rule("A04", "account", "major",
     ("Spam messages", "ස්පෑම් පණිවිඩ", "ஸ்பேம் செய்திகள்"),
     ("Sending the same message to many users, or advertising in chat, is not allowed.",
      "බොහෝ පරිශීලකයින්ට එකම පණිවිඩය යැවීම, හෝ චැට් හරහා දැන්වීම් කිරීමට ඉඩ නොදේ.",
      "பல பயனர்களுக்கு ஒரே செய்தியை அனுப்புவதும், அரட்டையில் விளம்பரம் செய்வதும் அனுமதிக்கப்படமாட்டாது."),
     basis="First-message limits for new accounts (MSG-07).", detect="risk")

# ---------------------------------------------------------------- R: reviews (K-5-09)
# A review that breaks one of these is hidden; the account is not sanctioned for it (minor) unless
# staff use an A or F code as well. Reviews are never edited by staff (BR6).
rule("R01", "account", "minor",
     ("Not about a real dealing", "සැබෑ ගනුදෙනුවක් ගැන නොවේ", "உண்மையான பரிவர்த்தனை பற்றியதல்ல"),
     ("A review must describe your own dealing with the seller about this ad. Reviews that are paid for, swapped, or written for someone else are not allowed.",
      "සමාලෝචනයක් මෙම දැන්වීම ගැන විකුණන්නා සමඟ ඔබේම ගනුදෙනුව විස්තර කළ යුතුය. මුදල් ගෙවා ලියවූ, හුවමාරු කරගත්, හෝ වෙනත් අයෙකු වෙනුවෙන් ලියූ සමාලෝචනවලට ඉඩ නොදේ.",
      "ஒரு மதிப்புரை இந்த விளம்பரம் குறித்து விற்பனையாளருடன் உங்கள் சொந்த பரிவர்த்தனையை விவரிக்க வேண்டும். பணம் பெற்று, பரிமாற்றம் செய்து, அல்லது வேறொருவருக்காக எழுதப்பட்ட மதிப்புரைகள் அனுமதிக்கப்படமாட்டாது."),
     basis="CAA direction on fake reviews (04; FEATURE-CATALOG TRS-06) [O].", detect="risk", appealable=False,
     note="Hides the review only. The reviewer may write to support; there is no appeal form for reviews [A].")
rule("R02", "account", "minor",
     ("Abuse or personal details", "අපහාස හෝ පුද්ගලික තොරතුරු", "அவதூறு அல்லது தனிப்பட்ட விவரங்கள்"),
     ("Insults, threats, and anyone's phone number, address or other personal details are not allowed in a review or a reply.",
      "සමාලෝචනයක හෝ පිළිතුරක අපහාස, තර්ජන, සහ කිසිවෙකුගේ දුරකථන අංකය, ලිපිනය හෝ වෙනත් පුද්ගලික තොරතුරු ඇතුළත් කිරීමට ඉඩ නොදේ.",
      "மதிப்புரையிலோ பதிலிலோ அவமதிப்புகள், அச்சுறுத்தல்கள், மற்றும் எவருடைய தொலைபேசி எண், முகவரி அல்லது பிற தனிப்பட்ட விவரங்களும் அனுமதிக்கப்படமாட்டாது."),
     basis="Personal data (PDPA No. 9 of 2022, 06 §9) [O]; Marketeka's choice for abuse [R].", detect="report", appealable=False,
     note="Hides the review or the seller's reply. No appeal form for reviews: the reviewer or seller may write to support [A].")
rule("R03", "account", "minor",
     ("Off topic or advertising", "මාතෘකාවට අදාළ නැති හෝ දැන්වීම්", "தலைப்புக்கு அப்பாற்பட்டது அல்லது விளம்பரம்"),
     ("A review is about the dealing, not about other sellers, other ads, politics, or advertising. Links are not allowed.",
      "සමාලෝචනයක් ගනුදෙනුව ගැනයි; වෙනත් විකුණන්නන්, වෙනත් දැන්වීම්, දේශපාලනය හෝ දැන්වීම් ගැන නොවේ. සබැඳිවලට ඉඩ නොදේ.",
      "மதிப்புரை பரிவர்த்தனை பற்றியது; பிற விற்பனையாளர்கள், பிற விளம்பரங்கள், அரசியல் அல்லது விளம்பரம் பற்றியதல்ல. இணைப்புகள் அனுமதிக்கப்படமாட்டாது."),
     basis="Marketeka's choice; no links in messages (BR11) [R].", detect="report", appealable=False,
     note="Hides the review or the reply. No appeal form for reviews: write to support [A].")
rule("R04", "account", "minor",
     ("Conflict of interest", "අවශ්‍යතා ගැටුම", "நலன் முரண்பாடு"),
     ("You may not review yourself, your own business or team, or a seller you are paid by or related to.",
      "ඔබට ඔබ ගැනම, ඔබේම ව්‍යාපාරය හෝ කණ්ඩායම ගැන, හෝ ඔබට ගෙවන හෝ ඔබට ඥාති විකුණන්නෙකු ගැන සමාලෝචනය කළ නොහැක.",
      "உங்களைப் பற்றியோ, உங்கள் சொந்த வணிகம் அல்லது குழுவைப் பற்றியோ, உங்களுக்குப் பணம் தரும் அல்லது உறவினரான விற்பனையாளரைப் பற்றியோ நீங்கள் மதிப்புரை எழுதக்கூடாது."),
     basis="CAA direction on fake reviews (04) [O]; BR12.", detect="system", appealable=False,
     note="A member of the seller's own team is refused by the product (K-5-09); staff use this for the rest. No appeal form for reviews: write to support [A].")

# ---------------------------------------------------------------- L: legal
rule("L01", "remove", "minor",
     ("Removed after a legal request", "නීතිමය ඉල්ලීමකින් පසු ඉවත් කරන ලදී", "சட்டக் கோரிக்கைக்குப் பின் நீக்கப்பட்டது"),
     ("The ad was removed after a request from a court, the police or another authority.",
      "අධිකරණයක්, පොලිසිය හෝ වෙනත් බලධාරියෙකුගේ ඉල්ලීමකින් පසු දැන්වීම ඉවත් කරන ලදී.",
      "நீதிமன்றம், பொலிஸ் அல்லது வேறொரு அதிகாரசபையின் கோரிக்கைக்குப் பின் விளம்பரம் நீக்கப்பட்டது."),
     fix=("Contact support if you have questions about this decision.",
          "මෙම තීරණය ගැන ප්‍රශ්න ඇත්නම් සහාය කණ්ඩායම අමතන්න.",
          "இந்த முடிவு பற்றிக் கேள்விகள் இருந்தால் உதவிக் குழுவைத் தொடர்புகொள்ளவும்."),
     basis="Legal request procedure (TRS-12); Online Safety Act 2024 (06 §9.1 #19) [O].",
     note="No appeal through the normal route; the request and the legal hold are logged (K-4-20).",
     appealable=False)
rule("L02", "remove", "minor",
     ("Someone else's rights", "වෙනත් අයෙකුගේ අයිතිවාසිකම්", "மற்றவரின் உரிமைகள்"),
     ("The ad was removed after a complaint that it uses someone else's photos, text or trademark without permission.",
      "අවසරයකින් තොරව වෙනත් අයෙකුගේ ඡායාරූප, පෙළ හෝ වෙළඳ ලකුණ භාවිත කරන බවට පැමිණිල්ලකින් පසු දැන්වීම ඉවත් කරන ලදී.",
      "அனுமதியின்றி மற்றவரின் படங்கள், உரை அல்லது வர்த்தகக் குறியைப் பயன்படுத்துவதாக முறைப்பாடு வந்ததால் விளம்பரம் நீக்கப்பட்டது."),
     fix=("Post again with your own photos and text.",
          "ඔබේම ඡායාරූප සහ පෙළ සමඟ නැවත පළ කරන්න.",
          "உங்கள் சொந்தப் படங்களுடனும் உரையுடனும் மீண்டும் பதிவிடவும்."),
     basis="Intellectual property law [B].", detect="report")

RULES = R

# ---------------------------------------------------------------- sanctions and appeals [R]
SANCTIONS = [
    ("minor", "No strike. The seller fixes the ad, or it stays removed."),
    ("major", "One strike, counted for 180 days."),
    ("severe", "Account suspended at once. A second staff member reviews within one working day: confirmed means a ban "
               "(phone numbers kept hashed for 5 years, 11 `sanctions`); not confirmed means the suspension is lifted and no strike is recorded."),
    ("3 strikes in 180 days", "No new ads for 7 days; existing ads stay live."),
    ("5 strikes in 180 days", "No new ads for 30 days, and all live ads paused."),
    ("6th strike", "Staff review for a ban."),
]
APPEALS = [
    "One appeal per decision, within 14 days of the decision.",
    "A different staff member decides; never the one who made the first decision.",
    "Target: a decision within 2 working days (staffed hours). The answer names a rule code, as every decision does.",
    "If the appeal succeeds, the ad is published (or restored) and any strike from that decision is removed.",
    "Codes L01 and A02 are not appealed this way: L01 follows the legal request procedure; A02 closes the account.",
]

PAGE_INTRO = [
    ("These rules say what can be posted on Marketeka and what happens when an ad breaks them.",
     "මාකටේකා හි පළ කළ හැක්කේ කුමක්ද සහ දැන්වීමක් මෙම නීති කඩ කළ විට කුමක් සිදු වේද යන්න මෙම නීතිවලින් කියැවේ.",
     "மார்க்கெட்டேகாவில் எதைப் பதிவிடலாம், ஒரு விளம்பரம் இந்த விதிகளை மீறினால் என்ன நடக்கும் என்பதை இந்த விதிகள் கூறுகின்றன."),
    ("Our staff never change your ad. They publish it, return it to you to fix, or remove it, and every decision names one of the rules below by its code.",
     "අපගේ කාර්ය මණ්ඩලය කිසිවිටෙක ඔබේ දැන්වීම වෙනස් නොකරයි. ඔවුන් එය පළ කරයි, නිවැරදි කිරීමට ඔබට ආපසු එවයි, නැතහොත් ඉවත් කරයි; සෑම තීරණයකම පහත නීතියක කේතය සඳහන් වේ.",
     "எங்கள் ஊழியர்கள் ஒருபோதும் உங்கள் விளம்பரத்தை மாற்றமாட்டார்கள். அவர்கள் அதை வெளியிடுவார்கள், திருத்துவதற்காக உங்களுக்குத் திருப்பி அனுப்புவார்கள், அல்லது நீக்குவார்கள்; ஒவ்வொரு முடிவிலும் கீழேயுள்ள விதிகளில் ஒன்றின் குறியீடு குறிப்பிடப்படும்."),
    ("If you disagree with a decision, you can appeal once within 14 days. A different person will review it.",
     "තීරණයකට ඔබ එකඟ නොවන්නේ නම්, දින 14 ක් ඇතුළත එක් වරක් අභියාචනයක් කළ හැක. වෙනත් කෙනෙකු එය සමාලෝචනය කරනු ඇත.",
     "ஒரு முடிவுடன் நீங்கள் உடன்படவில்லை என்றால், 14 நாட்களுக்குள் ஒருமுறை மேன்முறையீடு செய்யலாம். வேறொருவர் அதை மறுபரிசீலனை செய்வார்."),
]
