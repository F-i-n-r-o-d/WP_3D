"""Run against a local track page with uv run --with playwright python tests/Browser/replay3d_smoke.py URL."""

import sys
from playwright.sync_api import sync_playwright


with sync_playwright() as pw:
    browser = pw.chromium.launch(
        executable_path="/usr/bin/chromium", args=["--enable-unsafe-swiftshader"]
    )
    page = browser.new_page()
    # Use the page's actual track and import map, without starting a second WebGL view.
    page.route("**/js/track-page.js", lambda route: route.fulfill(
        content_type="application/javascript", body=""
    ))
    page.goto(sys.argv[1], wait_until="domcontentloaded")
    page.evaluate("""async () => {
        // Sample at draw time. The portrait wheel pose is restored after rendering.
        const { Mesh } = await import('three');
        const before = Mesh.prototype.onBeforeRender;
        let wheelAngles = [];
        Mesh.prototype.onBeforeRender = function (...args) {
            if (this.parent?.name === 'wheel') wheelAngles.push(this.parent.rotation.x);
            return before.apply(this, args);
        };
        const { createReplay3D } = await import('/js/replay3d.js');
        const { photoSpots } = await import('/js/race-intro.js');
        const track = JSON.parse(document.querySelector('#track-data').textContent);
        const stage = document.querySelector('[data-stage]');
        stage.hidden = false;
        const replay = await createReplay3D(stage, track);
        try {
            await replay.sceneryReady;
            const path = [0, 0.5, 1].map(d => [
                track.start_x + 0.5 + d * Math.cos(track.start_angle),
                track.start_y + 0.5 + d * Math.sin(track.start_angle),
                track.start_angle,
            ]);
            replay.setCamera('tv');
            for (const count of [4, 1]) {
                replay.setCars(Array.from({length: count}, (_, id) => ({id, path, finished: true})), 0);
                await replay.ready;
                if (photoSpots[track.circuit]) {
                    replay.renderIntro(photoSpots[track.circuit][0], -1, .5);
                    replay.renderIntro(undefined, 0, 0);
                    photoSpots[track.circuit].forEach((spot, i) => {
                        wheelAngles = [];
                        const car = replay.renderIntro(spot, i + 1, .5);
                        if (!wheelAngles.some(angle => Math.abs(angle) > .01)) throw Error('Static arrival wheels');
                        if (car !== i % count) throw Error('Wrong portrait car');
                    });
                }
                wheelAngles = [];
                replay.render(0.5);
                if (wheelAngles.some(angle => angle !== 0)) throw Error('Portrait pose leaked into race');
            }
            if (!stage.querySelector('canvas')?.width) throw Error('Missing 3D canvas');
        } finally {
            Mesh.prototype.onBeforeRender = before;
            replay.dispose();
        }
    }""")
    browser.close()
