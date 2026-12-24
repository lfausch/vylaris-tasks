/** Tailwind-Konfiguration: Farben kommen als CSS-Variablen aus dem Whitelabel-Branding. */
module.exports = {
  darkMode: 'class',
  content: ['../app/Views/**/*.php', '../assets/js/**/*.js', '../setup.php'],
  theme: {
    extend: {
      colors: {
        primary: 'rgb(var(--c-primary) / <alpha-value>)',
        'primary-strong': 'rgb(var(--c-primary-strong) / <alpha-value>)',
        'primary-ink': 'rgb(var(--c-primary-ink) / <alpha-value>)',
        secondary: 'rgb(var(--c-secondary) / <alpha-value>)',
        accent: 'rgb(var(--c-accent) / <alpha-value>)',
        app: 'rgb(var(--c-bg) / <alpha-value>)',
        surface: 'rgb(var(--surface) / <alpha-value>)',
        sunken: 'rgb(var(--sunken) / <alpha-value>)',
        line: 'rgb(var(--line) / <alpha-value>)',
        ink: 'rgb(var(--ink) / <alpha-value>)',
        mute: 'rgb(var(--mute) / <alpha-value>)',
      },
      borderRadius: { lg: 'var(--r)', xl: 'calc(var(--r) + 4px)', md: 'calc(var(--r) - 4px)' },
      fontFamily: { sans: ['"Inter Variable"', 'ui-sans-serif', 'system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'sans-serif'] },
      transitionDuration: { DEFAULT: 'var(--dur-base)', fast: 'var(--dur-fast)', base: 'var(--dur-base)', slow: 'var(--dur-slow)' },
      transitionTimingFunction: { DEFAULT: 'var(--ease)' },
      boxShadow: {
        card: '0 1px 2px rgb(15 23 42 / 0.04), 0 1px 3px rgb(15 23 42 / 0.04)',
        pop: '0 10px 38px -10px rgb(15 23 42 / 0.25), 0 10px 20px -15px rgb(15 23 42 / 0.2)',
      },
      keyframes: {
        'fade-in': { from: { opacity: 0 }, to: { opacity: 1 } },
        'pop-in': { from: { opacity: 0, transform: 'translateY(4px) scale(.98)' }, to: { opacity: 1, transform: 'none' } },
        'slide-in': { from: { transform: 'translateX(24px)', opacity: 0 }, to: { transform: 'none', opacity: 1 } },
        shimmer: { '100%': { transform: 'translateX(100%)' } },
        bar: { '0%': { transform: 'translateX(-100%)' }, '100%': { transform: 'translateX(250%)' } },
      },
      animation: { 'fade-in': 'fade-in var(--dur-base) var(--ease)', 'pop-in': 'pop-in var(--dur-base) var(--ease)', 'slide-in': 'slide-in var(--dur-slow) var(--ease)', 'bar': 'bar 1.1s var(--ease) infinite' },
    },
  },
  plugins: [],
};
