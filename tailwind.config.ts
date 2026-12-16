import type { Config } from 'tailwindcss';
import animate from 'tailwindcss-animate';

const v = (n: string) => `hsl(var(--${n}))`;

export default {
  important: '#pixelcraft-root',
  corePlugins: { preflight: false },
  content: ['./src/**/*.{ts,tsx}'],
  theme: {
    extend: {
      colors: {
        border: v('border'), input: v('input'), ring: v('ring'), background: v('background'), foreground: v('foreground'), canvas: v('canvas'),
        primary: { DEFAULT: v('primary'), foreground: v('primary-foreground') },
        secondary: { DEFAULT: v('secondary'), foreground: v('secondary-foreground') },
        muted: { DEFAULT: v('muted'), foreground: v('muted-foreground') },
        accent: { DEFAULT: v('accent'), foreground: v('accent-foreground') },
        card: { DEFAULT: v('card'), foreground: v('card-foreground') },
        sidebar: { DEFAULT: v('sidebar'), foreground: v('sidebar-foreground'), accent: v('sidebar-accent'), border: v('sidebar-border') },
      },
      borderRadius: { lg: 'var(--radius)', md: 'calc(var(--radius) - 2px)', sm: 'calc(var(--radius) - 4px)' },
      fontFamily: { sans: ['"Geist Variable"', 'system-ui', 'sans-serif'] },
      boxShadow: { card: '0 1px 2px 0 rgb(9 9 11 / 0.04)' },
    },
  },
  plugins: [animate],
} satisfies Config;
