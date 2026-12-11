'use client';
import { useEffect, useState } from 'react';

type Props = { adId: number; title: string; labels: { save: string; saved: string; share: string } };

export default function AdActions({ adId, title, labels }: Props) {
  const key = `fav:${adId}`;
  const [saved, setSaved] = useState(false);
  useEffect(() => {
    try { setSaved(localStorage.getItem(key) === '1'); } catch {}
  }, [key]);
  const toggle = () => {
    const next = !saved;
    setSaved(next);
    try { next ? localStorage.setItem(key, '1') : localStorage.removeItem(key); } catch {}
  };
  const share = async () => {
    try {
      if (navigator.share) await navigator.share({ title, url: location.href });
      else await navigator.clipboard.writeText(location.href);
    } catch {}
  };
  const btn = 'h-11 rounded-xl border border-line px-4 text-sm font-semibold';
  return (
    <div className="flex gap-2">
      <button type="button" onClick={share} className={btn}>
        {labels.share}
      </button>
      <button type="button" onClick={toggle} aria-pressed={saved} className={`${btn} ${saved ? 'border-primary text-primary' : ''}`}>
        {saved ? `♥ ${labels.saved}` : `♡ ${labels.save}`}
      </button>
    </div>
  );
}
