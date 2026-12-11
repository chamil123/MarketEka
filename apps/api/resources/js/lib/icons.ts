/**
 * The category icon set, as the API sends it (Catalogue's CategoryIcons): flat shapes in a 48x48
 * view box. Staff choose a drawing for a category; nobody draws or uploads one here.
 */
export type IconDrawing = { key: string; label: string; view_box: string; shapes: Record<string, string>[] };

/** A shape as React draws it: its element and its attributes under React's names. */
export type Shape = { el: string; props: Record<string, string> };

const ELEMENTS: Record<string, readonly string[]> = {
    path: ['d'],
    circle: ['cx', 'cy', 'r'],
    ellipse: ['cx', 'cy', 'rx', 'ry'],
    rect: ['x', 'y', 'width', 'height', 'rx', 'ry'],
    line: ['x1', 'y1', 'x2', 'y2'],
    polygon: ['points'],
};

const PAINT: Record<string, string> = {
    fill: 'fill',
    stroke: 'stroke',
    'stroke-width': 'strokeWidth',
    'stroke-linecap': 'strokeLinecap',
    'stroke-linejoin': 'strokeLinejoin',
    opacity: 'opacity',
    'fill-opacity': 'fillOpacity',
    'stroke-opacity': 'strokeOpacity',
    'fill-rule': 'fillRule',
};

const COLOUR = /^(#[0-9a-f]{3}|#[0-9a-f]{6}|none)$/i;

/**
 * The drawing's shapes, keeping only flat shapes, their geometry and paint, and hex colours: a
 * drawing can neither run anything nor load anything, even if the API sent it.
 */
export function shapesOf(drawing: IconDrawing): Shape[] {
    const shapes: Shape[] = [];
    for (const drawn of drawing.shapes) {
        const el = drawn.el;
        const geometry = typeof el === 'string' && Object.hasOwn(ELEMENTS, el) ? ELEMENTS[el] : undefined;
        if (el === undefined || geometry === undefined) {
            continue;
        }
        const props: Record<string, string> = {};
        for (const [name, value] of Object.entries(drawn)) {
            const paint = Object.hasOwn(PAINT, name) ? PAINT[name] : undefined;
            if (typeof value !== 'string') {
                continue;
            }
            if (geometry.includes(name)) {
                props[name] = value;
            } else if (paint !== undefined && ((name !== 'fill' && name !== 'stroke') || COLOUR.test(value))) {
                props[paint] = value;
            }
        }
        shapes.push({ el, props });
    }

    return shapes;
}
