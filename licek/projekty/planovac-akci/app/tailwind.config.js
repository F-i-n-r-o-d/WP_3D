import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

// Barvy jsou CSS proměnné (resources/css/app.css), aby šel přepínat denní a noční režim.
const v = (name) => `rgb(var(--c-${name}) / <alpha-value>)`;

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        // Retro styl: žádné zaoblené rohy, nikde.
        borderRadius: {
            none: '0', sm: '0', DEFAULT: '0', md: '0', lg: '0', xl: '0', '2xl': '0', '3xl': '0', '4xl': '0', full: '0',
        },
        extend: {
            fontFamily: {
                sans: ['Inter', ...defaultTheme.fontFamily.sans],
                pixel: ['"Jersey 25"', 'ui-monospace', 'monospace'],
            },
            colors: {
                canvas: v('paper'),  // pozadí „papír“
                ink: v('ink'),       // text, rámečky, tmavá tlačítka
                white: v('card'),    // plocha karet (a text na tmavém tlačítku)
                muted: v('muted'),   // vedlejší text
                empty: v('empty'),   // prázdný dílek, neaktivní plocha
                panel: v('panel'),   // tmavý panel (stejný ve dne i v noci)
                lemon: v('lemon'),
                lilac: v('lilac'),
                peach: v('peach'),
                mint: v('mint'),
                sky2: v('sky'),
                brand: '#E4572E',    // červená na hlavní akci
                ok: '#2E9E6B',
                coin: '#F4C542',
            },
        },
    },

    plugins: [forms],
};
