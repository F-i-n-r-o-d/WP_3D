// Home page: loops the demo replay and draws the preset track previews.

import { CELL, drawPreviews, drawTrack, pixelRatio, trackBox } from './track.js';
import { drawCars } from './replay.js';

const demo = JSON.parse(document.getElementById('demo-data').textContent);
const canvas = document.querySelector('[data-demo]');
const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

const box = trackBox(demo.track);
const ratio = pixelRatio();
// The grass is the picture's CSS background, so the track has no visible edge.
const trackImage = drawTrack(demo.track, box, ratio, { grass: false });
canvas.width = trackImage.width;
canvas.height = trackImage.height;
const ctx = canvas.getContext('2d');
const lastFrame = Math.max(...demo.cars.map((car) => car.path.length - 1));

const POINTS_PER_SECOND = 60; // replay speed: path points drawn per second
const HOLD_POINTS = 90;       // hold the end for 1.5 s before looping, so the finish/crash rings show

function draw(frame) {
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(trackImage, 0, 0);
    ctx.setTransform(ratio, 0, 0, ratio, -box.x * CELL * ratio, -box.y * CELL * ratio);
    drawCars(ctx, demo.cars, demo.best, frame, { track: demo.track, sensors: demo.sensors });
}

if (reduceMotion) {
    draw(lastFrame);
} else {
    let frame = 0;   // position along the paths in points, may be fractional
    let lastTime = 0; // timestamp of the previous animation frame, in milliseconds
    const tick = (time) => {
        // Seconds since the previous frame, capped so a background tab does not jump ahead.
        const dt = lastTime === 0 ? 0 : Math.min((time - lastTime) / 1000, 0.05);
        lastTime = time;
        frame += POINTS_PER_SECOND * dt;
        if (frame > lastFrame + HOLD_POINTS) frame = 0;
        draw(frame);
        requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
}

drawPreviews();
