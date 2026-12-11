# Ad-page prototype results (K-0-11, question Q32)

Measured 27 Nov 2026. Next.js 16.4.6, React 19.3, Tailwind 4.3. Production build, served locally by `next start`. Lighthouse 13.6.0, mobile profile (simulated: 150 ms round trip, 1.6 Mbps, CPU slowed 4×). Three runs per row; medians shown. Pages: a Sinhala land ad and a Tamil house-rent ad, eight photos each.

The question (gate G1 in `15-development-roadmap.md`): does a server-rendered Next.js ad page meet the budgets in `12-security-performance-and-seo.md` §2 on a mid-range phone?

## Byte budgets (deterministic; these are what CI will enforce)

| Budget | Limit | Measured | Result |
|---|---|---|---|
| JavaScript, compressed | ≤ 150 KB | 136 KB (8 files) | Pass |
| Images above the fold | ≤ 250 KB | 66–72 KB (first photo, 800 px WebP) | Pass |
| Requests before interactive | ≤ 30 | 10–11 | Pass |
| Readable before JavaScript runs | required | Title, price, facts and description are in the HTML | Pass |

Of the 136 KB, our two client components (contact bar, save/share) are under 1 KB. The rest is React and the Next.js router. A further 39 KB polyfill file is sent only to browsers without ES modules.

## Lab timings (Lighthouse, simulated slow 4G mid-tier phone)

| Configuration | Lang | Score | LCP | FCP | TBT | CLS | Fonts downloaded |
|---|---|---|---|---|---|---|---|
| Linked CSS, phone's own fonts | si | 75 | 3.7 s | 0.8 s | 546 ms | 0.000 | 0 KB |
| Linked CSS, phone's own fonts | ta | 81 | 3.9 s | 0.8 s | 482 ms | 0.000 | 0 KB |
| Inlined CSS, phone's own fonts | si | 75 | 4.0 s | 1.1 s | 512 ms | 0.000 | 0 KB |
| Inlined CSS, phone's own fonts | ta | 74 | 3.8 s | 0.7 s | 582 ms | 0.000 | 0 KB |
| Inlined CSS, Noto web fonts | si | 66 | 4.7 s | 0.7 s | 718 ms | 0.000 | 339 KB |
| Inlined CSS, Noto web fonts | ta | 71 | 3.9 s | 0.7 s | 693 ms | 0.000 | 212 KB |
| Linked CSS, own fonts, **JavaScript blocked** | si | — | 1.9–2.4 s | 0.8 s | — | — | 0 KB |

Accessibility 100 and SEO 100 in every configuration.

**Target LCP ≤ 2.5 s: not met in the lab (3.7–4.0 s).** The photo downloads in about 50 ms; almost all of the delay is "render delay", the main thread busy running React. With JavaScript blocked, LCP is 1.9–2.4 s.

## Findings

1. **The byte budgets pass, with 14 KB to spare.** Every interactive feature added to the ad page must fit in that margin, or be loaded only when opened.
2. **The lab LCP target fails because of hydration, not size.** React's start-up work on a slow phone delays the first photo's paint by about 1.5 s.
3. **Inlining the CSS did not help** (4.2 KB compressed; differences are within run-to-run noise). Keep the linked stylesheet, which phones cache across pages.
4. **Do not ship Noto web fonts.** They add 212–339 KB and make LCP worse. On Sinhala pages five font files were downloaded. One was the Devanagari subset (97 KB), because it covers the zero-width joiner (U+200D) that Sinhala conjuncts such as ත්‍රී use. Use the phone's own Sinhala and Tamil fonts, as `12` §2.3 already suggests ("measure before shipping a web font at all").
5. **Do not name "Noto Sans …" in the system font stack.** `next/font` declares its downloadable fonts under exactly those names, so naming them downloads the web fonts anyway. That happened in the first set of runs here, which were discarded.

## Limits of this test

- **Lab, not field.** Core Web Vitals targets apply to the 75th percentile of real users. Lighthouse's slow-4G profile (1.6 Mbps) is far below Sri Lanka's median mobile speed (59 Mbps, `12` §2.1), so real users will usually do better. How much better is unknown until measured on a real phone.
- **Slow, loaded host.** The test laptop is a 2016 dual-core i5 with other programs running. Its Lighthouse CPU score varied from 1,113 to 1,590 between runs, so differences under about 0.5 s are noise.
- **Synthetic photos and mock data.** No API calls were made; a real page would also wait for the Laravel API (cached at the edge, `12` §2.3).
- **Interface wording is Claude's** and not reviewed by native speakers.

## Recommendation for gate G1

Do not change frameworks on this evidence. The byte budgets pass. The lab LCP miss is a known Next.js and React start-up cost, and the next step is to measure it on a real phone. Before Phase 1:

1. **Real-phone check (owner, about 15 minutes).** Open the prototype on a mid-range Android phone over mobile data and record LCP with Chrome's remote DevTools. If LCP is under 2.5 s there, G1's question is answered "yes" for the ad page.
2. **If it is over 2.5 s,** try these in order:
   - give the first photo a smaller mobile size (640 px);
   - hold back client components below the fold until the page is idle;
   - re-measure on the same phone.

## How to reproduce

```bash
npm install
node scripts/make-images.mjs          # synthetic photos into public/img
PAGES="si/ad/kadawatha-perch-12-idama-1002 ta/ad/kandy-3-arai-veedu-vadagaikku-1003" \
  scripts/measure.sh base 0 0         # label, INLINE_CSS, WEBFONT
node scripts/summarise.mjs            # median table from results/
```

Page weights are in `results/`. The raw Lighthouse reports (about 17 MB) are not committed; `scripts/measure.sh` regenerates them.
