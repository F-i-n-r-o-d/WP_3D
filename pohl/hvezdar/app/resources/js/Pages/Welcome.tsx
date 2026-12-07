import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { PageProps } from '@/types';
import NightSkyMap from '@/Components/NightSkyMap';
import ThemeToggle from '@/Components/ThemeToggle';

export default function Welcome({ auth }: PageProps<{ laravelVersion: string; phpVersion: string }>) {
    // Výchozí stav tématu (shodný s ThemeToggle)
    const [isDark, setIsDark] = useState<boolean>(() => {
        if (typeof window === 'undefined') return true;
        const saved = localStorage.getItem('theme');
        if (saved) return saved === 'dark';
        return window.matchMedia('(prefers-color-scheme: dark)').matches;
    });

    return (
        <>
            <Head title="Pod hvězdami - Průvodce noční oblohou" />

            <div className="flex flex-col h-screen w-screen bg-slate-100 dark:bg-slate-950 text-slate-900 dark:text-white transition-colors duration-300 overflow-hidden">
                {/* Horní nav */}
                <header className="flex items-center justify-between px-6 py-3 bg-white/90 dark:bg-slate-900/90 backdrop-blur border-b border-slate-200 dark:border-slate-800 z-10 transition-colors duration-300">
                    <div className="flex items-center gap-3">
                        <span className="text-2xl">✨</span>
                        <div>
                            <h1 className="text-lg font-bold tracking-wide text-slate-900 dark:text-white">Pod hvězdami</h1>
                            <p className="text-xs text-slate-500 dark:text-slate-400">Atlas noční oblohy v ČR</p>
                        </div>
                    </div>

                    <div className="flex items-center gap-4">
                        {/* Přepínač motivu (Sun/Moon) */}
                        <ThemeToggle onToggle={setIsDark} />

                        <nav className="flex items-center gap-3">
                            {auth.user ? (
                                <Link
                                    href={route('dashboard')}
                                    className="px-4 py-2 text-sm font-medium text-white transition rounded-lg bg-indigo-600 hover:bg-indigo-500 shadow-sm"
                                >
                                    Můj účet ({auth.user.name})
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={route('login')}
                                        className="px-3 py-1.5 text-sm font-medium text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition"
                                    >
                                        Přihlásit se
                                    </Link>
                                    <Link
                                        href={route('register')}
                                        className="px-3.5 py-1.5 text-sm font-medium text-white transition rounded-lg bg-indigo-600 hover:bg-indigo-500 shadow-sm"
                                    >
                                        Registrace
                                    </Link>
                                </>
                            )}
                        </nav>
                    </div>
                </header>

                {/* Celoobrazovková interaktivní mapa */}
                <main className="flex-1 relative w-full h-full">
                    <NightSkyMap isDark={isDark} />
                </main>
            </div>
        </>
    );
}