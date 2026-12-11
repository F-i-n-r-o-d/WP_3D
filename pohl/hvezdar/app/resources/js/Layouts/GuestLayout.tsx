import ThemeToggle from '@/Components/ThemeToggle';
import { Link } from '@inertiajs/react';
import { PropsWithChildren, useState } from 'react';

export default function Guest({ children }: PropsWithChildren) {
    const [isDark, setIsDark] = useState<boolean>(() => {
        if (typeof window === 'undefined') return true;
        const saved = localStorage.getItem('theme');
        if (saved) return saved === 'dark';
        return window.matchMedia('(prefers-color-scheme: dark)').matches;
    });

    const handleThemeChange = (newDark: boolean) => {
        setIsDark(newDark);
        localStorage.setItem('theme', newDark ? 'dark' : 'light');
        if (newDark) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    };

    return (
        <div className="relative flex min-h-screen flex-col items-center justify-center bg-slate-100 px-4 py-6 dark:bg-slate-950 transition-colors duration-300">
            {/* Horní lišta s návratem na mapu a přepínačem tématu */}
            <div className="absolute top-0 left-0 right-0 flex items-center justify-between px-6 py-4">
                <Link
                    href="/"
                    className="flex items-center gap-2 text-sm font-medium text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white transition"
                >
                    <span>←</span>
                    <span>Zpět na mapu</span>
                </Link>

                <ThemeToggle isDark={isDark} onToggle={handleThemeChange} />
            </div>

            <div className="mb-6 text-center">
                <Link href="/">
                    <h1 className="text-3xl font-bold tracking-wide text-slate-900 dark:text-white">
                        Hvězdář
                    </h1>
                </Link>
            </div>

            {/* Formulářová karta */}
            <div className="w-full overflow-hidden rounded-2xl border border-slate-200 bg-white px-6 py-6 shadow-xl sm:max-w-md dark:border-slate-800 dark:bg-slate-900">
                {children}
            </div>
        </div>
    );
}