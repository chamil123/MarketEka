/**
 * Translations for the back office. The server sends the dictionaries of the page's language
 * (`t` in the shared props, from app/Modules/BackOffice/lang); this looks keys up in them.
 * Placeholders are Laravel's: `:name`.
 */
export type Dictionary = { [key: string]: string | Dictionary };

export type Params = Record<string, string | number>;

/** The text at a dotted key, with placeholders filled in. A missing key returns the key, so it shows. */
export function translate(dictionary: Dictionary, key: string, params?: Params): string {
    let node: string | Dictionary | undefined = dictionary;
    for (const part of key.split('.')) {
        node = typeof node === 'object' ? node[part] : undefined;
    }
    if (typeof node !== 'string') {
        return key;
    }

    return params === undefined
        ? node
        : node.replace(/:([A-Za-z_]+)/g, (match, name: string) => (name in params ? String(params[name]) : match));
}

/** Whether the dictionary has text at the key. */
export function has(dictionary: Dictionary, key: string): boolean {
    return translate(dictionary, key) !== key;
}
