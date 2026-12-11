// The performance budgets of the public pages (12 §2.2), per kind of page: compressed JavaScript,
// images above the fold, and requests before the page is interactive. K-3-19.
//
// JavaScript: the owner put an attractive, modern design before the first budgets (130 KB home,
// 150 KB results and ad; decision D20, 8 Dec 2026). These ceilings [A] leave room for the design
// and still stop a large slip, such as a library pulled into every page by mistake.
export const BUDGETS = {
  home: { jsKb: 170, imagesKb: 150, requests: 25 },
  results: { jsKb: 175, imagesKb: 200, requests: 30 },
  ad: { jsKb: 175, imagesKb: 250, requests: 30 },
};

// The reference phone (Lighthouse's mobile profile: Moto G Power, 412 px wide at 1.75×) and a
// common sharper one, for choosing an image from a srcset as a browser would.
export const PHONES = [
  { name: "reference", width: 412, dpr: 1.75 },
  { name: "sharp", width: 412, dpr: 2.625 },
];
