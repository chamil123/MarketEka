'use client';
import { useState } from 'react';

type Props = {
  labels: { chat: string; call: string; whatsapp: string };
  phoneMasked: string;
  phone: string; // prototype only: the real page fetches this after a bot check and logs the reveal
  adId: number;
};

export default function ContactBar({ labels, phoneMasked, phone, adId }: Props) {
  const [revealed, setRevealed] = useState(false);
  const wa = `https://wa.me/94${phone.replace(/\D/g, '').slice(1)}?text=${encodeURIComponent(`Kshanika #${adId}`)}`;
  const btn = 'flex h-12 flex-1 items-center justify-center rounded-xl border text-base font-semibold';
  return (
    <div className="fixed inset-x-0 bottom-0 border-t border-line bg-bg">
      <div className="mx-auto flex max-w-2xl gap-2 px-4 py-3">
        <a href="#chat" className={`${btn} border-primary bg-primary text-on-primary`}>
          {labels.chat}
        </a>
        {revealed ? (
          <a href={`tel:${phone.replace(/\s/g, '')}`} className={`${btn} border-primary text-primary`} lang="en">
            {phone}
          </a>
        ) : (
          <button type="button" onClick={() => setRevealed(true)} className={`${btn} border-primary text-primary`} aria-label={`${labels.call} ${phoneMasked}`}>
            {labels.call}
          </button>
        )}
        <a href={wa} rel="noopener" className={`${btn} border-line text-fg`}>
          {labels.whatsapp}
        </a>
      </div>
    </div>
  );
}
