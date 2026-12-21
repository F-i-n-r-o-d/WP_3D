// "Cesta k rekordu": the best lap time of every generation as a line that steps down toward
// the track record. Under it, how many cars of each generation reached the finish.

const number = (value, digits = 0) => Number(value).toLocaleString('cs-CZ', { minimumFractionDigits: digits, maximumFractionDigits: digits });

/** The chart's drawing size and side margins, so the page can lay the generation slider under its columns. */
export function roadMargins(narrow) {
    // The right margin is where the "chybí" bracket stands, next to the newest generation.
    return narrow ? { width: 372, left: 36, right: 28 } : { width: 1100, left: 46, right: 132 };
}

/**
 * @param generations  [{number, best_time, finished_count}], best_time in steps or null
 * @param options      {recordSteps, selected, span, population, stepsPerSecond, narrow}
 * @returns SVG markup; every generation has a <rect data-gen> to click
 */
export function roadChart(generations, { recordSteps = null, selected = null, span = 10, population = 1, stepsPerSecond = 30, narrow = false } = {}) {
    const { width: W, left, right } = roadMargins(narrow);
    const times = generations.map((g) => (g.best_time === null ? null : g.best_time / stepsPerSecond));
    const known = times.filter((t) => t !== null);
    // Without a single lap time there is no line to draw, so the chart shrinks to the row of finishers.
    const H = known.length === 0 ? 112 : narrow ? 250 : 300, top = 22, bottom = 60;
    const record = recordSteps === null ? null : recordSteps / stepsPerSecond;
    const count = generations.length;
    span = Math.max(span, count, 2);

    // The time axis covers the slowest finished lap down to a little under the record.
    const fastest = Math.min(...known, record ?? Infinity);
    const hi = known.length ? Math.max(Math.ceil(fastest) + 3, Math.ceil(Math.max(...known) + 0.3)) : 10;
    // Under the fastest time stays just enough room for the record's label.
    const lo = known.length ? Math.floor(fastest - Math.max(0.6, (hi - fastest) * 0.12) + 1e-9) : 0;
    const x = (g) => left + ((g - 1) / (span - 1)) * (W - left - right);
    const y = (seconds) => top + ((hi - seconds) / (hi - lo)) * (H - top - bottom);
    const half = (x(2) - x(1)) / 2;
    const first = times.findIndex((t) => t !== null) + 1; // first generation with a finisher, 0 if none

    let svg = '<g class="road-grid">';
    const every = [1, 2, 5, 10, 20, 30, 60].find((step) => (hi - lo) / step <= 6) ?? 120;
    for (let v = Math.ceil((lo + 0.01) / every) * every; v < hi && known.length; v += every) {
        svg += `<line x1="${left}" x2="${W - right}" y1="${y(v)}" y2="${y(v)}"/><text x="${left - 8}" y="${y(v) + 4}" text-anchor="end">${v} s</text>`;
    }
    const labelEvery = Math.max(1, Math.ceil(span / (narrow ? 4 : 7) / 5) * 5);
    for (let g = 1; g <= span; g = g === 1 ? labelEvery : g + labelEvery) {
        svg += `<text x="${x(g)}" y="${H - 6}" text-anchor="middle">G${g}</text>`;
    }
    svg += `<text x="${left - 8}" y="${H - 27}" text-anchor="end">v cíli</text></g>`;

    // Generations in which no car finished have no lap time to draw.
    const noneUntil = first === 0 ? count : first - 1;
    if (noneUntil > 0) {
        svg += `<rect class="road-none" x="${x(1) - half}" y="${top}" width="${x(noneUntil) - x(1) + 2 * half}" height="${H - top - bottom}"/>`
            + `<text x="${(x(1) + x(noneUntil)) / 2}" y="${top + 20}" text-anchor="middle">${noneUntil > 2 && !narrow ? `G1–G${noneUntil}: ` : ''}nikdo nedojel</text>`;
    }

    // Generations that trained on another track: only their best car visited this one, so they are marked.
    for (let g = 1; g <= count; g++) {
        if (generations[g - 1].here !== false) continue;
        let end = g;
        while (end < count && generations[end].here === false) end++;
        svg += `<rect class="road-away" x="${x(g) - half}" y="${top}" width="${x(end) - x(g) + 2 * half}" height="${H - top - 23}"/>`
            + (end - g >= (narrow ? 5 : 3) ? `<text class="road-away-text" x="${(x(g) + x(end)) / 2}" y="${H - 29}" text-anchor="middle">trénink jinde</text>` : '');
        g = end;
    }

    if (record !== null && known.length) {
        svg += `<line class="road-record" x1="${left}" x2="${W - right}" y1="${y(record)}" y2="${y(record)}"/>`
            + `<text class="road-record-text" x="${left + 6}" y="${y(record) + 15}">REKORD ${number(record, 2)} s</text>`;
    }

    if (first > 0) {
        // The best time only falls or stays, so the line is a staircase; each step down is a new personal best.
        let path = `M${x(first)},${y(times[first - 1])}`;
        const bests = [];
        let best = Infinity;
        for (let g = first; g <= count; g++) {
            const t = times[g - 1] ?? best;
            if (g > first) path += ` H${x(g)}`;
            if (t < best) {
                if (best !== Infinity) path += ` V${y(t)}`;
                best = t;
                bests.push({ g, t });
            }
        }
        // Every improvement gets a dot; a time is written only where it does not run into a newer one.
        let marks = '';
        const written = [];
        for (const { g, t } of bests.reverse()) {
            marks += `<circle class="road-pb" cx="${x(g)}" cy="${y(t)}" r="${t === best ? 5.5 : 4}"/>`;
            if (written.some((w) => Math.abs(x(w.g) - x(g)) < 46 && Math.abs(y(w.t) - y(t)) < 15)) continue;
            written.push({ g, t });
            marks += `<text class="road-pb-text" x="${x(g) + 8}" y="${y(t) - 7}">${number(t, 2)}</text>`;
        }
        svg += `<path class="road-step" d="${path}"/>${marks}`;

        if (record !== null && best - record > 0.005) {
            const mx = x(count) + (narrow ? 16 : 24);
            svg += `<g class="road-miss"><line x1="${x(count) + 8}" x2="${mx + 5}" y1="${y(best)}" y2="${y(best)}" stroke-dasharray="3 4"/><line x1="${mx}" x2="${mx}" y1="${y(best)}" y2="${y(record)}"/>`
                + (narrow ? `<text x="${W - 4}" y="${y(record) + 16}" text-anchor="end">` : `<text x="${mx + 9}" y="${(y(best) + y(record)) / 2 + 4}">`)
                + `chybí ${number(best - record, 2)} s</text></g>`;
        }
    }

    const mostFinished = Math.max(...generations.map((g) => g.finished_count), 1);
    for (const g of generations) {
        const h = Math.max(1.5, (g.finished_count / mostFinished) * 20);
        const cls = `road-finished${g.number === selected ? ' is-selected' : ''}`;
        svg += `<rect class="${cls}" x="${x(g.number) - half * 0.62}" y="${H - 23 - h}" width="${half * 1.24}" height="${h}"/>`;
    }
    if (selected !== null && selected <= count) {
        svg += `<line class="road-cursor" x1="${x(selected)}" x2="${x(selected)}" y1="${top}" y2="${H - 23}"/>`;
    }
    // One invisible column per generation, so the whole height is a click target.
    for (const g of generations) {
        svg += `<rect class="road-hit" data-gen="${g.number}" x="${x(g.number) - half}" y="${top}" width="${2 * half}" height="${H - top - 20}"><title>G${g.number}: ${g.here === false ? 'trénink jinde, tady na zkoušku' : `${g.finished_count} z ${population} v cíli`}${g.best_time === null ? '' : `, nejlepší ${number(g.best_time / stepsPerSecond, 2)} s`}</title></rect>`;
    }

    return `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Nejlepší čas každé generace proti rekordu trati">${svg}</svg>`;
}
