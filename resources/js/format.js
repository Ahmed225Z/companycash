/*
| The browser's half of Format.
|
| Two figures on this screen are written by the browser rather than by the
| server: the tick an axis chose for itself, which the server never saw,
| and the frame of a figure that is still counting up to itself, which the
| server has no frames of. Both have to come out in the shape the rest of
| the page is in — the separators Latin in both languages, the digits
| whichever the setting says (P5.3) — and the way to be sure they do is
| for one file to know how rather than one per caller.
|
| The setting arrives on <html>, written there by the server, which is
| where the theme and the direction are read from too.
|
| Nothing final is written here. The figure that stays on screen is the
| one `App\Support\Format` wrote; this is for the frames in between.
*/

const ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

/** The digits the system is set to show — Format::digits(), over here. */
export function digits(text) {
    return document.documentElement.dataset.numerals === 'arabic'
        ? String(text).replace(/[0-9]/g, (digit) => ARABIC_DIGITS[Number(digit)])
        : String(text);
}

/** The other way: whichever digits these are, as a number can read them. */
export function latin(text) {
    return String(text).replace(/[٠-٩]/g, (digit) => ARABIC_DIGITS.indexOf(digit));
}

/**
 * A grouped figure, written the way Format::number() writes one: Latin
 * separators in both languages, and only the digits following the setting.
 */
export function number(value, decimals = 0) {
    const amount = Number(value);

    if (! Number.isFinite(amount)) {
        return String(value ?? '');
    }

    return digits(amount.toLocaleString('en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    }));
}
