// Text normalisation and the "romanised key" from 10-technical-architecture.md.
// Spike code. The production version belongs in the Laravel indexer (PHP);
// the tables below port directly.

const SI_VOWELS = {
  'අ': 'a', 'ආ': 'aa', 'ඇ': 'ae', 'ඈ': 'aee', 'ඉ': 'i', 'ඊ': 'ii', 'උ': 'u', 'ඌ': 'uu',
  'ඍ': 'ru', 'එ': 'e', 'ඒ': 'ee', 'ඓ': 'ai', 'ඔ': 'o', 'ඕ': 'oo', 'ඖ': 'au',
};
const SI_CONS = {
  'ක': 'k', 'ඛ': 'kh', 'ග': 'g', 'ඝ': 'gh', 'ඞ': 'ng', 'ඟ': 'ng',
  'ච': 'ch', 'ඡ': 'ch', 'ජ': 'j', 'ඣ': 'jh', 'ඤ': 'ny', 'ඥ': 'gn', 'ඦ': 'nj',
  'ට': 't', 'ඨ': 'th', 'ඩ': 'd', 'ඪ': 'dh', 'ණ': 'n', 'ඬ': 'nd',
  'ත': 'th', 'ථ': 'th', 'ද': 'd', 'ධ': 'dh', 'න': 'n', 'ඳ': 'nd',
  'ප': 'p', 'ඵ': 'ph', 'බ': 'b', 'භ': 'bh', 'ම': 'm', 'ඹ': 'mb',
  'ය': 'y', 'ර': 'r', 'ල': 'l', 'ව': 'w', 'ශ': 'sh', 'ෂ': 'sh', 'ස': 's', 'හ': 'h', 'ළ': 'l', 'ෆ': 'f',
};
const SI_SIGNS = {
  'ා': 'aa', 'ැ': 'ae', 'ෑ': 'aee', 'ි': 'i', 'ී': 'ii', 'ු': 'u', 'ූ': 'uu', 'ෘ': 'ru',
  'ෙ': 'e', 'ේ': 'ee', 'ෛ': 'ai', 'ො': 'o', 'ෝ': 'oo', 'ෞ': 'au',
};
const SI_VIRAMA = '්';
const SI_OTHER = { 'ං': 'n', 'ඃ': 'h' };

const TA_VOWELS = {
  'அ': 'a', 'ஆ': 'aa', 'இ': 'i', 'ஈ': 'ii', 'உ': 'u', 'ஊ': 'uu',
  'எ': 'e', 'ஏ': 'ee', 'ஐ': 'ai', 'ஒ': 'o', 'ஓ': 'oo', 'ஔ': 'au',
};
const TA_CONS = {
  'க': 'k', 'ங': 'ng', 'ச': 's', 'ஞ': 'nj', 'ட': 't', 'ண': 'n', 'த': 'th', 'ந': 'n',
  'ப': 'p', 'ம': 'm', 'ய': 'y', 'ர': 'r', 'ல': 'l', 'வ': 'v', 'ழ': 'zh', 'ள': 'l',
  'ற': 'r', 'ன': 'n', 'ஜ': 'j', 'ஷ': 'sh', 'ஸ': 's', 'ஹ': 'h',
};
const TA_SIGNS = {
  'ா': 'aa', 'ி': 'i', 'ீ': 'ii', 'ு': 'u', 'ூ': 'uu',
  'ெ': 'e', 'ே': 'ee', 'ை': 'ai', 'ொ': 'o', 'ோ': 'oo', 'ௌ': 'au',
};
const TA_VIRAMA = '்';

/** NFC, and remove the zero-width joiners that Sinhala conjuncts may or may not carry. */
export function normalizeUnicode(s) {
  return s.normalize('NFC').replace(/[​-‍﻿]/g, '');
}

export function detectScript(s) {
  if (/[඀-෿]/.test(s)) return 'si';
  if (/[஀-௿]/.test(s)) return 'ta';
  return 'latn';
}

function romaniseWith(s, vowels, cons, signs, virama, other) {
  let out = '';
  for (let i = 0; i < s.length; i++) {
    const ch = s[i];
    if (cons[ch] !== undefined) {
      out += cons[ch];
      const next = s[i + 1];
      if (next === virama) i++;
      else if (signs[next] !== undefined) { out += signs[next]; i++; }
      else out += 'a';
    } else if (vowels[ch] !== undefined) out += vowels[ch];
    else if (other && other[ch] !== undefined) out += other[ch];
    else out += ch;
  }
  return out;
}

/** Sinhala and Tamil letters to Latin; everything else is left alone. */
export function romanise(s) {
  let t = normalizeUnicode(s);
  t = romaniseWith(t, SI_VOWELS, SI_CONS, SI_SIGNS, SI_VIRAMA, SI_OTHER);
  t = romaniseWith(t, TA_VOWELS, TA_CONS, TA_SIGNS, TA_VIRAMA, null);
  // drop any leftover marks from the two blocks
  return t.replace(/[඀-෿஀-௿]/g, '');
}

/**
 * Fold Latin text so that common romanised spellings meet:
 * w/v, th/t, dh/d, sh/s, long and short vowels, doubled letters.
 * Applied to BOTH the indexed text and the query.
 */
export function foldLatin(s) {
  return s
    .toLowerCase()
    .replace(/wh/g, 'w')
    .replace(/w/g, 'v')
    .replace(/th/g, 't')
    .replace(/dh/g, 'd')
    .replace(/sh/g, 's')
    .replace(/kh/g, 'k')
    .replace(/gh/g, 'g')
    .replace(/bh/g, 'b')
    .replace(/ph/g, 'f')
    .replace(/zh/g, 'l')
    .replace(/ae/g, 'a')
    .replace(/([a-z])\1+/g, '$1');
}

/** The search key: one Latin form for Sinhala, Tamil, English and romanised text. */
export function foldKey(s) {
  return foldLatin(romanise(s)).replace(/\s+/g, ' ').trim();
}
