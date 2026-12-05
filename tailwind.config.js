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
                sans: ['Cairo', 'Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Brand colors: ours (Vodafone red + rose) by default; an agency's own color replaces them for its users
                // (--brand-* / --accent-* set in partials/brand-head from the agency's color, see Agency::cssVariables)
                primary: {
                    50: 'rgb(var(--brand-50, 254 242 242) / <alpha-value>)',
                    100: 'rgb(var(--brand-100, 254 226 226) / <alpha-value>)',
                    200: 'rgb(var(--brand-200, 254 202 202) / <alpha-value>)',
                    300: 'rgb(var(--brand-300, 252 165 165) / <alpha-value>)',
                    400: 'rgb(var(--brand-400, 248 113 113) / <alpha-value>)',
                    500: 'rgb(var(--brand-500, 239 68 68) / <alpha-value>)',
                    600: 'rgb(var(--brand-600, 220 38 38) / <alpha-value>)', // Vodafone Red
                    700: 'rgb(var(--brand-700, 185 28 28) / <alpha-value>)',
                    800: 'rgb(var(--brand-800, 153 27 27) / <alpha-value>)',
                    900: 'rgb(var(--brand-900, 127 29 29) / <alpha-value>)',
                    950: 'rgb(var(--brand-950, 69 10 10) / <alpha-value>)',
                },
                // Second brand tone (gradient ends, soft glows): rose for us, a deeper shade of the agency's color
                accent: {
                    50: 'rgb(var(--accent-50, 255 241 242) / <alpha-value>)',
                    100: 'rgb(var(--accent-100, 255 228 230) / <alpha-value>)',
                    200: 'rgb(var(--accent-200, 254 205 211) / <alpha-value>)',
                    300: 'rgb(var(--accent-300, 253 164 175) / <alpha-value>)',
                    400: 'rgb(var(--accent-400, 251 113 133) / <alpha-value>)',
                    500: 'rgb(var(--accent-500, 244 63 94) / <alpha-value>)',
                    600: 'rgb(var(--accent-600, 225 29 72) / <alpha-value>)',
                    700: 'rgb(var(--accent-700, 190 18 60) / <alpha-value>)',
                    800: 'rgb(var(--accent-800, 159 18 57) / <alpha-value>)',
                    900: 'rgb(var(--accent-900, 136 19 55) / <alpha-value>)',
                },
                secondary: {
                    500: '#f59e0b',
                    600: '#d97706',
                },
                success: '#10b981',
                danger: '#ef4444',
            },
            boxShadow: {
                'soft': '0 8px 30px rgba(0, 0, 0, 0.04)',
                'soft-xl': '0 20px 40px rgba(0, 0, 0, 0.06)',
            }
        },
    },

    plugins: [forms],
};
