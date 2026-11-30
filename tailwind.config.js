import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        // Classes de couleur définies dans les modèles (badges des catégories d'âge, sexe).
        './app/Models/**/*.php',
    ],

    theme: {
        extend: {
            // Charte Force Occitane : 2 polices maximum.
            // Anton pour les titres et les chiffres, Montserrat pour tout le reste.
            fontFamily: {
                sans: ['Montserrat', 'Helvetica Neue', ...defaultTheme.fontFamily.sans],
                display: ['Anton', 'Bebas Neue', 'Oswald', 'Arial Narrow', 'Impact', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                force: {
                    // Couleur de l'organisateur (variables CSS, défaut : rouge Force Occitane).
                    red: 'rgb(var(--fo-red) / <alpha-value>)',
                    'red-dark': 'rgb(var(--fo-red-dark) / <alpha-value>)',
                    black: '#0A0A0A',
                    charcoal: '#1C1C1C',
                    gray: '#E8E8E8',
                },
            },
            // Angles francs : rendu sportif et premium plutôt que « template ».
            borderRadius: {
                DEFAULT: '2px',
                md: '2px',
                lg: '3px',
                xl: '4px',
                '2xl': '4px',
            },
        },
    },

    plugins: [forms],
};
