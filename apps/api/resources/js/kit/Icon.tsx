/**
 * The back office's icons: 24 px outline drawings, decoration beside a word or the accessible
 * name of an icon button (give the button an aria-label). Drawn here, so the back office needs no
 * icon library. Add a shape when a screen needs one.
 */
const SHAPES = {
    home: ['M3 10.5 12 3l9 7.5', 'M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5'],
    activity: ['M3 12h4l3 8 4-16 3 8h4'],
    inbox: ['M3 13h5l2 3h4l2-3h5', 'M5.5 5h13l2.5 8v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-6z'],
    scale: ['M12 4v16', 'M8 20h8', 'M4 7h16', 'M6 7 3 13a3 3 0 0 0 6 0z', 'M18 7l-3 6a3 3 0 0 0 6 0z'],
    shieldCheck: ['M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z', 'M8.5 12l2.5 2.5 4.5-5'],
    flag: ['M5 21V4', 'M5 4h12l-2 4 2 4H5'],
    users: ['M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20', 'M13.5 7.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0z', 'M20 20v-1.5a3.5 3.5 0 0 0-2.5-3.35', 'M15.5 4.15a3.5 3.5 0 0 1 0 6.7'],
    fileDown: ['M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z', 'M14 3v5h5', 'M12 11.5v6', 'M9 14.5l3 3 3-3'],
    landmark: ['M3 21h18', 'M5 18V10', 'M9.5 18V10', 'M14.5 18V10', 'M19 18V10', 'M2.5 10 12 4l9.5 6z'],
    layers: ['M12 2.5l9 4.5-9 4.5L3 7z', 'M3 12l9 4.5 9-4.5', 'M3 16.5 12 21l9-4.5'],
    sliders: ['M4 6h9', 'M17 6h3', 'M4 12h3', 'M11 12h9', 'M4 18h11', 'M19 18h1', 'M17 6a2 2 0 1 1-4 0 2 2 0 0 1 4 0z', 'M11 12a2 2 0 1 1-4 0 2 2 0 0 1 4 0z', 'M19 18a2 2 0 1 1-4 0 2 2 0 0 1 4 0z'],
    mapPin: ['M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z', 'M14.5 9.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0z'],
    languages: ['M4 5h8', 'M8 3v2', 'M6 5c0 4 2.5 7 6 8', 'M10 5c-.5 3-2.5 6-6 8', 'M13 21l4-10 4 10', 'M14.5 17.5h5'],
    fileText: ['M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z', 'M14 3v5h5', 'M9 13h6', 'M9 17h6', 'M9 9h2'],
    bookOpen: ['M2 5h6a4 4 0 0 1 4 4v11a3 3 0 0 0-3-3H2z', 'M22 5h-6a4 4 0 0 0-4 4v11a3 3 0 0 1 3-3h7z'],
    shield: ['M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z'],
    list: ['M9 6h11', 'M9 12h11', 'M9 18h11', 'M4.5 6h.01', 'M4.5 12h.01', 'M4.5 18h.01'],
    message: ['M21 12a8 8 0 0 1-11.6 7.1L4 20l1.1-4.4A8 8 0 1 1 21 12z'],
    idBadge: ['M5 3h14a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z', 'M14.5 10a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0z', 'M8 17a4 4 0 0 1 8 0'],
    gear: ['M15.5 12a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0z', 'M12 2.5v3', 'M12 18.5v3', 'M2.5 12h3', 'M18.5 12h3', 'M5.3 5.3l2.1 2.1', 'M16.6 16.6l2.1 2.1', 'M5.3 18.7l2.1-2.1', 'M16.6 7.4l2.1-2.1'],
    toggle: ['M7 7h10a5 5 0 0 1 0 10H7A5 5 0 0 1 7 7z', 'M19 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z'],
    tag: ['M3 12.5V4a1 1 0 0 1 1-1h8.5L21 11.5 12.5 20z', 'M8.5 8a.5.5 0 1 1-1 0 .5.5 0 0 1 1 0z'],
    receipt: ['M6 3h12v18l-3-2-3 2-3-2-3 2z', 'M9 8h6', 'M9 12h6', 'M9 16h3'],
    building: ['M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16', 'M16 9h2a2 2 0 0 1 2 2v10', 'M2.5 21h19', 'M8 7h4', 'M8 11h4', 'M8 15h4'],
    history: ['M3.5 12a8.5 8.5 0 1 0 2.5-6', 'M3 4v4.5h4.5', 'M12 7.5V12l3 2'],
    search: ['M18 11a7 7 0 1 1-14 0 7 7 0 0 1 14 0z', 'M20.5 20.5 16 16'],
    chevronDown: ['m6 9 6 6 6-6'],
    chevronUp: ['m6 15 6-6 6 6'],
    chevronRight: ['m9 6 6 6-6 6'],
    chevronLeft: ['m15 6-6 6 6 6'],
    chevronsUpDown: ['m7 15 5 5 5-5', 'm7 9 5-5 5 5'],
    panelLeft: ['M4 4h16a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1z', 'M9.5 4v16'],
    logOut: ['M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3', 'M10 17l5-5-5-5', 'M15 12H3'],
    eye: ['M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z', 'M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0z'],
    pencil: ['M16.5 3.5a2.1 2.1 0 0 1 3 3L7.5 18.5 3.5 19.5l1-4z'],
    externalLink: ['M14 4h6v6', 'M20 4l-9 9', 'M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5'],
    x: ['M18 6 6 18', 'M6 6l12 12'],
    plus: ['M12 5v14', 'M5 12h14'],
    globe: ['M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z', 'M3 12h18', 'M12 3c2.5 2.5 3.8 5.5 3.8 9S14.5 18.5 12 21', 'M12 3c-2.5 2.5-3.8 5.5-3.8 9s1.3 6.5 3.8 9'],
    menu: ['M4 6h16', 'M4 12h16', 'M4 18h16'],
    check: ['m5 12.5 4.5 4.5L19 7.5'],
    alert: ['M12 3 2 20h20z', 'M12 10v4.5', 'M12 17.5h.01'],
    info: ['M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z', 'M12 11v5.5', 'M12 7.5h.01'],
} satisfies Record<string, string[]>;

export type IconName = keyof typeof SHAPES;

export default function Icon({ name, className = 'size-5' }: { name: IconName; className?: string }) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={1.8}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
            focusable="false"
            className={`shrink-0 ${className}`}
        >
            {SHAPES[name].map((d) => (
                <path key={d} d={d} />
            ))}
        </svg>
    );
}
