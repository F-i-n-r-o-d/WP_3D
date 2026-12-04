export function drawScores(root, current, comparison = []) {
    const scores = [...current, ...comparison];
    root.querySelector('[data-score-empty]').hidden = scores.length > 0;
    root.querySelector('[data-score-plot]').hidden = scores.length === 0;
    if (scores.length === 0) return;

    const firstX = 45, lastX = 344, topY = 16, bottomY = 119;
    const finalGeneration = scores.reduce((max, point) => Math.max(max, point.number), 1);
    const maxScore = scores.reduce((max, point) => Math.max(max, point.best_fitness), 1);
    const minScore = scores.reduce((min, point) => Math.min(min, point.avg_fitness), 0);
    const x = (n) => firstX + (n - 1) / Math.max(1, finalGeneration - 1) * (lastX - firstX);
    const y = (score) => bottomY - (score - minScore) / (maxScore - minScore) * (bottomY - topY);

    function trace(points, field, style) {
        if (points.length === 0) return '';
        if (points.length === 1) {
            const point = points[0];
            return `<circle class="${style}" cx="${x(point.number)}" cy="${y(point[field])}" r="2.5"/>`;
        }
        const coordinates = points.map((point) => `${x(point.number)},${y(point[field])}`).join(' ');
        return `<polyline class="${style}" points="${coordinates}"/>`;
    }

    const grid = [minScore, (minScore + maxScore) / 2, maxScore].map((score) => `
        <line x1="${firstX}" x2="${lastX}" y1="${y(score)}" y2="${y(score)}"/>
        <text x="39" y="${y(score) + 4}" text-anchor="end">${Math.round(score)}</text>
    `).join('');
    const lastLabel = finalGeneration === 1 ? '' : `<text x="${lastX}" y="136" text-anchor="end">${finalGeneration}</text>`;
    root.querySelector('[data-score-chart]').innerHTML = `
        <title id="score-title">Nejlepší a průměrné skóre podle generace</title>
        <g class="score-axis">${grid}<text x="${firstX}" y="136">1</text>${lastLabel}
            <text x="195" y="152" text-anchor="middle">Generace</text>
        </g>
        <g class="score-primary">${trace(current, 'best_fitness', '')}${trace(current, 'avg_fitness', 'score-average')}</g>
        <g class="score-secondary">${trace(comparison, 'best_fitness', '')}${trace(comparison, 'avg_fitness', 'score-average')}</g>
    `;
}
