/** @type {import('tailwindcss').Config} */
// Arah tampilan warindong.id (anti-slop, 23 Des 2026):
// latar polos terang, ungu (indigo) hanya aksen solid untuk CTA utama,
// link penting, dan fokus. Tanpa gradient/glow. Radius hemat: lg untuk
// tombol/input, xl untuk kartu, full hanya untuk avatar/titik status.
export default {
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.{js,jsx,ts,tsx,vue}',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Plus Jakarta Sans', 'DM Sans', 'sans-serif'],
            },
            colors: {
                primary: {
                    50:  '#EEF2FF',
                    100: '#E0E7FF',
                    500: '#6366F1',
                    600: '#4F46E5',
                    700: '#4338CA',
                    800: '#3730A3',
                },
            },
            borderRadius: {
                lg: '0.5rem',
                xl: '0.75rem',
            },
        },
    },
    plugins: [
        require('@tailwindcss/forms'),
    ],
}
