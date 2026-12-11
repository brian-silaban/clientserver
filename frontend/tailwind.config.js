/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{vue,js,ts}'],
  theme: {
    extend: {
      colors: {
        paper: '#121316',
        subtle: '#22252B',
        charcoal: {
          DEFAULT: '#121316',
          elevated: '#1A1C20',
          border: '#2B2E35',
        },
        crimson: {
          DEFAULT: '#BE123C',
          hover: '#9F1239',
          soft: '#351420',
        },
        ambercine: {
          DEFAULT: '#F59E0B',
          soft: '#33240F',
        },
        emeraldok: {
          DEFAULT: '#22C55E',
          soft: '#122D1E',
        },
        ink: {
          heading: '#F5F5F4',
          body: '#D6D3D1',
          muted: '#A8A29E',
          slate: '#E2E8F0',
        },
      },
      fontFamily: {
        display: ['Fraunces', 'Georgia', 'serif'],
        sans: ['"Plus Jakarta Sans"', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
        mono: ['"JetBrains Mono"', 'ui-monospace', 'SFMono-Regular', 'monospace'],
      },
    },
  },
  plugins: [],
};
