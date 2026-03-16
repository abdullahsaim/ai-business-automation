/** @type {import('tailwindcss').Config} */
module.exports = {
    content: [
        './assets/src/**/*.{js,jsx,ts,tsx}',
        './templates/**/*.php',
    ],
    theme: {
        extend: {
            colors: {
                'aibawp-blue':    '#1A56DB',
                'aibawp-dark':    '#0F2A5C',
                'aibawp-cyan':    '#06B6D4',
                'aibawp-green':   '#059669',
                'aibawp-orange':  '#D97706',
                'aibawp-red':     '#DC2626',
                'aibawp-purple':  '#7C3AED',
            },
            fontFamily: {
                sans: [ 'Inter', '-apple-system', 'BlinkMacSystemFont', 'sans-serif' ],
            },
            borderRadius: {
                DEFAULT: '8px',
            },
        },
    },
    plugins: [],
    // Prefix all Tailwind classes to avoid conflicts with WordPress admin styles
    prefix: 'tw-',
    corePlugins: {
        preflight: false, // Don't reset WordPress admin base styles
    },
};
