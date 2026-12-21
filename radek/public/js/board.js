// The score table of a run: how the best car of the newest generation does on every preset
// track, and the overall score as a line over the generations.

const number = (value, digits = 0) => Number(value).toLocaleString('cs-CZ', { minimumFractionDigits: digits, maximumFractionDigits: digits });
// Track names are written by users, so they are never put into the page as HTML.
const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const epochs = (count) => `${count} ${count === 1 ? 'epocha' : count < 5 ? 'epochy' : 'epoch'}`;

/**
 * @param board    {score, rows: [{id, name, counts, epochs, points, finished, steps, progress, record}]}
 * @param options  {viewed: the track on screen, standsOn: the track the cars train on, runUrl, stepsPerSecond}
 * @returns the table as HTML; a track's name is a link that shows the run on that track
 */
export function boardTable(board, { viewed, standsOn, runUrl, stepsPerSecond }) {
    const time = (steps) => `${number(steps / stepsPerSecond, 2)} s`;

    const rows = board.rows.map((row) => {
        // A track with no epochs is a test: the cars have never trained there.
        const trained = row.epochs > 0 ? epochs(row.epochs) : '<span class="board-unseen">neviděná trať</span>';
        const drive = row.points === null
            ? '–'
            : row.finished ? `v cíli za <b>${time(row.steps)}</b>` : `ujeto ${number(row.progress * 100)} % trati`;
        const tags = (row.id === standsOn ? '<span class="board-tag">auta jsou tady</span>' : '')
            + (row.counts ? '' : '<span class="board-tag is-off">mimo skóre</span>');

        return `<tr${row.id === viewed ? ' class="is-viewed"' : ''}>`
            + `<th scope="row"><a href="${runUrl}?track=${row.id}"${row.id === viewed ? ' aria-current="true"' : ''}>${escapeHtml(row.name)}</a>${tags}</th>`
            + `<td data-label="Trénováno">${trained}</td>`
            + `<td data-label="Nejlepší auto">${drive}</td>`
            + `<td data-label="Rekord trati" class="board-record">${row.record === null ? '–' : time(row.record)}</td>`
            + `<td class="board-points"><div><span class="board-bar"><i style="width:${row.points ?? 0}%"></i></span><b>${row.points === null ? '–' : number(row.points, 1)}</b></div></td>`
            + '</tr>';
    }).join('');

    return '<table class="board-table"><thead><tr><th scope="col">Trať</th><th scope="col">Trénováno</th><th scope="col">Nejlepší auto</th>'
        + '<th scope="col" class="board-record">Rekord trati</th><th scope="col" class="board-points">Body</th></tr></thead>'
        + `<tbody>${rows}</tbody></table>`;
}

/**
 * The overall score of every generation as a small line, 0 at the bottom and 100 at the top.
 * @param generations  [{number, score}], score null for generations saved before the score existed
 */
export function scoreLine(generations) {
    const points = generations.filter((g) => g.score !== null);
    if (points.length < 2) return '';

    const W = 300, H = 76, left = 4, right = 44, top = 8, bottom = 18;
    const first = points[0].number;
    const last = points[points.length - 1].number;
    const x = (g) => left + ((g - first) / Math.max(1, last - first)) * (W - left - right);
    const y = (score) => top + (1 - score / 100) * (H - top - bottom);
    const path = points.map((g, i) => `${i ? 'L' : 'M'}${x(g.number).toFixed(1)},${y(g.score).toFixed(1)}`).join(' ');
    const end = points[points.length - 1];

    return `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Celkové skóre po generacích">`
        + `<line class="board-axis" x1="${left}" x2="${W - right}" y1="${y(0)}" y2="${y(0)}"/>`
        + `<line class="board-axis" x1="${left}" x2="${W - right}" y1="${y(100)}" y2="${y(100)}"/>`
        + `<path class="board-path" d="${path}"/>`
        + `<circle class="board-dot" cx="${x(end.number)}" cy="${y(end.score)}" r="4"/>`
        + `<text x="${x(end.number) + 9}" y="${y(end.score) + 4}">${number(end.score, 1)}</text>`
        + `<text class="board-ends" x="${left}" y="${H - 3}">G${first}</text>`
        + `<text class="board-ends" x="${W - right}" y="${H - 3}" text-anchor="end">G${last}</text>`
        + '</svg>';
}
