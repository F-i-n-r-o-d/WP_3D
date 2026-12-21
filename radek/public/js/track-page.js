// Track page: the 2D map of the track, and over it a 3D overview of the track in its landscape.
// The 3D picture is one still frame; it is drawn again only when the window changes size.

import { drawPreviews } from './track.js';

drawPreviews();

const view = document.querySelector('[data-track-view]');
const stage = view.querySelector('[data-stage]');
const buttons = view.querySelectorAll('[data-view]');
const track = JSON.parse(document.getElementById('track-data').textContent);

function show(mode) {
    stage.hidden = mode !== '3d';
    buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.view === mode)));
}

try {
    const { createReplay3D } = await import('./replay3d.js');
    stage.hidden = false; // the renderer measures the stage, so it must be laid out
    const overview = await createReplay3D(stage, track);
    const draw = () => { overview.resize(); overview.render(0); };
    draw();
    overview.sceneryReady.then(() => { if (!stage.hidden) draw(); });
    window.addEventListener('resize', draw);
    view.querySelector('[data-view-switch]').hidden = false;
    buttons.forEach((button) => button.addEventListener('click', () => {
        show(button.dataset.view);
        if (button.dataset.view === '3d') draw();
    }));
    show('3d');
} catch {
    stage.hidden = true; // no WebGL: the map is the picture
}
