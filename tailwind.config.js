import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            colors: {
                gray: {
                    50: '#f7f8f4', 100: '#eef1ea', 200: '#e3e8dd', 300: '#cdd5c8', 400: '#98a39b',
                    500: '#738077', 600: '#5b6a61', 700: '#3f5048', 800: '#20372c', 900: '#172a23',
                },
                indigo: {
                    50: '#f0f5e8', 100: '#e2ecd2', 200: '#cfdfb2', 300: '#bfd58f', 400: '#8db756',
                    500: '#769a4b', 600: '#2f6b4f', 700: '#1f5a43', 800: '#163d30', 900: '#123226',
                },
            },
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
