import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import flowbite from 'flowbite/plugin';
import { paletteBorderColors, paletteColors, paletteCss, paletteTextColors } from './tailwind.palette';

/** @type {import('tailwindcss').Config} */
export default {
  darkMode: 'class',
  content: [
    './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
    './storage/framework/views/*.php',
    './resources/views/**/*.blade.php',
    './resources/js/**/*.jsx',
    './node_modules/flowbite-react/**/*.js', // if using flowbite-react
    './node_modules/flowbite/**/*.js',
  ],
  theme: {
    extend: {
      fontFamily: {
        sans: ['Figtree', ...defaultTheme.fontFamily.sans],
      },
      colors:{
        ...paletteColors,
        primary: '#119ABF',
      },
      textColor: paletteTextColors,
      borderColor: paletteBorderColors,
    },
  },
  plugins: [paletteCss, forms, flowbite],
};
