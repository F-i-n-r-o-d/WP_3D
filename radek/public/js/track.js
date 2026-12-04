// Draws a track grid on a canvas. Used by the run page and the track previews.
// Cells: . grass, # road, m mud, i ice, w water, b bridge, F finish (docs/plan.md).

export const CELL = 6; // pixels per track cell in the drawing

// Grass is --grass in app.css; the rest are listed in DESIGN.md.
const cellColors = { '.': '#3A3D41', '#': '#55595E', m: '#6B5A45', i: '#7C8C96', w: '#2D4A63', b: '#6A6E73' };
const EDGE = '#E10600';
const drivable = (cell) => cell !== '.' && cell !== 'w';

/** The part of the grid with road in it, plus a margin, so a small track is not tiny. */
export function trackBox(track, margin = 4) {
    const cellAt = (x, y) => track.cells[y * track.width + x];
    let x0 = track.width, y0 = track.height, x1 = 0, y1 = 0;
    for (let y = 0; y < track.height; y++) {
        for (let x = 0; x < track.width; x++) {
            if (cellAt(x, y) !== '.') {
                x0 = Math.min(x0, x); y0 = Math.min(y0, y);
                x1 = Math.max(x1, x); y1 = Math.max(y1, y);
            }
        }
    }
    x0 = Math.max(0, x0 - margin); y0 = Math.max(0, y0 - margin);
    x1 = Math.min(track.width - 1, x1 + margin); y1 = Math.min(track.height - 1, y1 + margin);
    return { x: x0, y: y0, width: x1 - x0 + 1, height: y1 - y0 + 1 };
}

/** Returns a new canvas with the track drawn on it, `scale` device pixels per CSS pixel. */
export function drawTrack(track, box, scale) {
    const cellAt = (x, y) => track.cells[y * track.width + x];
    const image = document.createElement('canvas');
    image.width = box.width * CELL * scale;
    image.height = box.height * CELL * scale;
    const g = image.getContext('2d');
    g.scale(scale, scale);
    g.translate(-box.x * CELL, -box.y * CELL);

    for (let y = box.y; y < box.y + box.height; y++) {
        for (let x = box.x; x < box.x + box.width; x++) {
            const cell = cellAt(x, y);
            g.fillStyle = cell === 'F' ? ((x + y) % 2 ? '#FFFFFF' : '#111111') : cellColors[cell];
            g.fillRect(x * CELL, y * CELL, CELL, CELL);
        }
    }

    // Red edge wherever a drivable cell touches grass or water.
    g.strokeStyle = EDGE;
    g.lineWidth = 1.5;
    g.beginPath();
    for (let y = box.y; y < box.y + box.height; y++) {
        for (let x = box.x; x < box.x + box.width; x++) {
            const here = drivable(cellAt(x, y));
            if (x + 1 < track.width && here !== drivable(cellAt(x + 1, y))) {
                g.moveTo((x + 1) * CELL, y * CELL);
                g.lineTo((x + 1) * CELL, (y + 1) * CELL);
            }
            if (y + 1 < track.height && here !== drivable(cellAt(x, y + 1))) {
                g.moveTo(x * CELL, (y + 1) * CELL);
                g.lineTo((x + 1) * CELL, (y + 1) * CELL);
            }
        }
    }
    g.stroke();

    return image;
}

export const pixelRatio = () => Math.min(2, window.devicePixelRatio || 1);

/** Every <canvas data-track='{"width":..,"height":..,"cells":".."}'> on the page gets its track. */
export function drawPreviews() {
    for (const canvas of document.querySelectorAll('canvas[data-track]')) {
        const track = JSON.parse(canvas.dataset.track);
        const box = trackBox(track);
        const image = drawTrack(track, box, pixelRatio());
        canvas.width = image.width;
        canvas.height = image.height;
        canvas.getContext('2d').drawImage(image, 0, 0);
    }
}
