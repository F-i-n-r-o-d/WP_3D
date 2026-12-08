import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Plus Jakarta Sans"', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                canvas: '#F2F0F7',   // pozadí (světle levandulová)
                ink: '#16151A',      // téměř černá – text a tlačítka
                lemon: '#F6DE77',    // pastelově žlutá
                lilac: '#CFC2F6',    // pastelově fialová
                peach: '#F7C9B5',    // broskvová
                mint: '#BFE3CC',     // mátová
                sky2: '#BFDDF5',     // světle modrá
            },
            borderRadius: {
                '4xl': '2rem',
            },
        },
    },

    plugins: [forms],
};
