import colors from 'tailwindcss/colors';

/**
 * Dark mode's colours, from colorhunt.co/palette/091413285a48408a71b0e4cc:
 * #091413 page, #285A48 borders, #408A71 accents, #B0E4CC headings and links.
 * The rest are steps between them.
 *
 * Classes keep their usual names: dark:bg-slate-800 is this file's 800 in dark
 * mode. To try another palette, change only this object. Light mode, printed
 * bills, and red, amber and purple keep Tailwind's own colours.
 */
const neutral = {
    50: '#F1FAF6', 100: '#E3F6EC', 200: '#CDEEDF', 300: '#B0E4CC', 400: '#8FC2AC', 500: '#6B9F8A',
    600: '#285A48', 700: '#1A3A30', 800: '#10231E', 900: '#091413', 950: '#060D0C',
};
// 600 is #408A71 a shade darker, so white text on buttons is easy to read.
const accent = {
    50: '#F1FAF6', 100: '#DDF3E8', 200: '#C6ECDA', 300: '#B0E4CC', 400: '#B0E4CC', 500: '#408A71',
    600: '#3A7F67', 700: '#2F6B56', 800: '#285A48', 900: '#1C4436', 950: '#10302A',
};
// Paid, profit and in stock: greener than a link, so the two don't look alike.
const good = { ...accent, 300: '#8CE0B4', 400: '#6FD3A0' };

const DARK = { slate: neutral, gray: neutral, blue: accent, indigo: accent, green: good, emerald: good };
// The app's own blue: as text, and as a background under white text.
const MAIN = { light: '#119ABF', darkText: '#B0E4CC', darkFill: '#3A7F67' };

const rgb = (hex) => hex.match(/[0-9a-f]{2}/gi).map((h) => parseInt(h, 16)).join(' ');
const use = (name) => `rgb(var(--c-${name}) / <alpha-value>)`;
const names = Object.entries(DARK).flatMap(([color, shades]) => Object.keys(shades).map((shade) => [color, shade]));

export const paletteColors = {
    ...Object.fromEntries(Object.entries(DARK).map(([color, shades]) => [
        color, Object.fromEntries(Object.keys(shades).map((shade) => [shade, use(`${color}-${shade}`)])),
    ])),
    mainColor: use('main'),
};

export const paletteTextColors = { mainColor: use('main-text') };

// Lines with no colour of their own, such as those between table rows.
export const paletteBorderColors = { DEFAULT: use('line') };

const light = {
    ...Object.fromEntries(names.map(([c, s]) => [`--c-${c}-${s}`, rgb(colors[c][s])])),
    '--c-main': rgb(MAIN.light), '--c-main-text': rgb(MAIN.light), '--c-line': rgb(colors.gray[200]),
};
const dark = {
    ...Object.fromEntries(names.map(([c, s]) => [`--c-${c}-${s}`, rgb(DARK[c][s])])),
    '--c-main': rgb(MAIN.darkFill), '--c-main-text': rgb(MAIN.darkText), '--c-line': rgb(neutral[600]),
};

// flowbite puts its colour inside an image, where a variable can't work, so draw the arrow here.
const selectArrow = (hex) => ({
    backgroundImage: `url("data:image/svg+xml,${encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 10 6"><path stroke="${hex}" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4"/></svg>`)}")`,
});

export const paletteCss = ({ addBase }) => addBase({
    // A bill is paper: always the light colours, on screen too.
    ':root, .invoice-sheet': light,
    '@media screen': { '.dark': dark },
    'html select:not([size])': selectArrow(colors.gray[500]),
    'html.dark select:not([size])': selectArrow(neutral[400]),
});
