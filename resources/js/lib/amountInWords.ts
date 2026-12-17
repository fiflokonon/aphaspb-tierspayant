/**
 * Un montant écrit en toutes lettres, comme sur un chèque.
 *
 * Le récapitulatif de déclaration le montre sous le chiffre : un zéro de trop
 * se voit mal dans « 1 250 000 », il saute aux yeux dans « un million deux
 * cent cinquante mille ». Orthographe traditionnelle : traits d'union sous
 * cent seulement, « vingts » et « cents » au pluriel en fin de nombre et
 * devant « millions » ou « milliards », jamais devant « mille ».
 */

const UNITS = [
    'zéro',
    'un',
    'deux',
    'trois',
    'quatre',
    'cinq',
    'six',
    'sept',
    'huit',
    'neuf',
    'dix',
    'onze',
    'douze',
    'treize',
    'quatorze',
    'quinze',
    'seize',
    'dix-sept',
    'dix-huit',
    'dix-neuf',
];

const TENS = [
    '',
    '',
    'vingt',
    'trente',
    'quarante',
    'cinquante',
    'soixante',
    'soixante',
    'quatre-vingt',
    'quatre-vingt',
];

/** 0 à 99. `final` : le nombre s'arrête là (« quatre-vingts »). */
function belowHundred(value: number, final: boolean): string {
    if (value < 20) {
        return UNITS[value];
    }

    const ten = Math.floor(value / 10);
    let unit = value % 10;

    // Soixante-dix et quatre-vingt-dix se comptent sur la dizaine inférieure.
    if (ten === 7 || ten === 9) {
        unit += 10;
    }

    if (unit === 0) {
        return ten === 8 && final ? 'quatre-vingts' : TENS[ten];
    }

    if ((unit === 1 || unit === 11) && ten !== 8 && ten !== 9) {
        return `${TENS[ten]} et ${UNITS[unit]}`;
    }

    return `${TENS[ten]}-${UNITS[unit]}`;
}

/** 0 à 999. */
function belowThousand(value: number, final: boolean): string {
    const hundred = Math.floor(value / 100);
    const rest = value % 100;

    if (hundred === 0) {
        return belowHundred(rest, final);
    }

    const head =
        hundred === 1
            ? 'cent'
            : `${UNITS[hundred]} cent${rest === 0 && final ? 's' : ''}`;

    return rest === 0 ? head : `${head} ${belowHundred(rest, final)}`;
}

/**
 * Les mots d'un entier positif ou nul, jusqu'à 999 milliards. Un montant hors
 * de cette plage, ou non entier, rend une chaîne vide.
 */
export function amountInWords(value: number): string {
    if (!Number.isInteger(value) || value < 0 || value >= 1e12) {
        return '';
    }

    if (value === 0) {
        return 'zéro';
    }

    const billions = Math.floor(value / 1e9);
    const millions = Math.floor((value % 1e9) / 1e6);
    const thousands = Math.floor((value % 1e6) / 1e3);
    const rest = value % 1e3;

    const words: string[] = [];

    // « Million » et « milliard » sont des noms : ils s'accordent, et le
    // nombre qui les précède garde son pluriel.
    if (billions > 0) {
        words.push(
            `${belowThousand(billions, true)} milliard${billions > 1 ? 's' : ''}`,
        );
    }

    if (millions > 0) {
        words.push(
            `${belowThousand(millions, true)} million${millions > 1 ? 's' : ''}`,
        );
    }

    // « Mille » est invariable, et on ne dit pas « un mille ».
    if (thousands > 0) {
        words.push(
            thousands === 1
                ? 'mille'
                : `${belowThousand(thousands, false)} mille`,
        );
    }

    if (rest > 0) {
        words.push(belowThousand(rest, true));
    }

    return words.join(' ');
}
