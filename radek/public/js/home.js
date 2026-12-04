// Home page: loops the demo replay and draws the preset track previews.

import { CELL, drawPreviews, drawTrack, pixelRatio, trackBox } from './track.js';
import { drawCars } from './replay.js';

const demo = JSON.parse(document.getElementById('demo-data').textContent);
const canvas = document.querySelector('[data-demo]');
const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

const box = trackBox(demo.track);
const ratio = pixelRatio();
const trackImage = drawTrack(demo.track, box, ratio);
canvas.width = trackImage.width;
canvas.height = trackImage.height;
const ctx = canvas.getContext('2d');
const lastFrame = Math.max(...demo.cars.map((car) => car.path.length - 1));

function draw(frame) {
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.drawImage(trackImage, 0, 0);
    ctx.setTransform(ratio, 0, 0, ratio, -box.x * CELL * ratio, -box.y * CELL * ratio);
    drawCars(ctx, demo.cars, demo.best, frame);
}

if (reduceMotion) {
    draw(lastFrame);
} else {
    let frame = 0;
    const tick = () => {
        frame = frame > lastFrame + 90 ? 0 : frame + 1;
        draw(frame);
        requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
}

drawPreviews();
