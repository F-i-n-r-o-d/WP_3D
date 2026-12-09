import React, { ReactNode } from 'react';

interface ControlToggleProps {
    onClick: () => void;
    title: string;
    isActive?: boolean;
    hasIndicator?: boolean;
    children: ReactNode;
    className?: string;
}

export default function ControlToggle({
    onClick,
    title,
    isActive = false,
    hasIndicator = false,
    children,
    className = '',
}: ControlToggleProps) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`relative p-2 rounded-xl transition-all duration-300 border focus:outline-none focus:ring-2 focus:ring-indigo-500 flex items-center justify-center w-10 h-10 ${
                isActive
                    ? 'bg-amber-500/10 text-amber-500 border-amber-500/40 shadow-sm dark:bg-amber-400/10 dark:text-amber-400 dark:border-amber-400/40'
                    : 'bg-white/80 hover:bg-slate-100/90 text-slate-500 border-slate-200 dark:bg-slate-800/80 dark:hover:bg-slate-700/80 dark:text-slate-400 dark:border-slate-700'
            } ${className}`}
            title={title}
            aria-label={title}
        >
            {children}
        </button>
    );
}