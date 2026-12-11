import { CategoryIcon } from "@/components/ui/CategoryIcon";
import { drawingFor, getCategoryIcons } from "@/lib/api/categoryIcons";

/**
 * Category icons floating in soft bubbles on the home page's band (D23), wide screens only, where
 * there is room either side of the search. Decoration: the categories themselves are listed under
 * the band. Drawn on the server; they rise and fall slowly, and stay still for anyone who asks
 * their device for less motion (globals.css).
 */
const BUBBLES = [
  { icon: "car", place: "left-[4%] top-[18%]", size: "size-18", delay: "0s" },
  { icon: "mobile", place: "left-[12%] top-[58%]", size: "size-15", delay: "-2s" },
  { icon: "sofa", place: "left-[3%] bottom-[8%]", size: "size-14", delay: "-4s" },
  { icon: "house", place: "right-[5%] top-[14%]", size: "size-18", delay: "-1s" },
  { icon: "cricket", place: "right-[12%] top-[52%]", size: "size-15", delay: "-3s" },
  { icon: "dog", place: "right-[4%] bottom-[8%]", size: "size-14", delay: "-5s" },
];

export async function HeroBubbles() {
  const icons = await getCategoryIcons();

  return (
    <div aria-hidden="true" className="pointer-events-none absolute inset-0 hidden overflow-hidden xl:block">
      {BUBBLES.map((bubble) => {
        const drawing = drawingFor(icons, bubble.icon);
        return drawing && drawing.key === bubble.icon ? (
          <span
            key={bubble.icon}
            style={{ animationDelay: bubble.delay }}
            className={`hero-float absolute flex ${bubble.place} ${bubble.size} items-center justify-center rounded-full bg-bg/85 shadow-raised ring-1 ring-line`}
          >
            <CategoryIcon drawing={drawing} className="size-[62%]" />
          </span>
        ) : null;
      })}
    </div>
  );
}
