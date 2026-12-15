/**
 * Frontend Translation helper.
 *
 * Reads from bsTranslationData.translations injected via wp_localize_script.
 * Provides window.bs_translate(key, args, count) for frontend JS usage.
 */

const MAX_ARGS = 50;

interface TranslationValue {
    readonly singular?: string;
    readonly zero?: string;
    readonly one?: string;
    readonly two?: string;
    readonly few?: string;
    readonly many?: string;
    readonly other?: string;
}

type PluralCategory = 'zero' | 'one' | 'two' | 'few' | 'many' | 'other';
type PluralForm = PluralCategory | 'singular';
const VALID_FORMS: readonly PluralForm[] = ['singular', 'zero', 'one', 'two', 'few', 'many', 'other'];

function bs_translate(
    key: string,
    args: Readonly<Record<string, string | number | boolean>> = {},
    count: number | string | null = null
): string {
    const data = window.bsTranslationData?.translations ?? {};

    const raw = data[key];
    if (raw === undefined) {
        return key;
    }

    let value: string | undefined;

    if (typeof raw === 'string') {
        value = raw;
    } else {
        value = resolvePluralValue(raw, count, key);
    }

    if (typeof value !== 'string') {
        return key;
    }

    const entries = Object.entries(args);
    const len = Math.min(entries.length, MAX_ARGS);
    for (let i = 0; i < len; i++) {
        const entry = entries[i];
        if (entry === undefined) {
            continue;
        }
        const [placeholder, raw] = entry;
        value = value.replaceAll(`##${placeholder}##`, String(raw));
    }

    return value.replaceAll(/##[a-zA-Z0-9_]+##/g, '');
}

function resolvePluralValue(value: TranslationValue, count: number | string | null, fallbackKey: string): string {
    if (typeof count === 'string' && (VALID_FORMS as readonly string[]).includes(count)) {
        return value[count as PluralForm] ?? value.singular ?? fallbackKey;
    }
    if (typeof count === 'number') {
        const iso2 = window.bsTranslationData?.iso2 ?? 'en';
        const category = resolvePluralCategory(iso2, count);
        return value[category] ?? value.other ?? value.singular ?? fallbackKey;
    }
    return value.singular ?? fallbackKey;
}

function resolvePluralCategory(iso2: string, count: number): PluralCategory {
    const n = Math.abs(count);
    const mod10 = n % 10;
    const mod100 = n % 100;

    const noPluralLangs = ['ja', 'zh', 'ko', 'tr', 'vi', 'th', 'id', 'ms'];
    if (noPluralLangs.includes(iso2)) {
        return 'other';
    }

    const frenchLangs = ['fr', 'hi', 'fa'];
    if (frenchLangs.includes(iso2)) {
        return n <= 1 ? 'one' : 'other';
    }

    const eastSlavicLangs = ['sr', 'ru', 'uk', 'be', 'hr', 'bs'];
    if (eastSlavicLangs.includes(iso2)) {
        if (mod10 === 1 && mod100 !== 11) {
            return 'one';
        }
        if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
            return 'few';
        }
        return 'other';
    }

    const westSlavicLangs = ['cs', 'sk'];
    if (westSlavicLangs.includes(iso2)) {
        if (n === 1) {
            return 'one';
        }
        if (n >= 2 && n <= 4) {
            return 'few';
        }
        return 'other';
    }

    if (iso2 === 'pl') {
        if (n === 1) {
            return 'one';
        }
        if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) {
            return 'few';
        }
        return 'many';
    }

    if (iso2 === 'ar') {
        if (n === 0) {
            return 'zero';
        }
        if (n === 1) {
            return 'one';
        }
        if (n === 2) {
            return 'two';
        }
        if (mod100 >= 3 && mod100 <= 10) {
            return 'few';
        }
        if (mod100 >= 11 && mod100 <= 99) {
            return 'many';
        }
        return 'other';
    }

    return n === 1 ? 'one' : 'other';
}

window.bs_translate = bs_translate;

export default bs_translate;
