# Usability test of posting (K-2-24): the kit

For whoever runs the sessions. Everything needed is here: who to invite, what to say in each language, what to time and write down, and when the result counts as a pass.

**Why:** the MVP is accepted only when a new user posts a car ad with 6 photos in under 3 minutes on their own phone, in English, Sinhala or Tamil (`08` §15, criteria 1 and 2; gate G2 in `15` §5). Tests in code cannot show that; people can. The sessions also cover what `09` §7 asks to test with users: chat warnings, the filter sheet, and whether Sinhala and Tamil text fits on a small screen.

**Before you start:** the sessions need the staging site with sign-in codes really sent by SMS or email (K-1-03 to K-1-05). The words in Sinhala and Tamil below are a first draft [A]: have a native speaker read them before the first session.

## 1. Who to invite

- **15 people: 5 who prefer Sinhala, 5 who prefer Tamil, 5 who prefer English.** Five per language finds most of the problems that language has; more finds few new ones [A].
- **On their own phone.** Note the model. Most should be ordinary Android phones, not new flagships; one or two iPhones are fine.
- **On mobile data, not Wi-Fi**, as in the acceptance criterion.
- **A mix:** ages from about 20 to 60+, women and men, at least one person outside Colombo per language (for Tamil, from the North or the East if possible).
- **Not:** people who work in software or on this project, their families, or anyone who has seen the site.
- **A thank-you** for 30 minutes: a phone reload or a voucher [A: about Rs. 1,500; the owner decides].

## 2. What to prepare

- A staging account for nobody yet: each person signs up with their own number or email, as a real seller would. Delete the test accounts after the study (Privacy, section 7).
- **Six photos of a vehicle.** Best: the person takes them during the session, of their own vehicle or one parked nearby. Otherwise, ask them before the day to have six car photos on their phone. Do not send them links by SMS or chat to download photos (BR11).
- A stopwatch (a second phone), this sheet printed once per person (section 6), and a pen.
- For task 3: a staging conversation in which a "buyer" has written "Please send an advance of Rs. 5,000 to keep the car" in the person's language. Prepare one per language in advance.
- Recording is optional. If you record the screen, ask first (section 3) and never record their face or sign-in code.
- The day before, run the small-screen check on staging (`npm run perf:fit` in `apps/web`, see `apps/web/AGENTS.md`). Every page must fit a 360 px screen in all three languages, so the sessions find what the check cannot: words people do not understand, and steps that confuse them.

## 3. Consent, read aloud before anything else

> **English:** "We are testing a new website, not you. There are no wrong answers: if something is hard, that is the website's fault and it helps us to see it. Please say what you are thinking as you go. You can stop at any time. We will write notes [and record the screen, not your face]. Your name and number stay with us, the test ad and your account are deleted after the study, and notes are kept without your name. Is that all right?"
>
> **සිංහල:** "අපි පරීක්ෂා කරන්නේ අලුත් වෙබ් අඩවියක්, ඔබව නොවේ. වැරදි පිළිතුරු නැහැ: යමක් අමාරු නම් එය වෙබ් අඩවියේ වරදක්, එය දැකීම අපට උදව්වක්. කරන අතරේ ඔබ හිතන දේ කියන්න. ඕනෑම වෙලාවක නතර කරන්න පුළුවන්. අපි සටහන් ලියනවා [සහ තිරය පටිගත කරනවා, ඔබේ මුහුණ නොවේ]. ඔබේ නම සහ අංකය අප ළඟ පමණයි; අධ්‍යයනයෙන් පසු පරීක්ෂණ දැන්වීම සහ ගිණුම මකා දමනවා; සටහන් තබාගන්නේ ඔබේ නම නැතිවයි. ඔබට කමක් නැද්ද?"
>
> **தமிழ்:** "நாங்கள் சோதிப்பது ஒரு புதிய இணையதளத்தை, உங்களை அல்ல. தவறான பதில்கள் இல்லை: ஏதாவது கடினமாக இருந்தால் அது இணையதளத்தின் தவறு, அதைப் பார்ப்பது எங்களுக்கு உதவும். செய்யும்போது நீங்கள் நினைப்பதைச் சொல்லுங்கள். எந்த நேரத்திலும் நிறுத்தலாம். நாங்கள் குறிப்புகள் எழுதுவோம் [திரையைப் பதிவு செய்வோம், உங்கள் முகத்தை அல்ல]. உங்கள் பெயரும் எண்ணும் எங்களிடம் மட்டுமே இருக்கும்; ஆய்வுக்குப் பிறகு சோதனை விளம்பரமும் கணக்கும் நீக்கப்படும்; குறிப்புகள் உங்கள் பெயர் இல்லாமல் வைக்கப்படும். இது உங்களுக்குச் சரியா?"

## 4. The session (about 30 minutes)

Speak in the person's language and open the site in it (`/si`, `/ta` or `/en`). After giving a task, **do not help**: if they ask, say "What would you try?" Help only after 2 minutes stuck on the same thing, and mark it on the sheet.

| Part | Time | What to say | What to note |
|---|---|---|---|
| Warm-up | 3 min | "Have you sold anything online before? Where? How did it go?" | Their experience, in a line |
| **Task 1: post a car ad** | up to 10 min | See below | Time, the step where they slowed, errors, help |
| Task 2: change the price | 3 min | "A buyer says the price is high. Make it Rs. 50,000 less." | Did they find My ads? Time |
| Task 3: the chat warning | 4 min | Open the prepared conversation. "A buyer wrote to you. What do you think of this message? What would you do?" | Did they see the warning without being shown? Did they understand it? Their words |
| Task 4: filters | 4 min | "Now you want to rent a house in Kandy, up to Rs. 60,000 a month. Find some." | Did they find the filters? Anything confusing? |
| Questions | 5 min | See below | Their words |

**Task 1, word for word.** Start the stopwatch when they tap the address bar; stop it when the page says the ad was sent for review.

> **English:** "Imagine you want to sell this car. Please put an ad for it on this website, with six photos. Use any price and details you like."
>
> **සිංහල:** "ඔබට මේ වාහනය විකුණන්න ඕනෑ කියලා හිතන්න. කරුණාකර මේ වෙබ් අඩවියේ ඡායාරූප හයක් සමඟ ඒ සඳහා දැන්වීමක් දාන්න. ඕනෑම මිලක් සහ විස්තර දාන්න පුළුවන්."
>
> **தமிழ்:** "இந்த வாகனத்தை விற்க விரும்புகிறீர்கள் என்று நினைத்துக் கொள்ளுங்கள். இந்த இணையதளத்தில் ஆறு புகைப்படங்களுடன் அதற்கு ஒரு விளம்பரம் போடுங்கள். எந்த விலையும் விவரங்களும் போடலாம்."

**Questions at the end.**

1. "How easy or hard was it to post the ad, from 1 (very hard) to 7 (very easy)?" (the Single Ease Question)
2. "Before you started, did you know whether posting costs money, and how long the ad stays up?" This checks criterion 1: they should say "free" and the expiry without looking.
3. "Was there a word you did not understand?" Write the word exactly.
4. "Did any text look cut off or squeezed?" Also note any you saw yourself, with the screen.
5. "Would you use this instead of what you use now? Why?"

## 5. What counts as a pass

| Measure | Pass, per language |
|---|---|
| Posted the car ad without help | at least 4 of 5 |
| Time for task 1 (median) | under 3 minutes |
| Knew "free" and the expiry before starting | at least 4 of 5 |
| Saw and understood the advance warning without being shown | at least 4 of 5 |
| A step where the same thing stopped people | none that stopped 2 or more |
| Words not understood | none that 2 or more did not understand |

Timing is from the person's own phone on mobile data, so slow networks count. Note the network (4G, 3G) when a time is long.

## 6. The sheet, one per person

| | |
|---|---|
| Person (code, not name) | P-__ · Language: en / si / ta · Age band: __ · District: __ |
| Phone model, network | |
| Task 1 time | __ min __ s · Done: yes / with help / no |
| Where they slowed (step and field) | |
| Errors the site showed | |
| Help given (what, when) | |
| Task 2 time · done | |
| Task 3: saw the warning unprompted? Understood? Their words | |
| Task 4: found filters? Confusion | |
| Ease 1–7 · Knew free and expiry? | |
| Words not understood | |
| Text cut off or squeezed (screen, text) | |
| Anything else | |

## 7. Afterwards

1. **The same day:** write each problem as one line: the screen, what happened, how many people, and how bad it was:
   - **blocks:** they could not go on;
   - **slows:** they lost time or made an error;
   - **annoys:** they finished anyway.
2. **Fix** every "blocks" and every "slows" seen twice or more, in all three languages at once.
3. **Retest** the fixes with 2 new people per language.
4. **Record the result** in `LAUNCH-READINESS.md` (criteria 1 and 2) and in the backlog under K-2-24: median times per language, pass or fail per measure, and what was fixed.
5. **Privacy:**
   - Delete the test accounts and ads from staging.
   - Delete any screen recordings 30 days after the report [A].
   - Keep the sheets with codes only. The list linking codes to names and numbers goes with the thank-you payments, then is deleted.
