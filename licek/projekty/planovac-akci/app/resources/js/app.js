import Alpine from 'alpinejs';

// Živý odpočet do uzávěrky přihlášek (detail akce).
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

window.Alpine = Alpine;

Alpine.start();
