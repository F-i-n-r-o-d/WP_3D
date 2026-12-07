import React, { useEffect, useState } from 'react';

interface ThemeToggleProps {
    onToggle?: (isDark: boolean) => void;
    className?: string;
}

export default function ThemeToggle({ onToggle, className = '' }: ThemeToggleProps) {
    const [isDark, setIsDark] = useState<boolean>(() => {
        if (typeof window === 'undefined') return true;
        const saved = localStorage.getItem('theme');
        if (saved) return saved === 'dark';
        return window.matchMedia('(prefers-color-scheme: dark)').matches;
    });

    // Synchronizace s <html> a localStorage
    useEffect(() => {
        const root = document.documentElement;
        if (isDark) {
            root.classList.add('dark');
            localStorage.setItem('theme', 'dark');
        } else {
            root.classList.remove('dark');
            localStorage.setItem('theme', 'light');
        }
        if (onToggle) {
            onToggle(isDark);
        }
    }, [isDark]);

    // FIX: Dynamické naslouchání změnám systémového režimu zařízení
    useEffect(() => {
        if (typeof window === 'undefined' || !window.matchMedia) return;

        const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        const handleChange = (e: MediaQueryListEvent) => {
            // Pokud si uživatel ručně neuložil preferenci, reagujeme na systém
            if (!localStorage.getItem('theme')) {
                setIsDark(e.matches);
            }
        };

        mediaQuery.addEventListener('change', handleChange);
        return () => mediaQuery.removeEventListener('change', handleChange);
    }, []);

    const toggleTheme = () => {
        setIsDark((prev) => !prev);
    };

    return (
        <button
            type="button"
            onClick={toggleTheme}
            className={`p-2 rounded-xl transition-all duration-300 border focus:outline-none focus:ring-2 focus:ring-indigo-500 ${
                isDark
                    ? 'bg-slate-800/80 hover:bg-slate-700/80 text-amber-400 border-slate-700 shadow-inner'
                    : 'bg-white/80 hover:bg-slate-100/90 text-indigo-600 border-slate-200 shadow-sm'
            } ${className}`}
            aria-label={isDark ? 'Přepnout na světlý režim' : 'Přepnout na tmavý režim'}
            title={isDark ? 'Přepnout na světlý režim' : 'Přepnout na tmavý režim'}
        >
            {isDark ? (
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    className="w-5 h-5 transition-transform duration-300 transform rotate-0 hover:-rotate-12"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    strokeWidth={2}
                >
                    <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"
                    />
                </svg>
            ) : (
                <svg
                    xmlns="http://www.w3.org/2000/svg"
                    className="w-5 h-5 transition-transform duration-300 transform rotate-0 hover:rotate-45"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    strokeWidth={2}
                >
                    <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"
                    />
                </svg>
            )}
        </button>
    );
}