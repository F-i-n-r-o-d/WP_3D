// Track editor (F6–F8): paint cells with a round brush, set the start by dragging.
// The server checks the track again when it is saved (F9, N9).

import { CELL, FLAT_COLORS, drawTrack, pixelRatio } from './track.js';

const form = document.querySelector('[data-editor]');
const WIDTH = 160;
const HEIGHT = 100;
const UNDO_LIMIT = 50;

const field = (name) => form.querySelector(`[data-${name}]`);
let cells = field('cells').value.split('');
let start = {
    x: Number(field('start-x').value),
    y: Number(field('start-y').value),
    angle: Number(field('start-angle').value),
};

// ---------- canvas ----------

const ratio = pixelRatio();
const px = CELL * ratio; // device pixels per cell
const box = { x: 0, y: 0, width: WIDTH, height: HEIGHT };
const canvas = field('canvas');
canvas.width = WIDTH * px;
canvas.height = HEIGHT * px;
const ctx = canvas.getContext('2d');

// What the track looks like now. The nice version is drawn after each stroke;
// during a stroke the painted cells are added to it as plain squares, which is fast.
let image = null;

function render() {
    const track = { width: WIDTH, height: HEIGHT, cells: cells.join(''), start_x: start.x, start_y: start.y, start_angle: start.angle };
    image = drawTrack(track, box, ratio);
    show();
}

/** The track plus what is under the mouse: the brush outline or the new start arrow. */
function show(overlay) {
    ctx.drawImage(image, 0, 0);
    if (overlay) overlay();
}

// ---------- tools ----------

let tool = '#';
let brush = 4; // radius in cells
const hints = {
    start: 'Klikni na silnici, kde auta startují, a táhni ve směru jízdy.',
    F: 'Cíl stačí jedno políčko, ale široký cíl přes celou silnici vypadá lépe.',
    '.': 'Tráva maže. Auto, které na ni vjede, vypadne.',
};

function selectTool(value) {
    tool = value;
    form.querySelector(`input[name="tool"][value="${CSS.escape(value)}"]`).checked = true;
    field('tool-hint').textContent = hints[value] ?? 'Táhni myší, štětec se přichytí k mřížce.';
}

form.querySelectorAll('input[name="tool"]').forEach((input) => {
    input.addEventListener('change', () => selectTool(input.value));
});

field('brush').addEventListener('input', (event) => {
    brush = Number(event.target.value);
    field('brush-value').textContent = brush;
});

// ---------- undo ----------

const history = [];

function remember() {
    history.push({ cells: cells.join(''), start: { ...start } });
    if (history.length > UNDO_LIMIT) history.shift();
}

function undo() {
    const last = history.pop();
    if (!last) return;
    cells = last.cells.split('');
    start = last.start;
    render();
}

field('undo').addEventListener('click', undo);
field('clear').addEventListener('click', () => {
    if (!confirm('Opravdu vymazat celou trať?')) return;
    remember();
    cells.fill('.');
    render();
});

// ---------- painting ----------

/** Mouse position in cells (not rounded). */
function cellPosition(event) {
    const rect = canvas.getBoundingClientRect();
    return {
        x: ((event.clientX - rect.left) / rect.width) * WIDTH,
        y: ((event.clientY - rect.top) / rect.height) * HEIGHT,
    };
}

/** Every cell whose centre is within `brush` of (cx, cy) gets the tool's type. */
function stamp(cx, cy) {
    const g = image.getContext('2d');
    g.fillStyle = FLAT_COLORS[tool];
    for (let y = Math.floor(cy - brush); y <= Math.ceil(cy + brush); y++) {
        for (let x = Math.floor(cx - brush); x <= Math.ceil(cx + brush); x++) {
            if (x < 0 || y < 0 || x >= WIDTH || y >= HEIGHT) continue;
            if (Math.hypot(x + 0.5 - cx, y + 0.5 - cy) > brush) continue;
            cells[y * WIDTH + x] = tool;
            g.fillRect(x * px, y * px, px, px);
        }
    }
}

/** Stamps every half cell between two mouse positions, so a fast stroke has no gaps. */
function strokeTo(from, to) {
    const steps = Math.max(1, Math.ceil(Math.hypot(to.x - from.x, to.y - from.y) * 2));
    for (let s = 1; s <= steps; s++) {
        stamp(from.x + ((to.x - from.x) * s) / steps, from.y + ((to.y - from.y) * s) / steps);
    }
}

function brushOutline(position) {
    return () => {
        ctx.beginPath();
        ctx.arc(position.x * px, position.y * px, brush * px, 0, Math.PI * 2);
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.8)';
        ctx.lineWidth = ratio;
        ctx.stroke();
    };
}

function startArrow(cell, angle) {
    return () => {
        const x = (cell.x + 0.5) * px, y = (cell.y + 0.5) * px;
        ctx.beginPath();
        ctx.moveTo(x, y);
        ctx.lineTo(x + Math.cos(angle) * 6 * px, y + Math.sin(angle) * 6 * px);
        ctx.strokeStyle = '#FFD400';
        ctx.lineWidth = 2 * ratio;
        ctx.stroke();
    };
}

let last = null;        // last mouse position of the current stroke
let newStart = null;    // the start cell being placed

canvas.addEventListener('pointerdown', (event) => {
    canvas.setPointerCapture(event.pointerId);
    const position = cellPosition(event);
    remember();
    if (tool === 'start') {
        newStart = { x: Math.floor(position.x), y: Math.floor(position.y) };
        show(startArrow(newStart, start.angle));
        return;
    }
    last = position;
    stamp(position.x, position.y);
    show(brushOutline(position));
});

canvas.addEventListener('pointermove', (event) => {
    const position = cellPosition(event);
    if (newStart) {
        const dx = position.x - (newStart.x + 0.5);
        const dy = position.y - (newStart.y + 0.5);
        const angle = Math.hypot(dx, dy) > 1 ? Math.atan2(dy, dx) : start.angle;
        show(startArrow(newStart, angle));
    } else if (last) {
        strokeTo(last, position);
        last = position;
        show(brushOutline(position));
    } else if (tool !== 'start') {
        show(brushOutline(position));
    }
});

function finishStroke(event) {
    if (newStart) {
        const position = cellPosition(event);
        const dx = position.x - (newStart.x + 0.5);
        const dy = position.y - (newStart.y + 0.5);
        if (Math.hypot(dx, dy) > 1) start.angle = Math.round(Math.atan2(dy, dx) * 1000) / 1000;
        start.x = newStart.x;
        start.y = newStart.y;
        newStart = null;
        render();
    } else if (last) {
        last = null;
        render();
    }
}

canvas.addEventListener('pointerup', finishStroke);
canvas.addEventListener('pointercancel', finishStroke);
canvas.addEventListener('pointerleave', () => { if (!last && !newStart) show(); });

// ---------- keyboard ----------

const toolKeys = ['#', 'm', 'i', 'w', 'b', 'F', '.', 'start'];

document.addEventListener('keydown', (event) => {
    if (event.target.matches('input[type="text"]')) return;
    if ((event.ctrlKey || event.metaKey) && event.key === 'z') {
        event.preventDefault();
        undo();
    } else if (/^[1-8]$/.test(event.key)) {
        selectTool(toolKeys[Number(event.key) - 1]);
    }
});

// ---------- save ----------

form.addEventListener('submit', () => {
    field('cells').value = cells.join('');
    field('start-x').value = start.x;
    field('start-y').value = start.y;
    field('start-angle').value = start.angle;
});

render();
