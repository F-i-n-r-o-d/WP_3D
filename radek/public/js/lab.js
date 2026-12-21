// The training lab: the form of a new run. It draws the network that the chosen numbers make
// and the curve of the chosen activation function, shows what the budget means, and hides the
// fields that the chosen optimizer does not use. Nothing here trains: the server does.

const form = document.querySelector('[data-lab]');
const INPUTS = Number(form.dataset.inputs);
const OUTPUTS = Number(form.dataset.outputs);
const INPUT_NAMES = ['60° vlevo', '30° vlevo', 'vpřed', '30° vpravo', '60° vpravo', 'rychlost', 'přilnavost', 'sklon'];
const OUTPUT_NAMES = ['zatáčení', 'tempo'];

// The same four functions as NeuralNetwork::activate() in PHP, here only to draw their curves.
const ACTIVATIONS = {
    tanh: { f: Math.tanh, formula: 'tanh(x)', low: -1.2, high: 1.2 },
    relu: { f: (x) => Math.max(0, x), formula: 'max(0, x)', low: -0.6, high: 4 },
    silu: { f: (x) => x / (1 + Math.exp(-x)), formula: 'x · sigmoid(x)', low: -0.6, high: 4 },
    sigmoid: { f: (x) => 1 / (1 + Math.exp(-x)), formula: '1 / (1 + e⁻ˣ)', low: -0.2, high: 1.2 },
};

const fmt = (value, digits = 0) => Number(value).toLocaleString('cs-CZ', { minimumFractionDigits: digits, maximumFractionDigits: digits });
const clamp = (value, low, high) => Math.max(low, Math.min(high, value));
const number = (name, low, high) => clamp(Number(form.elements[name].value) || low, low, high);
const chosen = (name) => form.elements[name].value;

/** The network as three columns of dots with every connection between neighbouring columns. */
function drawNet() {
    const hidden = number('hidden_size', 4, 10);
    const W = 360, H = 230, xs = [96, 190, 284];
    const column = (count) => Array.from({ length: count }, (_, i) => 24 + (i + 0.5) * ((H - 48) / count));
    const layers = [column(INPUTS), column(hidden), column(OUTPUTS)];

    let lines = '';
    for (let l = 0; l < 2; l++) {
        for (const from of layers[l]) {
            for (const to of layers[l + 1]) lines += `<line x1="${xs[l]}" y1="${from}" x2="${xs[l + 1]}" y2="${to}"/>`;
        }
    }
    const dots = layers.map((ys, l) => ys.map((y) => `<circle class="${l === 1 ? 'is-hidden' : ''}" cx="${xs[l]}" cy="${y}" r="${l === 1 ? 7 : 5}"/>`).join('')).join('');
    const labels = layers[0].map((y, i) => `<text x="${xs[0] - 12}" y="${y + 4}" text-anchor="end">${INPUT_NAMES[i] ?? ''}</text>`).join('')
        + layers[2].map((y, i) => `<text x="${xs[2] + 12}" y="${y + 4}">${OUTPUT_NAMES[i] ?? ''}</text>`).join('');

    document.querySelector('[data-net]').innerHTML
        = `<svg class="lab-net" viewBox="0 0 ${W} ${H}" role="img" aria-label="Síť: ${INPUTS} vstupů, ${hidden} skrytých neuronů, ${OUTPUTS} výstupy"><g class="lab-net-lines">${lines}</g>${dots}${labels}</svg>`;

    const weights = INPUTS * hidden + hidden + hidden * OUTPUTS + OUTPUTS;
    document.querySelector('[data-weights]').textContent
        = `${INPUTS} × ${hidden} vah + ${hidden} prahů + ${hidden} × ${OUTPUTS} vah + ${OUTPUTS} prahy = ${weights} čísel. To je genom jednoho auta: učení hledá jejich nejlepší hodnoty.`;
}

/** The chosen activation function for sums from −4 to 4. */
function drawCurve() {
    const name = chosen('activation');
    const { f, formula, low, high } = ACTIVATIONS[name] ?? ACTIVATIONS.tanh;
    const W = 360, H = 130, left = 12, right = 12, top = 10, bottom = 22;
    const x = (v) => left + ((v + 4) / 8) * (W - left - right);
    const y = (v) => top + ((high - v) / (high - low)) * (H - top - bottom);

    let path = '';
    for (let i = 0; i <= 80; i++) {
        const v = -4 + i / 10;
        path += `${i ? 'L' : 'M'}${x(v).toFixed(1)},${y(f(v)).toFixed(1)} `;
    }

    document.querySelector('[data-curve-title]').textContent = `Aktivace: ${formula}`;
    document.querySelector('[data-curve]').innerHTML
        = `<svg class="lab-curve" viewBox="0 0 ${W} ${H}" role="img" aria-label="Křivka aktivační funkce ${name}">`
        + `<line class="lab-axis" x1="${left}" x2="${W - right}" y1="${y(0)}" y2="${y(0)}"/><line class="lab-axis" x1="${x(0)}" x2="${x(0)}" y1="${top}" y2="${H - bottom}"/>`
        + `<path d="${path}"/>`
        + `<text x="${left}" y="${H - 5}">−4</text><text x="${x(0)}" y="${H - 5}" text-anchor="middle">součet vstupů neuronu</text><text x="${W - right}" y="${H - 5}" text-anchor="end">4</text>`
        + `<text x="${x(0) + 6}" y="${y(1) + 4}">1</text></svg>`;
}

/** What the budget means in drives and in computing time. */
function showRecipe() {
    const cars = number('population_size', 10, 1000);
    const epochs = number('epochs', 10, 1000);
    // Measured on the development laptop: 1000 cars take about 1.4 s per epoch with the score table.
    const perEpoch = cars * 0.0014;
    const total = perEpoch * epochs;
    const time = total < 90 ? `${fmt(Math.max(1, total))} s` : `${fmt(total / 60)} min`;
    document.querySelector('[data-recipe]').innerHTML
        = `<b>${fmt(cars)}</b> aut × <b>${fmt(epochs)}</b> epoch = <b>${fmt(cars * epochs)}</b> jízd. `
        + `Jedna epocha se počítá asi ${fmt(perEpoch, perEpoch < 10 ? 1 : 0)} s, celý rozpočet kolem ${time}.`;
}

/** A block of fields is shown only for the optimizers named in its data-for. */
function showFields() {
    const optimizer = chosen('optimizer');
    for (const block of form.querySelectorAll('[data-for]')) {
        block.hidden = !block.dataset.for.split(' ').includes(optimizer);
        if (!block.hidden) continue;
        // A hidden field still travels with the form, so it must not hold a value the browser
        // would refuse without being able to show where.
        for (const input of block.querySelectorAll('input[type=number]')) {
            if (!input.checkValidity()) input.value = input.defaultValue;
        }
    }
}

function refresh() {
    drawNet();
    drawCurve();
    showRecipe();
    showFields();
}

// The quick choices only fill the number field they belong to.
for (const group of form.querySelectorAll('[data-presets]')) {
    group.addEventListener('click', (event) => {
        const value = event.target.closest('[data-value]')?.dataset.value;
        if (!value) return;
        form.elements[group.dataset.presets].value = value;
        refresh();
    });
}
form.addEventListener('input', refresh);
refresh();
