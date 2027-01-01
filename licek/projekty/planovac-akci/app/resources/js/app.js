import Alpine from 'alpinejs';

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// Živý odpočet (detail akce, lišta „Tvoje další akce“).
Alpine.data('countdown', (iso) => ({
    text: '',
    start() {
        const target = new Date(iso).getTime();
        const tick = () => {
            let s = Math.max(0, Math.floor((target - Date.now()) / 1000));
            const d = Math.floor(s / 86400); s %= 86400;
            const h = Math.floor(s / 3600); s %= 3600;
            const m = Math.floor(s / 60); s %= 60;
            const pad = (n) => String(n).padStart(2, '0');
            this.text = (d ? d + ' d ' : '') + pad(h) + ':' + pad(m) + ':' + pad(s);
        };
        tick();
        setInterval(tick, 1000);
    },
}));

// Nadpis, který se dopíše po písmenech.
Alpine.data('typewriter', (word) => ({
    shown: '',
    start() {
        if (reducedMotion()) { this.shown = word; return; }
        let i = 0;
        const timer = setInterval(() => {
            this.shown = word.slice(0, ++i);
            if (i >= word.length) clearInterval(timer);
        }, 110);
    },
}));

// Denní a noční režim, volba se pamatuje v prohlížeči.
Alpine.data('nightMode', () => ({
    night: document.documentElement.classList.contains('night'),
    toggle() {
        this.night = !this.night;
        document.documentElement.classList.toggle('night', this.night);
        try { localStorage.setItem('prijdu-night', this.night ? '1' : ''); } catch (e) { /* soukromé okno */ }
    },
}));

// Pár barevných pixelů po úspěšné akci (přihlášení, check-in).
window.pixelBurst = (el) => {
    if (!el || reducedMotion()) return;
    const r = el.getBoundingClientRect();
    const colors = ['#E4572E', '#F4C542', '#2E9E6B', '#3D6FD9'];
    for (let i = 0; i < 16; i++) {
        const bit = document.createElement('i');
        bit.className = 'px-bit';
        bit.style.cssText = `left:${r.left + r.width / 2}px;top:${r.top + r.height / 2}px;background:${colors[i % 4]};`
            + `--dx:${Math.round((Math.random() - 0.5) * 260)}px;--dy:${Math.round(-30 - Math.random() * 130)}px`;
        document.body.appendChild(bit);
        setTimeout(() => bit.remove(), 700);
    }
};

window.Alpine = Alpine;

Alpine.start();

// Úspěšná hláška oslaví pixely a zůstatek v liště poskočí.
document.addEventListener('DOMContentLoaded', () => {
    const flash = document.querySelector('[data-celebrate]');
    if (!flash) return;
    window.pixelBurst(flash);
    document.querySelector('[data-balance]')?.classList.add('px-bump');
});
