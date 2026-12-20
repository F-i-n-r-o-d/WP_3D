// "Studio": how one car was bred (tournaments, which parent each weight came from, mutations)
// and the family line of a car. Both are drawn from the server's lineage and ancestry JSON.

const number = (value, digits = 0) => Number(value).toLocaleString('cs-CZ', { minimumFractionDigits: digits, maximumFractionDigits: digits });
import { inputCount } from './brain-view.js';

const PARENT_COLORS = ['#4CC9F0', '#F4A259'];

function mix(from, to, t) {
    const parse = (hex) => [1, 3, 5].map((k) => parseInt(hex.slice(k, k + 2), 16));
    const a = parse(from);
    const b = parse(to);
    return `rgb(${a.map((v, k) => Math.round(v + (b[k] - v) * Math.max(0, Math.min(1, t)))).join(',')})`;
}

/** The weights of one genome as a strip of cells: dark = negative, light = positive, grouped by layer. */
function genesHtml(genome, hidden, lineage = null) {
    // Same order as NeuralNetwork.php: input weights, hidden biases, output weights, output biases.
    const groups = [inputCount(genome.length, hidden) * hidden, hidden, 2 * hidden, 2];
    const mutated = new Map((lineage?.mutations ?? []).map((m) => [m.gene, m.delta]));
    let k = 0, seen = 0, html = '';
    groups.forEach((count, group) => {
        if (group) html += '<i class="gene-gap"></i>';
        for (let j = 0; j < count; j++, k++) {
            const value = genome[k];
            const t = (Math.max(-2, Math.min(2, value)) + 2) / 4;
            const color = t < 0.5 ? mix('#1B1F24', '#5A6169', t * 2) : mix('#5A6169', '#F4F5F6', (t - 0.5) * 2);
            let cls = '';
            let delta = '';
            if (lineage) {
                cls = lineage.genes[k] === 'A' ? 'from-a' : 'from-b';
                if (mutated.has(k)) {
                    // Every second label sits a line lower, so neighbours never overlap.
                    cls += seen++ % 2 ? ' is-mutated is-low' : ' is-mutated';
                    delta = ` data-delta="${mutated.get(k) > 0 ? '+' : '−'}${number(Math.abs(mutated.get(k)), 2)}"`;
                }
            }
            html += `<i class="${cls}" style="--g:${color}"${delta} title="váha ${k + 1}: ${number(value, 3)}"></i>`;
        }
    });
    const columns = groups.map((count) => `repeat(${count}, 1fr)`).join(' 6px ');
    return `<div class="genes${lineage ? ' is-child' : ''}" style="grid-template-columns:${columns}">${html}</div>`;
}

/** Under a strip: which weights belong to which layer of the network. */
function groupsHtml(hidden, inputs) {
    // Genome order: weights into the hidden neurons, their thresholds, weights into the two outputs, their thresholds.
    const groups = [
        [inputs * hidden, 'vah: vstupy → neurony'],
        [hidden, 'prahů neuronů'],
        [2 * hidden, 'vah: neurony → řízení'],
        [2, 'prahy řízení'],
    ];
    const columns = groups.map(([count]) => `${count}fr`).join(' ');
    const cells = groups.map(([count, name]) => `<span><b>${count}</b><em> ${name}</em></span>`).join('');
    const note = groups.map(([count, name]) => `${count} ${name}`).join(' · ');
    return `<div class="gene-groups" style="grid-template-columns:${columns}">${cells}</div><p class="gene-groups-note">Zleva: ${note}</p>`;
}

/** What the cells of a strip mean; the parent and mutation marks exist only on a bred child. */
function keyHtml(child) {
    return '<p class="gene-key"><span><i class="key-low"></i>záporná váha</span><span><i class="key-high"></i>kladná váha</span>'
        + (child ? '<span><i class="key-a"></i>zděděno po rodiči A</span><span><i class="key-b"></i>po rodiči B</span><span><i class="key-mutated"></i>mutace a o kolik</span>' : '')
        + '</p>';
}

/**
 * @param lineage  the JSON of /runs/{run}/generations/{n}/cars/{car}/lineage
 * @param born     for an elite: the lineage of the car it is an unchanged copy of, from the
 *                 generation where that car was made (null when unknown)
 */
export function breedingHtml(lineage, born = null) {
    const car = `Auto ${lineage.car + 1}`;
    const hidden = lineage.hidden;
    const own = `<div class="strips"><span class="strip-label">${car}<small>${lineage.rank}. v G${lineage.generation}</small></span>${genesHtml(lineage.genome, hidden)}<span></span>${groupsHtml(hidden, inputCount(lineage.genome.length, hidden))}</div>${keyHtml(false)}`;

    if (lineage.kind === 'elite' && born) {
        const since = born.generation === lineage.generation - 1 ? `z generace ${born.generation}` : `už od generace ${born.generation}`;
        return `<p>${car} je <b>elita</b>: beze změny postupuje ${since}, kde bylo Autem ${born.car + 1}. `
            + 'Dvě nejlepší auta každé generace postupují beze změny, aby se dobré řešení neztratilo. Tehdy vzniklo takto:</p>'
            + breedingHtml(born);
    }
    if (lineage.kind === 'elite') {
        return `<p>${car} je <b>elita</b>: přesná kopie Auta ${lineage.from.car + 1}, které bylo v generaci ${lineage.generation - 1} na ${lineage.from.rank}. místě. Dvě nejlepší auta postupují beze změny, aby se dobré řešení neztratilo.</p>${own}`;
    }
    if (lineage.kind !== 'child') {
        const why = {
            random: 'První generace: všechny váhy jsou náhodná čísla.',
            transfer: 'První generace vznikla z mozku jiného tréninku (přenos).',
            policy: 'Tohle auto je sama strategie: střed minulé generace posunutý směrem, kterým jela lepší polovina aut.',
            sample: 'Vzorek strategie: její váhy plus náhodný šum. Podle toho, jak vzorky dopadnou, se strategie v další generaci posune.',
        };
        return `<p>${why[lineage.kind] ?? 'U tohoto auta už nejde zjistit, jak vzniklo.'}</p>${own}`;
    }

    const [a, b] = lineage.parents;
    const fromA = lineage.genes.split('A').length - 1;
    const tournaments = lineage.tournaments.map((candidates, t) => {
        const winner = lineage.parents[t].car;
        const rows = candidates.map((c) => `<span class="candidate${c.car === winner ? ' is-winner' : ''}" style="--c:${PARENT_COLORS[t]}">Auto ${c.car + 1}<small>${c.rank}.</small></span>`).join('');
        return `<div class="tournament"><h4><span>Turnaj ${'AB'[t]}</span><span>vyhrál rodič ${'AB'[t]}</span></h4><div class="candidates">${rows}</div></div>`;
    }).join('');
    const label = (name, who, generation) => `<span class="strip-label">${name}<b>Auto ${who.car + 1}</b><small>${who.rank}. v G${generation}</small></span>`;

    return `<p>Dvakrát se náhodně vybrala tři auta z generace ${lineage.generation - 1} a lepší z každé trojice se stalo rodičem. `
        + `Každou váhu dítě zdědilo po jednom z rodičů (${fromA} po A, ${lineage.genes.length - fromA} po B), ${lineage.mutations.length} se pak náhodně posunuly.</p>`
        + `<div class="tournaments">${tournaments}</div>`
        + `<div class="strips">${label('Rodič A', a, lineage.generation - 1)}${genesHtml(a.genome, hidden)}`
        + `${label('Rodič B', b, lineage.generation - 1)}${genesHtml(b.genome, hidden)}`
        + `${label('Dítě', lineage, lineage.generation)}${genesHtml(lineage.genome, hidden, lineage)}`
        + `<span></span>${groupsHtml(hidden, inputCount(lineage.genome.length, hidden))}</div>${keyHtml(true)}`;
}

/**
 * The family line of a car: generation on x, the ancestor's place in its generation on y.
 * @param line        [{generation, car, rank, kind}], newest first (the server's order)
 * @param population  cars per generation, the bottom of the y axis
 */
export function familyTree(line, population, narrow = false) {
    const steps = [...line].reverse();
    const W = narrow ? 372 : 820, H = narrow ? 220 : 270, left = 34, right = 16, top = 14, bottom = 26;
    const firstGen = steps[0].generation, lastGen = steps[steps.length - 1].generation;
    const x = (g) => left + ((g - firstGen) / Math.max(1, lastGen - firstGen)) * (W - left - right);
    const y = (rank) => top + ((rank - 1) / Math.max(1, population - 1)) * (H - top - bottom);
    const worst = steps.reduce((w, s) => (s.rank > w.rank ? s : w), steps[0]);

    let grid = '';
    for (const rank of new Set([1, Math.round(population / 3), Math.round((population * 2) / 3), population])) {
        grid += `<line x1="${left}" x2="${W - right}" y1="${y(rank)}" y2="${y(rank)}"/><text x="${left - 8}" y="${y(rank) + 4}" text-anchor="end">${rank}.</text>`;
    }
    const every = Math.max(1, Math.ceil((lastGen - firstGen + 1) / (narrow ? 3 : 6) / 5) * 5);
    for (let g = firstGen; g <= lastGen; g += g === firstGen && firstGen === 1 ? every - 1 || 1 : every) {
        grid += `<text x="${x(g)}" y="${H - 6}" text-anchor="middle">G${g}</text>`;
    }
    const points = steps.map((s) => `${x(s.generation)},${y(s.rank)}`).join(' ');
    const dots = steps.map((s, i) => {
        const last = i === steps.length - 1;
        return `<circle class="${last ? 'tree-champion' : `tree-dot${s.kind === 'elite' ? ' is-elite' : ''}`}" cx="${x(s.generation)}" cy="${y(s.rank)}" r="${last ? 6 : 3.6}"><title>G${s.generation}: Auto ${s.car + 1}, ${s.rank}. místo</title></circle>`;
    }).join('');
    const note = worst.rank > 1
        ? `<text class="tree-note" x="${Math.min(W - 130, x(worst.generation) + 10)}" y="${y(worst.rank) + (narrow ? 18 : 4)}">G${worst.generation}: až ${worst.rank}. místo</text>`
        : '';

    return `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Pořadí předků auta podle generace"><g class="tree-grid">${grid}</g>`
        + `<polyline class="tree-line" points="${points}"/>${dots}${note}</svg>`;
}
