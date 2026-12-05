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
                // Brand color: ours (Vodafone red) by default; an agency's own color replaces it for its users
                // (--brand-* set in partials/brand-head from the agency's color)
                primary: {
                    50: 'rgb(var(--brand-50, 254 242 242) / <alpha-value>)',
                    100: 'rgb(var(--brand-100, 254 226 226) / <alpha-value>)',
                    500: 'rgb(var(--brand-500, 239 68 68) / <alpha-value>)',
                    600: 'rgb(var(--brand-600, 220 38 38) / <alpha-value>)', // Vodafone Red
                    700: 'rgb(var(--brand-700, 185 28 28) / <alpha-value>)',
                    800: 'rgb(var(--brand-800, 153 27 27) / <alpha-value>)',
                    900: 'rgb(var(--brand-900, 127 29 29) / <alpha-value>)',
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
