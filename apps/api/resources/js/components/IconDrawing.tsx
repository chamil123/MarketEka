import { createElement } from 'react';
import { type IconDrawing as Drawing, shapesOf } from '@/lib/icons';

/** A category icon of the set, drawn shape by shape (lib/icons): decoration beside its name. */
export default function IconDrawing({ drawing, className = 'size-10' }: { drawing: Drawing; className?: string }) {
    return (
        <svg viewBox={drawing.view_box} aria-hidden="true" focusable="false" className={className}>
            {shapesOf(drawing).map((shape, index) => createElement(shape.el, { key: index, ...shape.props }))}
        </svg>
    );
}
