// Grid position and tangent (radians) sampled from each imported circuit's
// Catmull-Rom centreline near 7%, 42% and 78%. Independent of how far the AI got.
export const photoSpots = {
    'monaco': [[129.74, 8.02, -0.037], [40.32, 101.40, 2.994], [10.98, 109.50, -1.272]],
    'silverstone': [[193.69, 38.32, 1.320], [65.34, 311.69, -2.288], [142.05, 99.71, -2.405]],
    'spa': [[106.04, 29.45, 0.635], [187.02, 408.18, -1.614], [52.31, 300.12, -0.619]],
    'monza-gp': [[23.23, 199.62, -1.484], [257.21, 44.01, 1.469], [60.20, 373.86, 1.674]],
    'suzuka': [[395.95, 182.65, 0.905], [167.27, 37.55, -1.618], [136.50, 94.46, 0.299]],
    'nordschleife': [[99.58, 798.53, -2.259], [439.26, 73.92, -1.644], [900.29, 635.14, 2.601]],
    'baku': [[401.30, 25.66, -1.986], [121.82, 186.24, -1.904], [148.53, 200.04, -0.655]],
    'red-bull-ring': [[115.87, 164.62, 2.889], [115.88, 19.89, 0.145], [186.91, 79.27, -0.018]],
    'zandvoort': [[55.95, 25.23, -1.172], [201.92, 87.02, 1.327], [52.46, 115.96, 1.397]],
    'imola': [[176.11, 19.37, 3.104], [80.09, 188.74, -0.117], [324.66, 64.72, -0.777]],
    'bahrain': [[15.49, 42.99, -1.535], [67.58, 97.50, -1.401], [118.70, 191.35, 2.634]],
};

export const introSeconds = 12;

// -1 is the establishing flyover, 0 the route, 1–3 the car portraits.
const cuts = [0, 2.5, 5, 7.25, 9.5, introSeconds];
export function introShot(seconds) {
    if (seconds >= introSeconds) return null;
    const end = cuts.findIndex(time => time > Math.max(0, seconds));
    const start = cuts[end - 1];
    const t = (Math.max(0, seconds) - start) / (cuts[end] - start);
    return { index: end - 2, progress: t * t * (3 - 2 * t) };
}

// A close overhead view needs more detail than the tiny moving replay markers.
export function drawPortrait(ctx, angle, livery) {
    const hex = color => '#' + color.toString(16).padStart(6, '0');
    const paint = hex(livery.paint);
    const stripe = hex(livery.accent);
    const carbon = '#10151d';
    function panel(color, x, y, w, h, radius = 0) {
        ctx.fillStyle = color;
        ctx.beginPath();
        ctx.roundRect(x, y, w, h, radius);
        ctx.fill();
    }
    ctx.save();
    ctx.rotate(angle);
    panel('#0007', -7.3, -3, 15, 6.7, 2);
    panel(carbon, -7, -3, 14.5, 6, 1.8);
    panel(paint, -6.9, -3, 14, 6, 1.65);
    panel(stripe, -6.8, -.45, 13.8, .9);
    panel('#173349', -4, -2.35, 7.7, 4.7, 1.5);
    panel(paint, -2.3, -1.87, 3.9, 3.74, .6);
    panel(stripe, -2.3, -.45, 3.9, .9);
    for (const side of [-1, 1]) {
        panel(carbon, 1, side * 3.1 - .3, .9, .6, .2);
        panel('#faffff', 5.3, side * 1.9 - .48, 1.2, .96, .45);
        panel('#ff3321', -6.9, side * 1.65 - .8, .45, 1.6, .2);
        panel(carbon, -6.5, side * 2.95 - .2, 1.5, .4);
    }
    panel(carbon, -6.3, -3, 1, 6);
    ctx.restore();
}
