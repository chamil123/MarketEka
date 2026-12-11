/**
 * The brand's mark, drawn inline (the shape of public/icons/icon.svg, scripts/make_icons.py): no
 * request, and it takes the theme's colours. Decoration: the name beside it says the brand.
 */
export function BrandMark({ className = "size-8" }: { className?: string }) {
  return (
    <svg viewBox="0 0 512 512" aria-hidden="true" focusable="false" className={`shrink-0 text-primary ${className}`}>
      <rect width="512" height="512" rx="112" fill="currentColor" />
      <polygon points="128,392 128,120 206,120 256,214 306,120 384,120 384,392 312,392 312,256 276,326 236,326 200,256 200,392" className="fill-on-primary" />
    </svg>
  );
}
