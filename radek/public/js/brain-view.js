// Draws the neural network of one car: line width is the weight, line brightness is how much
// signal flows through it right now. The weights come from the genome, the live values from
// the server's trace (one row per path point: inputs, hidden neurons, outputs).

const INPUT_LABELS = ['60° vlevo', '30° vlevo', 'vpřed', '30° vpravo', '60° vpravo', 'rychlost', 'přilnavost', 'sklon'];
const OUTPUTS = 2;

/**
 * How many inputs a brain has, read from its genome (NeuralNetwork.php layout): inputs×hidden
 * weights, hidden biases, hidden×outputs weights, output biases.
 */
export function inputCount(genomeLength, hidden) {
    return (genomeLength - OUTPUTS - hidden * (OUTPUTS + 1)) / hidden;
}
const COLORS = { positive: '#F4F5F6', negative: '#E10600', node: '#1A1D21', ring: 'rgba(255,255,255,.35)', text: '#9AA1A8' };

function mix(from, to, t) {
    const parse = (hex) => [1, 3, 5].map((k) => parseInt(hex.slice(k, k + 2), 16));
    const a = parse(from);
    const b = parse(to);
    return `rgb(${a.map((v, k) => Math.round(v + (b[k] - v) * Math.max(0, Math.min(1, t)))).join(',')})`;
}

/**
 * @param canvas  sized by CSS; the drawing follows its size
 * @param row     one trace row: the inputs, `hidden` hidden values, 2 outputs
 * @param brain   {hidden, genome} from the replay
 */
export function drawBrain(canvas, row, brain) {
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const width = canvas.clientWidth;
    const height = canvas.clientHeight;
    if (!width) return;
    if (canvas.width !== Math.round(width * dpr) || canvas.height !== Math.round(height * dpr)) {
        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
    }
    const ctx = canvas.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, width, height);

    const N = brain.hidden, O = OUTPUTS, genome = brain.genome, I = inputCount(genome.length, N);
    const inputs = row.slice(0, I), hidden = row.slice(I, I + N), outputs = row.slice(I + N, I + N + O);
    const left = 78, right = 64, pad = 12;
    const xs = [left, left + (width - left - right) / 2, width - right];
    const column = (count, spread = 1) => Array.from({ length: count }, (_, k) => {
        const span = (height - 2 * pad) * spread;
        return count === 1 ? height / 2 : height / 2 - span / 2 + (span * k) / (count - 1);
    });
    const yIn = column(I), yHid = column(N), yOut = column(O, 0.45);

    const edge = (x1, y1, x2, y2, weight, value) => {
        ctx.strokeStyle = weight >= 0 ? COLORS.positive : COLORS.negative;
        ctx.globalAlpha = 0.1 + 0.9 * Math.min(1, Math.abs(weight * value));
        ctx.lineWidth = 0.6 + 2.4 * Math.min(1, Math.abs(weight) / 2);
        ctx.beginPath();
        ctx.moveTo(x1, y1);
        ctx.bezierCurveTo((x1 + x2) / 2, y1, (x1 + x2) / 2, y2, x2, y2);
        ctx.stroke();
    };
    // Genome layout (NeuralNetwork.php): input→hidden weights, hidden biases, hidden→output weights, output biases.
    for (let n = 0; n < N; n++) for (let i = 0; i < I; i++) edge(xs[0], yIn[i], xs[1], yHid[n], genome[n * I + i], inputs[i]);
    const outputWeights = I * N + N;
    for (let k = 0; k < O; k++) for (let n = 0; n < N; n++) edge(xs[1], yHid[n], xs[2], yOut[k], genome[outputWeights + k * N + n], hidden[n]);
    ctx.globalAlpha = 1;

    const node = (x, y, value, radius) => {
        ctx.fillStyle = mix(COLORS.node, value >= 0 ? COLORS.positive : COLORS.negative, Math.abs(value));
        ctx.beginPath();
        ctx.arc(x, y, radius, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = COLORS.ring;
        ctx.lineWidth = 1.2;
        ctx.stroke();
    };
    yIn.forEach((y, i) => node(xs[0], y, inputs[i], 5.5));
    yHid.forEach((y, n) => node(xs[1], y, hidden[n], 6.5));
    yOut.forEach((y, k) => node(xs[2], y, outputs[k], 8));

    ctx.font = '600 10.5px Archivo, sans-serif';
    ctx.fillStyle = COLORS.text;
    ctx.textBaseline = 'middle';
    ctx.textAlign = 'right';
    yIn.forEach((y, i) => ctx.fillText(INPUT_LABELS[i], xs[0] - 10, y));
    ctx.textAlign = 'left';
    ctx.fillText('zatáčení', xs[2] + 12, yOut[0]);
    ctx.fillText('tempo', xs[2] + 12, yOut[1]);
}

const number = (value, digits = 0) => Number(value).toLocaleString('cs-CZ', { minimumFractionDigits: digits, maximumFractionDigits: digits });

/** The two outputs in words: "vlevo 0,48", "plyn 96 %", "brzda 20 %". */
export function steerText(value) {
    return Math.abs(value) < 0.04 ? 'rovně' : `${value < 0 ? 'vlevo' : 'vpravo'} ${number(Math.abs(value), 2)}`;
}

export function throttleText(value) {
    return value >= 0 ? `plyn ${number(value * 100)} %` : `brzda ${number(-value * 100)} %`;
}
