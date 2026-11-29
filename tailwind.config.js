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
                sans: ['Tajawal', 'Figtree', ...defaultTheme.fontFamily.sans],
                serif: ['Playfair Display', 'serif'],
            },
            colors: {
                brand: {
                    dark: '#0F172A',
                    orange: '#E07A5F',
                    light: '#FAF9F6',
                    text: '#334155',
                },
            },
        },
    },

    plugins: [forms],
};
