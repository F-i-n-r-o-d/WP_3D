// Track editor (F6–F8). The quick way: draw one line and the whole track is built from it
// (road, start, finish). The detailed way: paint cells with a round brush and set the start
// by dragging. The server checks the track again when it is saved (F9, N9).
// Works with mouse, touch and pen; Shift+drag with a brush draws a straight line.

import { CELL, FLAT_COLORS, drawTrack, pixelRatio } from './track.js';
import { generateTrack, isCircuit, trackFromLine } from './track-generator.js';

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

// True while the track has changes that are not saved yet; the page warns before leaving.
let dirty = false;

window.addEventListener('beforeunload', (event) => {
    if (!dirty) return;
    event.preventDefault();
});

function render() {
    const empty = cells.every((cell) => cell === '.');
    const track = { width: WIDTH, height: HEIGHT, cells: cells.join('') };
    // Plain grass has no start to show; the invitation to draw stands there instead.
    if (!empty) Object.assign(track, { start_x: start.x, start_y: start.y, start_angle: start.angle });
    image = drawTrack(track, box, ratio);
    field('invite').hidden = !empty;
    show();
}

/** The track plus what is under the pointer: the brush outline, a line preview or the new start arrow. */
function show(overlay) {
    ctx.drawImage(image, 0, 0);
    if (overlay) overlay();
}

// ---------- tools ----------

let tool = form.querySelector('input[name="tool"]:checked').value;
let surface = '#'; // the last surface picked; the fill tool uses it
let brush = 4; // radius in cells
const hints = {
    line: 'Nakresli celou trať jednou čarou. Skonči u začátku a bude z ní okruh. Nová čára nahradí starou.',
    start: 'Klikni na silnici, kde auta startují, a táhni ve směru jízdy.',
    F: 'Cíl stačí jedno políčko, ale široký cíl přes celou silnici vypadá lépe.',
    '.': 'Tráva maže. Auto, které na ni vjede, vypadne.',
    fill: 'Klikni do souvislé plochy, vyplní se poslední zvolenou plochou.',
};

function selectTool(value) {
    tool = value;
    if (value !== 'fill' && value !== 'start' && value !== 'line') surface = value;
    form.querySelector(`input[name="tool"][value="${CSS.escape(value)}"]`).checked = true;
    // A detail tool picked with a number key opens the list it lives in.
    if (value !== 'line') field('details').open = true;
    field('tool-hint').textContent = hints[value] ?? 'Táhni prstem nebo myší, štětec se přichytí k mřížce.';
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

/** Puts the cells back to the snapshot taken at pointerdown, keeping it as one undo step. */
function restore() {
    const snapshot = history[history.length - 1];
    if (!snapshot) return;
    cells = snapshot.cells.split('');
    render();
}

function undo() {
    const last = history.pop();
    if (!last) return;
    cells = last.cells.split('');
    start = last.start;
    dirty = true;
    render();
}

field('undo').addEventListener('click', undo);
field('clear').addEventListener('click', () => {
    if (!confirm('Opravdu vymazat celou trať?')) return;
    remember();
    cells.fill('.');
    dirty = true;
    render();
});

field('random').addEventListener('click', () => {
    remember();
    const track = generateTrack(WIDTH, HEIGHT, Math.floor(Math.random() * 1e9));
    cells = track.cells.split('');
    start = { x: track.start_x, y: track.start_y, angle: track.start_angle };
    dirty = true;
    render();
});

// ---------- painting ----------

/** Pointer position in cells (not rounded). */
function cellPosition(event) {
    const rect = canvas.getBoundingClientRect();
    return {
        x: ((event.clientX - rect.left) / rect.width) * WIDTH,
        y: ((event.clientY - rect.top) / rect.height) * HEIGHT,
    };
}

/** Calls `paint` for every cell whose centre is within the brush around (cx, cy). */
function brushCells(cx, cy, paint) {
    for (let y = Math.floor(cy - brush); y <= Math.ceil(cy + brush); y++) {
        for (let x = Math.floor(cx - brush); x <= Math.ceil(cx + brush); x++) {
            if (x < 0 || y < 0 || x >= WIDTH || y >= HEIGHT) continue;
            if (Math.hypot(x + 0.5 - cx, y + 0.5 - cy) > brush) continue;
            paint(x, y);
        }
    }
}

/** Paints the brush cells at (cx, cy) with the current surface. */
function stamp(cx, cy) {
    dirty = true;
    const g = image.getContext('2d');
    g.fillStyle = FLAT_COLORS[tool];
    brushCells(cx, cy, (x, y) => {
        cells[y * WIDTH + x] = tool;
        g.fillRect(x * px, y * px, px, px);
    });
}

/** Stamps every half cell between two pointer positions, so a fast stroke has no gaps. */
function strokeTo(from, to) {
    const steps = Math.max(1, Math.ceil(Math.hypot(to.x - from.x, to.y - from.y) * 2));
    for (let s = 1; s <= steps; s++) {
        stamp(from.x + ((to.x - from.x) * s) / steps, from.y + ((to.y - from.y) * s) / steps);
    }
}

/** Stamps one straight line from `from` to `to` (Shift+drag). */
function stampLine(from, to) {
    if (!from || !to) return;
    const steps = Math.max(1, Math.ceil(Math.hypot(to.x - from.x, to.y - from.y) * 2));
    for (let s = 0; s <= steps; s++) {
        stamp(from.x + ((to.x - from.x) * s) / steps, from.y + ((to.y - from.y) * s) / steps);
    }
}

/** A straight line drawn on top of the track while Shift+drag is in progress. */
function linePreview(from, to) {
    return () => {
        const steps = Math.max(1, Math.ceil(Math.hypot(to.x - from.x, to.y - from.y) * 2));
        const seen = new Set();
        ctx.fillStyle = FLAT_COLORS[tool];
        for (let s = 0; s <= steps; s++) {
            brushCells(from.x + ((to.x - from.x) * s) / steps, from.y + ((to.y - from.y) * s) / steps, (x, y) => {
                const index = y * WIDTH + x;
                if (seen.has(index)) return;
                seen.add(index);
                ctx.fillRect(x * px, y * px, px, px);
            });
        }
    };
}

/** Fills the 4-connected region of identical cells around (x, y) with the current surface. */
function fillFrom(x, y) {
    const from = cells[y * WIDTH + x];
    if (from === surface) return;
    const stack = [y * WIDTH + x];
    while (stack.length > 0) {
        const index = stack.pop();
        if (cells[index] !== from) continue;
        cells[index] = surface;
        const cx = index % WIDTH;
        const cy = (index - cx) / WIDTH;
        if (cx > 0) stack.push(index - 1);
        if (cx < WIDTH - 1) stack.push(index + 1);
        if (cy > 0) stack.push(index - WIDTH);
        if (cy < HEIGHT - 1) stack.push(index + WIDTH);
    }
    dirty = true;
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

// ---------- one line makes the track ----------

let line = null; // points of the line being drawn, in cells

/** The line so far as a road-wide stroke, its beginning, and a ring when the loop is about to close. */
function linePreviewOverlay() {
    return () => {
        const trace = () => {
            ctx.beginPath();
            line.forEach((point, i) => (i ? ctx.lineTo(point.x * px, point.y * px) : ctx.moveTo(point.x * px, point.y * px)));
        };
        ctx.lineJoin = 'round';
        ctx.lineCap = 'round';
        trace();
        ctx.strokeStyle = 'rgba(74, 78, 83, 0.9)';
        ctx.lineWidth = 7 * px;
        ctx.stroke();
        trace();
        ctx.strokeStyle = '#fff';
        ctx.lineWidth = 2 * ratio;
        ctx.stroke();

        const closing = isCircuit(line.map((point) => [point.x, point.y]));
        ctx.beginPath();
        ctx.arc(line[0].x * px, line[0].y * px, (closing ? 5 : 2.5) * px, 0, Math.PI * 2);
        if (closing) {
            ctx.strokeStyle = '#fff';
            ctx.lineWidth = 3 * ratio;
            ctx.stroke();
        } else {
            ctx.fillStyle = '#fff';
            ctx.fill();
        }
    };
}

/** The drawn line becomes the whole track; a line that is too short changes nothing. */
function finishLine() {
    const track = trackFromLine(WIDTH, HEIGHT, line.map((point) => [point.x, point.y]));
    line = null;
    if (!track) {
        field('tool-hint').textContent = 'Čára je moc krátká. Táhni ji přes větší kus plátna.';
        show();
        return;
    }
    remember();
    cells = track.cells.split('');
    start = { x: track.start_x, y: track.start_y, angle: track.start_angle };
    dirty = true;
    field('tool-hint').textContent = (track.closed
        ? 'Okruh je hotový: auta startují tam, kde jsi začal, a cíl je hned za startem po celém kole.'
        : 'Trať je hotová: start je na začátku čáry, cíl na konci.')
        + ' Nelíbí se? Nakresli novou čáru. Bláto, led nebo vodu přidáš v Detailech.';
    render();
}

let press = null;      // where the current stroke started, in cells
let last = null;       // last position of the current freehand stroke
let lineMode = false;  // Shift was held: paint a straight line from press to the pointer
let newStart = null;   // the start cell being placed

canvas.addEventListener('pointerdown', (event) => {
    if (event.button !== 0) return; // mouse, touch and pen tip only
    event.preventDefault();
    canvas.setPointerCapture(event.pointerId);
    const position = cellPosition(event);

    if (tool === 'line') {
        line = [position];
        show(linePreviewOverlay());
        return;
    }

    if (tool === 'fill') {
        const x = Math.floor(position.x), y = Math.floor(position.y);
        if (x < 0 || y < 0 || x >= WIDTH || y >= HEIGHT || cells[y * WIDTH + x] === surface) return;
        remember();
        fillFrom(x, y);
        render();
        return;
    }

    remember();
    press = position;
    if (tool === 'start') {
        newStart = { x: Math.floor(position.x), y: Math.floor(position.y) };
        show(startArrow(newStart, start.angle));
        return;
    }
    lineMode = event.shiftKey;
    last = position;
    if (lineMode) {
        show(linePreview(press, position));
    } else {
        stamp(position.x, position.y);
        show(brushOutline(position));
    }
});

canvas.addEventListener('pointermove', (event) => {
    const position = cellPosition(event);
    if (line) {
        const before = line[line.length - 1];
        if (Math.hypot(position.x - before.x, position.y - before.y) >= 0.5) line.push(position);
        show(linePreviewOverlay());
    } else if (newStart) {
        const dx = position.x - (newStart.x + 0.5);
        const dy = position.y - (newStart.y + 0.5);
        const angle = Math.hypot(dx, dy) > 1 ? Math.atan2(dy, dx) : start.angle;
        show(startArrow(newStart, angle));
    } else if (press) {
        if (event.shiftKey !== lineMode) {
            if (event.shiftKey) {
                restore(); // drop the freehand part, the line starts from the press point
                lineMode = true;
            } else {
                stampLine(press, last); // the line so far becomes part of this stroke
                lineMode = false;
            }
        }
        if (lineMode) {
            show(linePreview(press, position));
        } else {
            strokeTo(last, position);
            last = position;
            show(brushOutline(position));
        }
    } else if (tool !== 'start' && tool !== 'fill' && tool !== 'line') {
        show(brushOutline(position));
    }
});

function finishStroke(position) {
    if (line) {
        finishLine();
    } else if (newStart) {
        const dx = position.x - (newStart.x + 0.5);
        const dy = position.y - (newStart.y + 0.5);
        if (Math.hypot(dx, dy) > 1) start.angle = Math.round(Math.atan2(dy, dx) * 1000) / 1000;
        start.x = newStart.x;
        start.y = newStart.y;
        newStart = null;
        dirty = true;
        render();
    } else if (press) {
        if (lineMode) stampLine(press, position);
        press = null;
        last = null;
        lineMode = false;
        render();
    }
}

canvas.addEventListener('pointerup', (event) => finishStroke(cellPosition(event)));
canvas.addEventListener('pointercancel', () => finishStroke(last ?? press ?? { x: 0, y: 0 }));
canvas.addEventListener('pointerleave', () => { if (!press && !newStart) show(); });

// ---------- keyboard ----------

const toolKeys = ['#', 'm', 'i', 'w', 'b', 'F', '.', 'start', 'fill'];

document.addEventListener('keydown', (event) => {
    if (event.target.closest?.('input[type="text"]')) return;
    if ((event.ctrlKey || event.metaKey) && event.key === 'z') {
        event.preventDefault();
        undo();
    } else if (/^[1-9]$/.test(event.key)) {
        selectTool(toolKeys[Number(event.key) - 1]);
    } else if (event.key === '0') {
        selectTool('line');
    }
});

// ---------- save ----------

form.addEventListener('submit', () => {
    dirty = false;
    field('cells').value = cells.join('');
    field('start-x').value = start.x;
    field('start-y').value = start.y;
    field('start-angle').value = start.angle;
});

render();
selectTool(tool);
