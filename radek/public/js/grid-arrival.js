// Normalized time within one car's portrait, displacement in world metres.
export function gridArrival(t, reduced = false) {
    if (reduced) return { offset: 0, smoke: 0 };
    const time = Math.max(0, Math.min(1, t));
    const remaining = Math.max(0, 1 - time / .8);
    return {
        offset: remaining ? -3.2 * remaining ** 2 : 0,
        smoke: .32 * Math.sin(Math.PI * time) ** 2 * (1 - time) * 2,
    };
}
