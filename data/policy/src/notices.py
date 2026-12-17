"""Safety notices, chat warnings and screening terms, policy pack v1 (K-0-14).

Safety notices: the short box on the ad page (09 §5.4) and the checklist on the
safety-centre page (BUY-07, K-4-10), under the notice's title. Keys are the ones the catalogue uses (data/catalogue,
categories.py) plus 'delivery', shown when an ad offers delivery (06 §10).

Chat warnings: the texts shown by MSG-04. The trigger words that decide WHEN they
show, and the phrases of their precision test, are in chat_terms.csv and
chat_phrases.csv (chat_lists.py), which native speakers change through the review
workbook (K-4-06).

Written by Claude. Sinhala and Tamil NOT reviewed by native speakers.
"""
from chat_lists import chat_terms, chat_test_phrases


NOTICES = {
    "vehicle": dict(
        title=("Buying a vehicle", "වාහනයක් මිලදී ගැනීම", "வாகனம் வாங்குதல்"),
        basis="Open-paper sales: Department of Motor Traffic warning; transfer within 14 days (06 §9.1 #22, notes D §3.6) [O].",
        short=("See the vehicle and the original registration book (CR) yourself, and check that the seller is the registered owner. Never pay an advance.",
               "වාහනය සහ මුල් ලියාපදිංචි සහතිකය (CR පොත) ඔබම බලා, විකුණුම්කරු ලියාපදිංචි අයිතිකරු දැයි පරීක්ෂා කරන්න. කිසිවිටෙක අත්තිකාරම් නොගෙවන්න.",
               "வாகனத்தையும் அசல் பதிவுச் சான்றிதழையும் (CR புத்தகம்) நீங்களே பார்த்து, விற்பனையாளர் பதிவு செய்யப்பட்ட உரிமையாளரா எனச் சரிபாருங்கள். ஒருபோதும் முற்பணம் செலுத்த வேண்டாம்."),
        checklist=[
            ("Meet the seller and see the vehicle in daylight before paying anything.",
             "කිසිවක් ගෙවීමට පෙර විකුණුම්කරු හමු වී දිවා කාලයේ වාහනය බලන්න.",
             "எதையும் செலுத்துவதற்கு முன் விற்பனையாளரைச் சந்தித்து பகலில் வாகனத்தைப் பாருங்கள்."),
            ("Check that the name in the registration book (CR) matches the seller's identity card.",
             "ලියාපදිංචි සහතිකයේ (CR) නම විකුණුම්කරුගේ හැඳුනුම්පතට ගැළපේදැයි පරීක්ෂා කරන්න.",
             "பதிவுச் சான்றிதழில் (CR) உள்ள பெயர் விற்பனையாளரின் அடையாள அட்டையுடன் பொருந்துகிறதா எனச் சரிபாருங்கள்."),
            ("Check the chassis and engine numbers on the vehicle against the CR.",
             "වාහනයේ චැසි සහ එන්ජින් අංක CR පොතේ ඇති අංකවලට ගැළපේදැයි පරීක්ෂා කරන්න.",
             "வாகனத்திலுள்ள சேசிஸ் மற்றும் இயந்திர இலக்கங்களை CR புத்தகத்துடன் ஒப்பிட்டுப் பாருங்கள்."),
            ("Do not buy on 'open papers'. The owner signs the transfer form, and the transfer must be registered with the Department of Motor Traffic within 14 days.",
             "'විවෘත ලිපි' (open papers) මත මිලදී නොගන්න. අයිතිකරු පැවරුම් පෝරමය අත්සන් කළ යුතු අතර, දින 14 ක් ඇතුළත මෝටර් රථ ප්‍රවාහන දෙපාර්තමේන්තුවේ පැවරුම ලියාපදිංචි කළ යුතුය.",
             "'திறந்த ஆவணங்களில்' (open papers) வாங்க வேண்டாம். உரிமையாளர் மாற்றப் படிவத்தில் கையொப்பமிட வேண்டும்; 14 நாட்களுக்குள் மோட்டார் போக்குவரத்துத் திணைக்களத்தில் உரிமை மாற்றம் பதிவு செய்யப்பட வேண்டும்."),
            ("If there is a lease, the leasing company must release the vehicle before the transfer.",
             "ලීසිං එකක් ඇත්නම්, පැවරීමට පෙර ලීසිං සමාගම වාහනය නිදහස් කළ යුතුය.",
             "லீசிங் இருந்தால், உரிமை மாற்றத்துக்கு முன் லீசிங் நிறுவனம் வாகனத்தை விடுவிக்க வேண்டும்."),
            ("Ask a mechanic you trust to inspect the vehicle.",
             "ඔබ විශ්වාස කරන කාර්මිකයෙකු ලවා වාහනය පරීක්ෂා කරවා ගන්න.",
             "நீங்கள் நம்பும் ஒரு மெக்கானிக்கைக் கொண்டு வாகனத்தைப் பரிசோதியுங்கள்."),
        ]),
    "property_sale": dict(
        title=("Buying land or a house", "ඉඩමක් හෝ නිවසක් මිලදී ගැනීම", "நிலம் அல்லது வீடு வாங்குதல்"),
        basis="Land sales need a notarial deed; restrictions on sale to foreigners (06 §9.1 #20, #21) [O].",
        short=("Visit the property and have a lawyer check the deeds before you pay. Never pay an advance to 'hold' a property.",
               "මුදල් ගෙවීමට පෙර දේපළ බලා, නීතිඥයකු ලවා ඔප්පු පරීක්ෂා කරවා ගන්න. දේපළක් 'වෙන් කර තැබීමට' කිසිවිටෙක අත්තිකාරම් නොගෙවන්න.",
               "பணம் செலுத்துவதற்கு முன் சொத்தைப் பார்வையிட்டு, சட்டத்தரணி மூலம் உறுதிகளைச் சரிபாருங்கள். ஒரு சொத்தை 'ஒதுக்கி வைக்க' ஒருபோதும் முற்பணம் செலுத்த வேண்டாம்."),
        checklist=[
            ("Visit the land or house and meet the owner in person.",
             "ඉඩම හෝ නිවස බලා අයිතිකරු පෞද්ගලිකව හමු වන්න.",
             "காணி அல்லது வீட்டைப் பார்வையிட்டு உரிமையாளரை நேரில் சந்தியுங்கள்."),
            ("Have a lawyer check the deeds, the survey plan and the land registry extracts before paying anything.",
             "කිසිවක් ගෙවීමට පෙර නීතිඥයකු ලවා ඔප්පු, මිනුම් පිඹුර සහ ඉඩම් ලේඛනයේ උපුටා ගැනීම් පරීක්ෂා කරවා ගන්න.",
             "எதையும் செலுத்துவதற்கு முன் சட்டத்தரணி மூலம் உறுதிகள், நில அளவைப் படம், காணிப் பதிவகப் பிரதிகளைச் சரிபாருங்கள்."),
            ("A sale is complete only when a deed is signed before a notary and registered.",
             "නොතාරිස්වරයෙකු ඉදිරියේ ඔප්පුවක් අත්සන් කර ලියාපදිංචි කළ විට පමණක් විකිණීම සම්පූර්ණ වේ.",
             "நொத்தாரிசு முன்னிலையில் உறுதி கைச்சாத்திடப்பட்டு பதிவு செய்யப்பட்ட பின்னரே விற்பனை முழுமையடையும்."),
            ("Pay any advance only under a written agreement prepared by a lawyer.",
             "ඕනෑම අත්තිකාරමක් ගෙවන්න නීතිඥයකු සකස් කළ ලිඛිත ගිවිසුමක් යටතේ පමණි.",
             "எந்த முற்பணத்தையும் சட்டத்தரணி தயாரித்த எழுத்துமூல ஒப்பந்தத்தின் கீழ் மட்டுமே செலுத்துங்கள்."),
            ("Buyers who are not Sri Lankan citizens: the law restricts buying land; ask a lawyer first.",
             "ශ්‍රී ලාංකික පුරවැසියන් නොවන ගැනුම්කරුවන්: ඉඩම් මිලදී ගැනීම නීතියෙන් සීමා කර ඇත; පළමුව නීතිඥයකුගෙන් විමසන්න.",
             "இலங்கைப் பிரசைகள் அல்லாத வாங்குபவர்கள்: காணி வாங்குவதைச் சட்டம் கட்டுப்படுத்துகிறது; முதலில் சட்டத்தரணியிடம் கேளுங்கள்."),
        ]),
    "rental": dict(
        title=("Renting a place", "ස්ථානයක් කුලියට ගැනීම", "இடம் வாடகைக்கு எடுத்தல்"),
        basis="Complaints about misleading rental ads [C]; advance-payment scams (01 §5) [O].",
        short=("Visit the place before paying any advance or key money, and get a written agreement and a receipt.",
               "කිසියම් අත්තිකාරමක් හෝ යතුරු මුදලක් ගෙවීමට පෙර ස්ථානය බලා, ලිඛිත ගිවිසුමක් සහ රිසිට්පතක් ලබා ගන්න.",
               "எந்த முற்பணம் அல்லது சாவிப் பணம் செலுத்துவதற்கு முன் அந்த இடத்தைப் பார்வையிட்டு, எழுத்துமூல ஒப்பந்தமும் பற்றுச்சீட்டும் பெறுங்கள்."),
        checklist=[
            ("See the house, room or vehicle yourself. Do not pay for something you have only seen in photos.",
             "නිවස, කාමරය හෝ වාහනය ඔබම බලන්න. ඡායාරූපවලින් පමණක් දුටු දෙයකට මුදල් නොගෙවන්න.",
             "வீடு, அறை அல்லது வாகனத்தை நீங்களே பாருங்கள். படங்களில் மட்டும் பார்த்த ஒன்றுக்குப் பணம் செலுத்த வேண்டாம்."),
            ("Meet the owner or the agent in person and check who owns the place.",
             "අයිතිකරු හෝ තැරැව්කරු පෞද්ගලිකව හමු වී ස්ථානයේ අයිතිකරු කවුදැයි පරීක්ෂා කරන්න.",
             "உரிமையாளரையோ தரகரையோ நேரில் சந்தித்து அந்த இடம் யாருக்குச் சொந்தம் எனச் சரிபாருங்கள்."),
            ("Pay the advance only when you sign a written agreement, and get a receipt.",
             "අත්තිකාරම ගෙවන්න ලිඛිත ගිවිසුමක් අත්සන් කරන විට පමණි; රිසිට්පතක් ලබා ගන්න.",
             "எழுத்துமூல ஒப்பந்தம் கைச்சாத்திடும்போது மட்டுமே முற்பணம் செலுத்துங்கள்; பற்றுச்சீட்டு பெறுங்கள்."),
            ("Agree in writing how and when the advance will be returned.",
             "අත්තිකාරම ආපසු දෙන්නේ කෙසේද සහ කවදාද යන්න ලිඛිතව එකඟ වන්න.",
             "முற்பணம் எப்படி, எப்போது திருப்பித் தரப்படும் என்பதை எழுத்துமூலம் ஒப்புக்கொள்ளுங்கள்."),
        ]),
    "electronics": dict(
        title=("Phones and electronics", "දුරකථන සහ ඉලෙක්ට්‍රොනික උපකරණ", "தொலைபேசிகளும் மின்னணுப் பொருட்களும்"),
        basis="Police warning on 'reservation' advances for cheap phones and electronics, 31 Dec 2025; fake receipts, 11 Oct 2026 (01 §5) [O].",
        short=("Meet in a public place, test the item and pay only when you have it. Never pay a 'reservation' advance.",
               "පොදු ස්ථානයක හමු වී, භාණ්ඩය පරීක්ෂා කර, එය ඔබ අතට ලැබුණු පසු පමණක් ගෙවන්න. කිසිවිටෙක 'වෙන් කිරීමේ' අත්තිකාරම් නොගෙවන්න.",
               "பொது இடத்தில் சந்தித்து, பொருளைச் சோதித்து, அது உங்கள் கையில் கிடைத்த பின்னரே பணம் செலுத்துங்கள். ஒருபோதும் 'முன்பதிவு' முற்பணம் செலுத்த வேண்டாம்."),
        checklist=[
            ("Meet in a busy public place, in daylight if you can.",
             "හැකි නම් දිවා කාලයේ, ජනාකීර්ණ පොදු ස්ථානයක හමු වන්න.",
             "முடிந்தால் பகலில், மக்கள் நடமாட்டமுள்ள பொது இடத்தில் சந்தியுங்கள்."),
            ("Test the item before paying. For a phone, dial *#06# and check that the IMEI matches the box.",
             "ගෙවීමට පෙර භාණ්ඩය පරීක්ෂා කරන්න. දුරකථනයක් නම් *#06# ඩයල් කර IMEI අංකය පෙට්ටියේ අංකයට ගැළපේදැයි බලන්න.",
             "பணம் செலுத்துவதற்கு முன் பொருளைச் சோதியுங்கள். தொலைபேசி என்றால் *#06# அழுத்தி IMEI இலக்கம் பெட்டியிலுள்ளதுடன் பொருந்துகிறதா எனப் பாருங்கள்."),
            ("Never pay an advance to 'reserve' a cheap phone or laptop. This is the most common scam.",
             "අඩු මිලට ඇති දුරකථනයක් හෝ ලැප්ටොප් එකක් 'වෙන් කිරීමට' කිසිවිටෙක අත්තිකාරම් නොගෙවන්න. මෙය බහුලවම සිදුවන වංචාවයි.",
             "மலிவான தொலைபேசி அல்லது மடிக்கணினியை 'முன்பதிவு' செய்ய ஒருபோதும் முற்பணம் செலுத்த வேண்டாம். இதுவே மிகப் பொதுவான மோசடி."),
            ("Sellers: check that the money is in your own account before you hand over the item. Payment screenshots can be fake.",
             "විකුණුම්කරුවන්: භාණ්ඩය භාර දීමට පෙර මුදල් ඔබේම ගිණුමට ලැබී ඇත්දැයි පරීක්ෂා කරන්න. ගෙවීම් තිර රූ ව්‍යාජ විය හැක.",
             "விற்பனையாளர்கள்: பொருளைக் கொடுப்பதற்கு முன் பணம் உங்கள் சொந்தக் கணக்கில் வந்துவிட்டதா எனச் சரிபாருங்கள். கட்டணத் திரைப்பிடிப்புகள் போலியாக இருக்கலாம்."),
            ("Ask for the original bill or the warranty card.",
             "මුල් බිල්පත හෝ වගකීම් කාඩ්පත ඉල්ලන්න.",
             "அசல் பில் அல்லது உத்தரவாத அட்டையைக் கேளுங்கள்."),
        ]),
    "construction": dict(
        title=("Building materials", "ගොඩනැගිලි ද්‍රව්‍ය", "கட்டுமானப் பொருட்கள்"),
        basis="Police warning on cement and roofing-sheet scams paid to a third person's account, 17 Aug 2026 (01 §5) [O].",
        short=("Pay only the business that delivers, and only after delivery. Never pay into a third person's account.",
               "ගෙවන්න භාණ්ඩ ලබා දෙන ව්‍යාපාරයට පමණක්, ලබා දීමෙන් පසුව පමණි. කිසිවිටෙක තුන්වන පුද්ගලයෙකුගේ ගිණුමකට ගෙවන්න එපා.",
               "பொருளை விநியோகிக்கும் வணிகத்துக்கு மட்டும், விநியோகத்துக்குப் பின்னர் மட்டுமே பணம் செலுத்துங்கள். ஒருபோதும் மூன்றாம் நபரின் கணக்கில் செலுத்த வேண்டாம்."),
        checklist=[
            ("Buy from a hardware shop or dealer you can visit.",
             "ඔබට ගොස් බැලිය හැකි හාඩ්වෙයාර් එකකින් හෝ වෙළෙන්දෙකුගෙන් මිලදී ගන්න.",
             "நீங்கள் நேரில் செல்லக்கூடிய வன்பொருள் கடை அல்லது வியாபாரியிடம் வாங்குங்கள்."),
            ("If the 'seller' sends a different dealer to deliver, pay that dealer directly, never the seller's account.",
             "'විකුණුම්කරු' වෙනත් වෙළෙන්දෙකු ලවා භාණ්ඩ එවන්නේ නම්, එම වෙළෙන්දාටම කෙලින්ම ගෙවන්න; කිසිවිටෙක විකුණුම්කරුගේ ගිණුමට නොවේ.",
             "'விற்பனையாளர்' வேறொரு வியாபாரியை அனுப்பி விநியோகித்தால், அந்த வியாபாரிக்கே நேரடியாகச் செலுத்துங்கள்; ஒருபோதும் விற்பனையாளரின் கணக்கில் அல்ல."),
            ("Do not pay in advance for cement, roofing sheets or other materials offered far below the usual price.",
             "සාමාන්‍ය මිලට වඩා බොහෝ අඩුවෙන් ඉදිරිපත් කරන සිමෙන්ති, වහල තහඩු හෝ වෙනත් ද්‍රව්‍ය සඳහා කල්තියා ගෙවන්න එපා.",
             "வழக்கமான விலையை விட மிகக் குறைவாக வழங்கப்படும் சீமெந்து, கூரைத் தகடுகள் அல்லது பிற பொருட்களுக்கு முன்கூட்டியே பணம் செலுத்த வேண்டாம்."),
            ("Get a bill from the business that delivers.",
             "භාණ්ඩ ලබා දෙන ව්‍යාපාරයෙන් බිල්පතක් ලබා ගන්න.",
             "விநியோகிக்கும் வணிகத்திடமிருந்து பில் பெறுங்கள்."),
        ]),
    "pets": dict(
        title=("Pets and animals", "සුරතල් සතුන්", "செல்லப் பிராணிகள்"),
        basis="Advance payments for animals shipped from far away are a known pattern [R]; gated category (07 §3).",
        short=("See the animal and where it is kept before paying. Never pay in advance for delivery or transport.",
               "ගෙවීමට පෙර සතා සහ එය රැක බලා ගන්නා ස්ථානය බලන්න. ප්‍රවාහනය සඳහා කිසිවිටෙක කල්තියා ගෙවන්න එපා.",
               "பணம் செலுத்துவதற்கு முன் விலங்கையும் அது வளர்க்கப்படும் இடத்தையும் பாருங்கள். போக்குவரத்துக்காக ஒருபோதும் முன்கூட்டியே பணம் செலுத்த வேண்டாம்."),
        checklist=[
            ("Visit and see the animal yourself. For a puppy or kitten, ask to see its mother.",
             "ගොස් සතා ඔබම බලන්න. බලු පැටියෙකු හෝ පූස් පැටියෙකු නම්, එහි මව බැලීමට ඉල්ලන්න.",
             "நேரில் சென்று விலங்கைப் பாருங்கள். நாய்க்குட்டி அல்லது பூனைக்குட்டி என்றால், அதன் தாயைப் பார்க்கக் கேளுங்கள்."),
            ("Ask for the vaccination record.",
             "එන්නත් වාර්තාව ඉල්ලන්න.",
             "தடுப்பூசிப் பதிவைக் கேளுங்கள்."),
            ("Never pay in advance for transport, a cage or 'insurance' for an animal you have not seen.",
             "ඔබ නොදුටු සතෙකු සඳහා ප්‍රවාහනය, කූඩුව හෝ 'රක්ෂණය' සඳහා කිසිවිටෙක කල්තියා ගෙවන්න එපා.",
             "நீங்கள் பார்க்காத விலங்குக்கான போக்குவரத்து, கூண்டு அல்லது 'காப்புறுதி'க்கு ஒருபோதும் முன்கூட்டியே பணம் செலுத்த வேண்டாம்."),
        ]),
    "services": dict(
        title=("Hiring a service", "සේවාවක් ලබා ගැනීම", "சேவையைப் பெறுதல்"),
        basis="Advance payments for work that is never done are the common pattern in service ads [A]; 07 §3 (Services needs reviews "
              "and business checks). Added with the Services category (K-5-18).",
        short=("Agree the work and the price in writing before it starts. Never pay the full amount before the work is done.",
               "වැඩ ආරම්භ කිරීමට පෙර කළ යුතු වැඩ සහ මිල ලිඛිතව එකඟ වන්න. වැඩ අවසන් වීමට පෙර සම්පූර්ණ මුදල කිසිවිටෙක නොගෙවන්න.",
               "வேலை தொடங்குவதற்கு முன் வேலையையும் விலையையும் எழுத்தில் ஒப்புக்கொள்ளுங்கள். வேலை முடிவதற்கு முன் முழுத் தொகையையும் ஒருபோதும் செலுத்த வேண்டாம்."),
        checklist=[
            ("Ask for the price in writing, with what it covers and when the work will be finished.",
             "මිල, එයට ඇතුළත් දේ සහ වැඩ අවසන් වන දිනය ලිඛිතව ඉල්ලන්න.",
             "விலை, அதில் அடங்குபவை மற்றும் வேலை முடியும் நாள் ஆகியவற்றை எழுத்தில் கேளுங்கள்."),
            ("Ask to see earlier work, or speak to an earlier customer.",
             "කලින් කළ වැඩ බැලීමට ඉල්ලන්න, නැතහොත් කලින් සේවය ලැබූ කෙනෙකු සමඟ කතා කරන්න.",
             "முன்பு செய்த வேலைகளைப் பார்க்கக் கேளுங்கள், அல்லது முந்தைய வாடிக்கையாளருடன் பேசுங்கள்."),
            ("Pay in parts as the work is done. Never pay an advance to someone you have not met.",
             "වැඩ කෙරෙන ප්‍රමාණයට කොටස් වශයෙන් ගෙවන්න. ඔබ හමු නොවූ කෙනෙකුට කිසිවිටෙක අත්තිකාරම් නොගෙවන්න.",
             "வேலை நடைபெறும் அளவுக்கு ஏற்பப் பகுதி பகுதியாகச் செலுத்துங்கள். நீங்கள் சந்திக்காத ஒருவருக்கு ஒருபோதும் முற்பணம் செலுத்த வேண்டாம்."),
            ("'Registered business' on an ad is the advertiser's own statement. Ask to see the certificate.",
             "දැන්වීමක ඇති 'ලියාපදිංචි ව්‍යාපාරයකි' යන්න දැන්වීම්කරුගේම ප්‍රකාශයකි. සහතිකය බැලීමට ඉල්ලන්න.",
             "விளம்பரத்தில் உள்ள 'பதிவு செய்யப்பட்ட வணிகம்' என்பது விளம்பரதாரரின் சொந்தக் கூற்று. சான்றிதழைப் பார்க்கக் கேளுங்கள்."),
            ("Get a bill or a receipt for every payment.",
             "සෑම ගෙවීමකටම බිල්පතක් හෝ රිසිට්පතක් ලබා ගන්න.",
             "ஒவ்வொரு கட்டணத்துக்கும் பில் அல்லது பற்றுச்சீட்டைப் பெறுங்கள்."),
        ]),
    "general": dict(
        title=("Buying and selling safely", "ආරක්ෂිතව මිලදී ගැනීම සහ විකිණීම", "பாதுகாப்பாக வாங்குதலும் விற்றலும்"),
        basis="General advice; BR11 (Marketeka never asks for codes or sends payment links).",
        short=("Meet in a public place, check the item, and pay only when you have it. Never pay in advance.",
               "පොදු ස්ථානයක හමු වී, භාණ්ඩය පරීක්ෂා කර, එය ඔබ අතට ලැබුණු පසු පමණක් ගෙවන්න. කිසිවිටෙක කල්තියා ගෙවන්න එපා.",
               "பொது இடத்தில் சந்தித்து, பொருளைச் சரிபார்த்து, அது கையில் கிடைத்த பின்னரே பணம் செலுத்துங்கள். ஒருபோதும் முன்கூட்டியே பணம் செலுத்த வேண்டாம்."),
        checklist=[
            ("Meet in a busy public place.",
             "ජනාකීර්ණ පොදු ස්ථානයක හමු වන්න.",
             "மக்கள் நடமாட்டமுள்ள பொது இடத்தில் சந்தியுங்கள்."),
            ("Check the item before paying.",
             "ගෙවීමට පෙර භාණ්ඩය පරීක්ෂා කරන්න.",
             "பணம் செலுத்துவதற்கு முன் பொருளைச் சரிபாருங்கள்."),
            ("Never pay an advance to someone you have not met.",
             "ඔබ හමු නොවූ කෙනෙකුට කිසිවිටෙක අත්තිකාරම් නොගෙවන්න.",
             "நீங்கள் சந்திக்காத ஒருவருக்கு ஒருபோதும் முற்பணம் செலுத்த வேண்டாம்."),
            ("Marketeka never asks for your one-time code or password, and never sends payment links.",
             "මාකටේකා කිසිවිටෙක ඔබේ එක් වරක් භාවිත කරන කේතය (OTP) හෝ මුරපදය ඉල්ලන්නේ නැත; ගෙවීම් සබැඳි යවන්නේ ද නැත.",
             "மார்க்கெட்டேகா ஒருபோதும் உங்கள் ஒருமுறைக் குறியீட்டையோ (OTP) கடவுச்சொல்லையோ கேட்காது; கட்டண இணைப்புகளையும் அனுப்பாது."),
        ]),
    "delivery": dict(
        title=("Delivery", "බෙදා හැරීම", "விநியோகம்"),
        basis="Shown when an ad offers delivery (06 §10).",
        short=("If the item is delivered, pay only when you receive it and have checked it.",
               "භාණ්ඩය ගෙනැවිත් දෙන්නේ නම්, එය ලැබී පරීක්ෂා කළ පසු පමණක් ගෙවන්න.",
               "பொருள் விநியோகிக்கப்பட்டால், அதைப் பெற்றுச் சரிபார்த்த பின்னரே பணம் செலுத்துங்கள்."),
        checklist=[
            ("Prefer cash on delivery through a known courier.",
             "දන්නා කුරියර් සේවාවක් හරහා භාණ්ඩය ලැබෙන විට ගෙවීම (cash on delivery) තෝරා ගන්න.",
             "தெரிந்த கூரியர் சேவை மூலம் பொருள் கிடைக்கும்போது பணம் செலுத்துவதை (cash on delivery) தெரிவுசெய்யுங்கள்."),
            ("Open and check the parcel before paying, where the courier allows it.",
             "කුරියර් සේවාව ඉඩ දෙන්නේ නම්, ගෙවීමට පෙර පාර්සලය විවෘත කර පරීක්ෂා කරන්න.",
             "கூரியர் அனுமதித்தால், பணம் செலுத்துவதற்கு முன் பொதியைத் திறந்து சரிபாருங்கள்."),
            ("Never pay the full price in advance to a seller you have not met.",
             "ඔබ හමු නොවූ විකුණුම්කරුවෙකුට කිසිවිටෙක සම්පූර්ණ මිල කල්තියා නොගෙවන්න.",
             "நீங்கள் சந்திக்காத விற்பனையாளருக்கு ஒருபோதும் முழு விலையையும் முன்கூட்டியே செலுத்த வேண்டாம்."),
        ]),
}

# Chat warnings (MSG-04, K-4-05). Each is shown under the message that set it off, to `shown_to`:
#   both       everyone in the conversation (first_contact: at its top, not under a message)
#   buyer      the conversation's buyer, whoever wrote the message (the one who would pay)
#   seller     the conversation's seller, whoever wrote it (the one who would hand over the item)
#   recipient  the other side of whoever wrote it
# `detect`: first (the start of a conversation), link (a web address, found by the API's
# ContactDetails), or terms (`terms`, matched as screening terms are: en and latn as whole words,
# si and ta from the start of a word, so write them as stems that every ending begins with:
# "අත්තිකාරම" finds අත්තිකාරම් and අත්තිකාරමක්).
# The terms and the test phrases below are a first draft by Claude [A]: K-4-06 replaces them with
# lists written by native speakers.
CHAT_WARNINGS = {
    "first_contact": dict(
        shown_to="both", detect="first", terms=None,
        when="At the top of every new conversation.",
        text=("Stay safe: meet in person, check the item, and pay only when you have it. Marketeka never asks for codes and never sends payment links.",
              "ආරක්ෂිතව සිටින්න: පෞද්ගලිකව හමු වී, භාණ්ඩය පරීක්ෂා කර, එය ලැබුණු පසු පමණක් ගෙවන්න. මාකටේකා කිසිවිටෙක කේත ඉල්ලන්නේ හෝ ගෙවීම් සබැඳි යවන්නේ නැත.",
              "பாதுகாப்பாக இருங்கள்: நேரில் சந்தித்து, பொருளைச் சரிபார்த்து, அது கிடைத்த பின்னரே பணம் செலுத்துங்கள். மார்க்கெட்டேகா ஒருபோதும் குறியீடுகளைக் கேட்காது, கட்டண இணைப்புகளையும் அனுப்பாது.")),
    "advance_payment": dict(
        shown_to="buyer", detect="terms",
        false_positives="'advance level' (A/L books); a rent advance in a property ad is normal, and the warning still fits: see the place first.",
        when="When a message mentions an advance, deposit, booking or reservation payment.",
        text=("Careful: being asked to pay an advance or a 'reservation' before you have seen the item is the most common scam. Do not pay until you have seen it.",
              "අවධානයෙන්: භාණ්ඩය දැකීමට පෙර අත්තිකාරම් හෝ 'වෙන් කිරීමේ' මුදලක් ගෙවන්නැයි ඉල්ලීම බහුලවම සිදුවන වංචාවයි. එය දකින තුරු ගෙවන්න එපා.",
              "கவனம்: பொருளைப் பார்ப்பதற்கு முன் முற்பணம் அல்லது 'முன்பதிவு' பணம் செலுத்தச் சொல்வதே மிகப் பொதுவான மோசடி. பார்க்கும் வரை பணம் செலுத்த வேண்டாம்.")),
    "receipt_image": dict(
        shown_to="seller", detect="terms",
        false_positives="'screenshot' of anything else; 'ගෙව්වා' (paid) about other payments. Images come with R2 and will set it off too.",
        when="Shown to the seller when a message mentions a receipt, slip, screenshot or transfer (and, from R2, when the buyer sends an image).",
        text=("Payment screenshots and receipts can be fake. Check your own bank account or app before you hand over the item.",
              "ගෙවීම් තිර රූ සහ රිසිට්පත් ව්‍යාජ විය හැක. භාණ්ඩය භාර දීමට පෙර ඔබේම බැංකු ගිණුම හෝ ඇප් එක පරීක්ෂා කරන්න.",
              "கட்டணத் திரைப்பிடிப்புகளும் பற்றுச்சீட்டுகளும் போலியாக இருக்கலாம். பொருளைக் கொடுப்பதற்கு முன் உங்கள் சொந்த வங்கிக் கணக்கையோ செயலியையோ சரிபாருங்கள்.")),
    "link": dict(
        shown_to="recipient", detect="link", terms=None,
        when="When a message contains a link (shown as plain text, not clickable).",
        text=("This message contains a link. Marketeka never sends links in chat. Do not enter codes, passwords or card details on a page someone sent you.",
              "මෙම පණිවිඩයේ සබැඳියක් ඇත. මාකටේකා කිසිවිටෙක චැට් හරහා සබැඳි යවන්නේ නැත. කෙනෙකු එවූ පිටුවක කේත, මුරපද හෝ කාඩ්පත් තොරතුරු ඇතුළත් නොකරන්න.",
              "இந்தச் செய்தியில் ஒரு இணைப்பு உள்ளது. மார்க்கெட்டேகா ஒருபோதும் அரட்டையில் இணைப்புகளை அனுப்பாது. ஒருவர் அனுப்பிய பக்கத்தில் குறியீடுகள், கடவுச்சொற்கள் அல்லது அட்டை விவரங்களை உள்ளிட வேண்டாம்.")),
    "code_request": dict(
        shown_to="recipient", detect="terms",
        false_positives="'wifi password' when a router is sold; 'அஞ்சல் குறியீடு' (postal code). Not 'கோட்' (code): it would catch கோட்டை (Kotte).",
        when="When a message asks for a code, OTP, PIN or password.",
        text=("Never share your one-time code (OTP), PIN or password with anyone. Marketeka staff will never ask for it.",
              "ඔබේ එක් වරක් භාවිත කරන කේතය (OTP), PIN අංකය හෝ මුරපදය කිසිවෙකු සමඟ බෙදා නොගන්න. මාකටේකා කාර්ය මණ්ඩලය කිසිවිටෙක එය ඉල්ලන්නේ නැත.",
              "உங்கள் ஒருமுறைக் குறியீடு (OTP), PIN அல்லது கடவுச்சொல்லை யாருடனும் பகிர வேண்டாம். மார்க்கெட்டேகா ஊழியர்கள் ஒருபோதும் அதைக் கேட்கமாட்டார்கள்.")),
}

# The trigger words of the warnings found by words, and the precision test's phrases, are in
# chat_terms.csv and chat_phrases.csv (chat_lists.py): native speakers change them through the
# review workbook, and review.py writes their changes back (K-4-06).
for _key, _terms in chat_terms().items():
    CHAT_WARNINGS[_key]["terms"] = _terms
CHAT_TEST_PHRASES = chat_test_phrases()

# Screening terms: a match HOLDS the ad for a person to review. Never reject automatically:
# every list below has ordinary uses (see 'false_positives').
SCREENING = {
    "P01": dict(
        en=["gun", "pistol", "revolver", "rifle", "shotgun", "air gun", "air rifle", "ammunition", "bullets", "explosive", "detonator", "dynamite"],
        si=["තුවක්කුව", "තුවක්කු", "පිස්තෝලය", "රයිෆලය", "උණ්ඩ", "පතොරම්", "ඩයිනමයිට්"],
        ta=["துப்பாக்கி", "கைத்துப்பாக்கி", "தோட்டா", "வெடிமருந்து", "டைனமைட்"],
        latn=["thuwakku", "thuvakku"],
        false_positives="glue gun, spray gun, nail gun, massage gun, toy gun; Royal Enfield 'Bullet' (a motorbike model in the catalogue)."),
    "P02": dict(
        en=["cigarette", "cigarettes", "cigar", "beedi", "vape", "e-cigarette", "shisha", "arrack", "toddy", "beer", "whisky", "whiskey",
            "vodka", "brandy", "liquor", "kasippu"],
        si=["සිගරට්", "සුරුට්ටු", "බීඩි", "දුම්කොළ", "අරක්කු", "බියර්", "විස්කි", "මත්පැන්", "කසිප්පු"],
        ta=["சிகரெட்", "சுருட்டு", "பீடி", "புகையிலை", "சாராயம்", "பியர்", "விஸ்கி", "மதுபானம்", "கசிப்பு"],
        latn=["arakku", "kasippu"],
        false_positives="beer mug, wine glasses, bar fridge, cigar-shaped items; 'rā' (toddy) is too short to screen in Sinhala text and is left out."),
    "P03": dict(
        en=["prescription", "tablets", "capsules", "tramadol", "diazepam", "codeine", "steroids", "viagra", "ganja", "cannabis", "kush",
            "weed", "heroin", "cocaine", "mdma"],
        si=["ගංජා", "හෙරොයින්", "ඖෂධ", "පෙති"],
        ta=["கஞ்சா", "ஹெரோயின்", "மாத்திரை"],
        latn=["ganja", "babul"],
        false_positives="'tablets' means Android tablets in Mobiles & Tablets: screen this word only outside that category. Sinhala 'පෙති' also means slices. "
                        "'weed' in garden tools (weed cutter)."),
    "P04": dict(
        en=["ivory", "tusk", "star tortoise", "tortoise", "turtle", "tortoiseshell", "coral", "pangolin", "loris", "parakeet", "parrot chick"],
        si=["ඇත් දළ", "ඉබ්බා", "ඉබි කටු", "කැස්බෑවා", "කොරල්", "ගිරවා", "කබැල්ලෑවා", "උණහපුළුවා"],
        ta=["தந்தம்", "ஆமை", "பவளம்", "கிளி", "எறும்புத்தின்னி", "தேவாங்கு"],
        latn=["girawa", "ibba"],
        false_positives="'coral' colour; Turtle Wax car polish; tortoise-shaped ornaments; budgerigars and lovebirds (bred pets) are allowed."),
    "P06": dict(
        en=["first copy", "master copy", "replica", "7a quality", "aaa copy", "copy watch", "copy shoes"],
        si=["කොපි"], ta=["நகல்"], latn=["copy eka"],
        false_positives="photocopy machines; 'replica' model cars and toys sold as models."),
    "P07": dict(
        en=["escort", "sexy massage", "happy ending", "body to body"],
        si=["ලිංගික"], ta=["பாலியல்"], latn=[],
        false_positives="Ford Escort (car model); 'massage chair' and 'massage gun' are allowed."),
    "P08": dict(
        en=["instant loan", "loan without guarantor", "daily profit", "guaranteed returns", "bitcoin", "crypto", "forex", "network marketing",
            "pyramid", "earn money from home", "investment plan"],
        si=["ණය", "ආයෝජන", "ක්‍රිප්ටෝ"], ta=["கடன்", "முதலீடு", "கிரிப்டோ"], latn=["naya"],
        false_positives="'leasing available', 'loan facilities' in vehicle and property ads describe the item: allowed. Sinhala 'ණය' appears in those too."),
    "P09": dict(
        en=["vacancy", "vacancies", "hiring", "recruitment", "foreign job", "job in dubai", "job in korea", "salary", "apply now"],
        si=["රැකියා", "පුරප්පාඩු", "වැටුප"], ta=["வேலைவாய்ப்பு", "வெற்றிடம்", "சம்பளம்"], latn=["rakiya"],
        false_positives="'paint job'; 'salary' in a description of instalments."),
    "P10": dict(
        en=["nic for sale", "passport for sale", "driving licence for sale", "facebook account", "facebook page", "tiktok account",
            "instagram account", "youtube channel", "gmail account", "bank account for sale"],
        si=["හැඳුනුම්පත", "ගමන් බලපත්‍රය"], ta=["அடையாள அட்டை", "கடவுச்சீட்டு"], latn=[],
        false_positives="NIC covers and passport holders (accessories)."),
    "P11": dict(
        en=["fake certificate", "certificate for sale", "assignment writing", "thesis writing", "exam proxy"],
        si=["ව්‍යාජ සහතික"], ta=["போலிச் சான்றிதழ்"], latn=[],
        false_positives="past papers and model papers are allowed."),
    "P12": dict(
        en=["hacking", "hack", "skimmer", "jammer", "spy camera", "hidden camera", "pen camera", "whatsapp hack"],
        si=["හැක්"], ta=["ஹேக்"], latn=[],
        false_positives="'hack saw' (hacksaw); ordinary CCTV cameras."),
    "P13": dict(
        en=["kidney", "organ for sale", "blood for sale"],
        si=["වකුගඩුව"], ta=["சிறுநீரகம்"], latn=[],
        false_positives="blood pressure monitors; 'organ' (musical instrument)."),
    "P14": dict(
        en=["betting", "casino", "sports betting", "bet now"],
        si=["ඔට්ටු"], ta=["பந்தயம்"], latn=[],
        false_positives="'Alphabet', 'betta' (fish): match whole words only."),
    "F02": dict(
        en=["advance to reserve", "pay advance", "reservation fee", "booking fee", "send advance"],
        si=["අත්තිකාරම්", "වෙන් කිරීමට"], ta=["முற்பணம்", "முன்பதிவு"], latn=["advance eka", "advance ekak"],
        false_positives="'6 months advance' on rentals is the normal rent advance (allowed): screen rentals for 'to reserve' or 'before viewing' wording only."),
}
