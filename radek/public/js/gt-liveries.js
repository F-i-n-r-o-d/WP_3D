// Curated GT liveries. The first three match the default car specs exactly.
export const LIVERIES = [
    // 0 — original cup: pearl white, red stripe
    { design: 'cup', paint: 0xf6f5ee, accent: 0xff4125, rim: 0xc42519 },
    // 1 — original endurance: red, cream
    { design: 'endurance', paint: 0xe52332, accent: 0xffefcf, rim: 0xeab45f },
    // 2 — original prototype: blue, cyan
    { design: 'prototype', paint: 0x1064bd, accent: 0x36f8ce, rim: 0xc1cfdb },
    // 3 — British racing green with gold
    { design: 'cup', paint: 0x004225, accent: 0xf7d117, rim: 0xc9a227 },
    // 4 — papaya orange with white
    { design: 'endurance', paint: 0xff7913, accent: 0xfdfdf3, rim: 0x3d4148 },
    // 5 — racing cyan with dark navy
    { design: 'prototype', paint: 0x00b5e2, accent: 0x0d2137, rim: 0xd6e4ea },
    // 6 — burgundy with champagne
    { design: 'cup', paint: 0x6e0b14, accent: 0xf0dcb4, rim: 0xb08a4a },
    // 7 — canary yellow with black
    { design: 'endurance', paint: 0xffd200, accent: 0x17181c, rim: 0x2c2f36 },
    // 8 — silver with graphite
    { design: 'prototype', paint: 0xc0c8d1, accent: 0x3a3f47, rim: 0x9aa3ad },
    // 9 — violet with mint
    { design: 'cup', paint: 0x6a2ea8, accent: 0x9ff5d8, rim: 0xcdb8f2 },
];

// Rotate each body independently. Four cup and three rival colourways
// give twelve grids without spawning any additional cars.
const palettes = ['cup', 'endurance', 'prototype'].map(design =>
    LIVERIES.filter(livery => livery.design === design));

export function gridLiveries(seed = 0) {
    return palettes.map(options => options[((seed % options.length) + options.length) % options.length]);
}
