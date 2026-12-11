"""Canned replies for moderators, policy pack v1 (K-L-04).

A moderator who returns or removes an ad writes one sentence to the seller (BR7), which the seller
reads with the rule's title, reason and fix. These are ready sentences for the cases that come up
most, in English, Sinhala and Tamil: the moderator picks one and the seller reads it in their own
language, whatever language the moderator reads. The moderator can still change it.

`rule`: the rule code it is offered with, or None for any rule. Keys are lower-case and stable:
staff edit the wording in the back office, never the key.

Written by Claude. Sinhala and Tamil NOT reviewed by native speakers (K-4-06).
"""

REPLIES = {
    "c01_category": dict(
        rule="C01",
        text=("This item belongs in another category. Please choose the category that matches it, then send the ad again.",
              "මෙම භාණ්ඩය වෙනත් ප්‍රවර්ගයකට අයත් වේ. කරුණාකර එයට ගැළපෙන ප්‍රවර්ගය තෝරා, දැන්වීම නැවත යවන්න.",
              "இந்தப் பொருள் வேறொரு பிரிவைச் சேர்ந்தது. அதற்குப் பொருந்தும் பிரிவைத் தேர்ந்தெடுத்து, விளம்பரத்தை மீண்டும் அனுப்புங்கள்.")),
    "c02_title": dict(
        rule="C02",
        text=("Your title should say what the item is, such as its brand and model. Please leave out words like 'urgent' and the price.",
              "ඔබගේ මාතෘකාවෙන් භාණ්ඩය කුමක්දැයි, එහි වෙළඳ නාමය සහ මාදිලිය වැනි දේ, කිව යුතුය. කරුණාකර 'හදිසි' වැනි වචන සහ මිල ඉවත් කරන්න.",
              "உங்கள் தலைப்பு பொருள் என்ன என்பதை, அதன் வர்த்தக நாமம், மாதிரி போன்றவற்றுடன், சொல்ல வேண்டும். 'அவசரம்' போன்ற சொற்களையும் விலையையும் தவிர்க்கவும்.")),
    "c03_mismatch": dict(
        rule="C03",
        text=("Some details do not match the photos or the description, such as the year or the mileage. Please correct them.",
              "සමහර විස්තර ඡායාරූප හෝ විස්තරය සමඟ නොගැළපේ, උදාහරණයක් ලෙස වර්ෂය හෝ ධාවනය කළ දුර. කරුණාකර ඒවා නිවැරදි කරන්න.",
              "சில விவரங்கள் புகைப்படங்களுடனோ விளக்கத்துடனோ பொருந்தவில்லை, எடுத்துக்காட்டாக ஆண்டு அல்லது ஓடிய தூரம். அவற்றைச் சரிசெய்யுங்கள்.")),
    "c04_contact": dict(
        rule="C04",
        text=("One of your photos shows a phone number, a link or another site's name. Please replace it with a clean photo.",
              "ඔබගේ එක් ඡායාරූපයක දුරකථන අංකයක්, සබැඳියක් හෝ වෙනත් අඩවියක නමක් පෙනේ. කරුණාකර එය පිරිසිදු ඡායාරූපයකින් ප්‍රතිස්ථාපනය කරන්න.",
              "உங்கள் புகைப்படங்களில் ஒன்றில் தொலைபேசி எண், இணைப்பு அல்லது வேறொரு தளத்தின் பெயர் தெரிகிறது. அதற்குப் பதிலாகச் சுத்தமான புகைப்படத்தைப் பதிவேற்றுங்கள்.")),
    "c04_not_own": dict(
        rule="C04",
        text=("Your photos look copied from another advert or website. Please upload photos you took of the item yourself.",
              "ඔබගේ ඡායාරූප වෙනත් දැන්වීමකින් හෝ වෙබ් අඩවියකින් පිටපත් කළ ඒවා මෙන් පෙනේ. කරුණාකර ඔබම ගත් භාණ්ඩයේ ඡායාරූප උඩුගත කරන්න.",
              "உங்கள் புகைப்படங்கள் வேறொரு விளம்பரத்திலிருந்தோ இணையதளத்திலிருந்தோ நகலெடுக்கப்பட்டவை போலத் தெரிகின்றன. பொருளை நீங்களே எடுத்த புகைப்படங்களைப் பதிவேற்றுங்கள்.")),
    "c04_unrelated": dict(
        rule="C04",
        text=("One of your photos does not show the item you are selling. Please remove it.",
              "ඔබගේ එක් ඡායාරූපයක ඔබ විකුණන භාණ්ඩය නොපෙනේ. කරුණාකර එය ඉවත් කරන්න.",
              "உங்கள் புகைப்படங்களில் ஒன்று நீங்கள் விற்கும் பொருளைக் காட்டவில்லை. அதை நீக்குங்கள்.")),
    "c05_part": dict(
        rule="C05",
        text=("The price looks like a monthly payment or a down payment. Please enter the full price; you can mention a lease in the description.",
              "මිල මාසික ගෙවීමක් හෝ මූලික ගෙවීමක් මෙන් පෙනේ. කරුණාකර සම්පූර්ණ මිල ඇතුළත් කරන්න; ලීසිං ගැන විස්තරයේ සඳහන් කළ හැක.",
              "விலை மாதாந்தக் கட்டணம் அல்லது முற்பணம் போலத் தெரிகிறது. முழு விலையை உள்ளிடுங்கள்; லீசிங் பற்றி விளக்கத்தில் குறிப்பிடலாம்.")),
    "c05_placeholder": dict(
        rule="C05",
        text=("The price looks like a placeholder, such as Rs. 1. Please enter the real price.",
              "මිල රු. 1 වැනි ආදේශක මිලක් මෙන් පෙනේ. කරුණාකර සැබෑ මිල ඇතුළත් කරන්න.",
              "விலை ரூ. 1 போன்ற பெயரளவு விலை போலத் தெரிகிறது. உண்மையான விலையை உள்ளிடுங்கள்.")),
    "c06_text": dict(
        rule="C06",
        text=("Your description has a phone number, an email or a link. Please remove it: buyers reach you with the buttons on your ad.",
              "ඔබගේ විස්තරයේ දුරකථන අංකයක්, ඊමේල් ලිපිනයක් හෝ සබැඳියක් ඇත. කරුණාකර එය ඉවත් කරන්න: ගැනුම්කරුවන් ඔබව සම්බන්ධ කර ගන්නේ ඔබගේ දැන්වීමේ බොත්තම් මගිනි.",
              "உங்கள் விளக்கத்தில் தொலைபேசி எண், மின்னஞ்சல் அல்லது இணைப்பு உள்ளது. அதை நீக்குங்கள்: வாங்குபவர்கள் உங்கள் விளம்பரத்திலுள்ள பொத்தான்கள் மூலம் உங்களைத் தொடர்புகொள்வார்கள்.")),
    "c07_items": dict(
        rule="C07",
        text=("Your ad offers several items. Please post one ad for each item.",
              "ඔබගේ දැන්වීමේ භාණ්ඩ කිහිපයක් ඇත. කරුණාකර එක් එක් භාණ්ඩය සඳහා වෙනම දැන්වීමක් පළ කරන්න.",
              "உங்கள் விளம்பரத்தில் பல பொருட்கள் உள்ளன. ஒவ்வொரு பொருளுக்கும் தனித்தனி விளம்பரம் இடுங்கள்.")),
    "c09_place": dict(
        rule="C09",
        text=("Please choose the town where buyers can come and see the item.",
              "කරුණාකර ගැනුම්කරුවන්ට පැමිණ භාණ්ඩය බැලිය හැකි නගරය තෝරන්න.",
              "வாங்குபவர்கள் வந்து பொருளைப் பார்க்கக்கூடிய நகரத்தைத் தேர்ந்தெடுங்கள்.")),
    "c10_agent": dict(
        rule="C10",
        text=("Your ads look like those of a business or an agent. Please choose 'Agent' under 'Advertised by', or set your account to 'Trader'.",
              "ඔබගේ දැන්වීම් ව්‍යාපාරයක හෝ තැරැව්කරුවෙකුගේ දැන්වීම් මෙන් පෙනේ. කරුණාකර 'දැන්වීම පළ කරන්නේ' යටතේ 'තැරැව්කරු' තෝරන්න, නැතහොත් ඔබේ ගිණුම 'වෙළෙන්දා' ලෙස සකසන්න.",
              "உங்கள் விளம்பரங்கள் ஒரு வணிகத்தின் அல்லது தரகரின் விளம்பரங்கள் போலத் தெரிகின்றன. 'விளம்பரம் செய்பவர்' என்பதில் 'தரகர்' என்பதைத் தெரிவுசெய்யவும், அல்லது உங்கள் கணக்கை 'வியாபாரி' என அமைக்கவும்.")),
    "g01_age": dict(
        rule="G01",
        text=("Please add the animal's age, at least 8 weeks, and photos you took of it.",
              "කරුණාකර සතාගේ වයස (අවම වශයෙන් සති 8ක්) සහ ඔබ ගත් එහි ඡායාරූප එක් කරන්න.",
              "விலங்கின் வயதையும் (குறைந்தது 8 வாரங்கள்), நீங்கள் எடுத்த அதன் புகைப்படங்களையும் சேர்க்கவும்.")),
    "f02_advance": dict(
        rule="F02",
        text=("Your ad asks buyers to pay before they see the item. Please remove that request.",
              "ඔබගේ දැන්වීම ගැනුම්කරුවන්ගෙන් භාණ්ඩය දැකීමට පෙර ගෙවන ලෙස ඉල්ලයි. කරුණාකර එම ඉල්ලීම ඉවත් කරන්න.",
              "உங்கள் விளம்பரம், பொருளைப் பார்க்கும் முன் பணம் செலுத்துமாறு வாங்குபவர்களைக் கேட்கிறது. அந்தக் கோரிக்கையை நீக்குங்கள்.")),
    "d01_duplicate": dict(
        rule="D01",
        text=("You already have an ad for this item. Please change or renew that ad instead of posting a new one.",
              "ඔබට දැනටමත් මෙම භාණ්ඩය සඳහා දැන්වීමක් ඇත. කරුණාකර නව එකක් පළ කරනවා වෙනුවට එම දැන්වීම වෙනස් කරන්න හෝ අලුත් කරන්න.",
              "இந்தப் பொருளுக்கு ஏற்கனவே உங்களிடம் ஒரு விளம்பரம் உள்ளது. புதியதை இடுவதற்குப் பதிலாக அந்த விளம்பரத்தை மாற்றுங்கள் அல்லது புதுப்பியுங்கள்.")),
    "any_not_allowed": dict(
        rule=None,
        text=("This item may not be sold on Marketeka, under the rule named in this notice. Please do not post it again.",
              "මෙම දැනුම්දීමේ සඳහන් නීතිය යටතේ, මෙම භාණ්ඩය මාකටේකා හි විකිණිය නොහැක. කරුණාකර එය නැවත පළ නොකරන්න.",
              "இந்த அறிவிப்பில் குறிப்பிட்ட விதியின் கீழ், இந்தப் பொருளை மார்க்கெட்டேகாவில் விற்க முடியாது. அதை மீண்டும் இட வேண்டாம்.")),
    "any_unclear": dict(
        rule=None,
        text=("Please make the ad clearer, so that buyers know exactly what you are selling.",
              "ගැනුම්කරුවන්ට ඔබ විකුණන්නේ කුමක්දැයි හරියටම දැනගත හැකි වන පරිදි, කරුණාකර දැන්වීම වඩාත් පැහැදිලි කරන්න.",
              "நீங்கள் எதை விற்கிறீர்கள் என்பது வாங்குபவர்களுக்குச் சரியாகத் தெரியும்படி, விளம்பரத்தைத் தெளிவாக்குங்கள்.")),
}
