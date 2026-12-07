# Progress

## 2026-12-01 – Neuro core

Pure-PHP core in `app/Neuro` (TrackGrid, NeuralNetwork, Car, Simulation, Evolution), 28 unit tests.

Benchmark on a 160 × 100 ring track, 30 cars, hidden layer 6: one generation takes 0.01–0.03 s (about 3 000 simulated steps). The worst case of 30 × 1 500 steps is roughly 0.3 s, well under the 2 s budget (N6). 1 car reached the finish in generation 1 and 13 by generation 10, so evolution works.

Bug found in review: the first NeuralNetwork draft read each output bias right after that output's weights. With one output that is the same thing, so the first tests passed. A two-output test caught it.

Next: Laravel side (migrations, models, train endpoint).

Review (done by hand, the reviewer workers could not start): no blocking bugs. Known limitation: a car moving diagonally can pass between two grass cells that only touch at a corner, because collision checks only the cell where the car ends the step. Brush-drawn walls are several cells thick, so this is left as is.

## 2026-12-02 – Train and replay endpoints

`TrainingService` breeds and stores generations; `POST /runs/{run}/train` (1–10 generations) and `GET /runs/{run}/generations/{n}/replay` expose it as JSON. Only the owner or an admin may use them (TrainingRunPolicy). 50 tests.

What broke on the way: breeding needs every car's fitness, but generations stored only best and average, so a `fitness` column was added. JSON turned 3.0 into the integer 3; Generation now encodes with JSON_PRESERVE_ZERO_FRACTION. Transfer between runs with different hidden sizes now fails with a clear message instead of deep inside the network.

Review: done by hand, no reviewer worker was available. Known limitation: two train requests for the same run at the same moment would both try to create the same generation number; the unique index rejects the second one (500) and nothing half-saved remains.

Next: run page with the canvas replay, then login.

## 2026-12-04 – Login and the run page

Own register/login/logout (PR #5): 12 tests. Review found no blocking bug; fixed the IP-only login throttle (a class behind one school IP would lock itself out during the demo), case-sensitive e-mails on SQLite and bcrypt's 72-byte limit.

Design: three mocks of the run page drawn on a real 30-generation run (graph paper, pit wall, orienteering map). Tomáš picked the pit wall; tokens are in DESIGN.md.

Run page `/runs/{id}`: canvas replay of one generation from the replay endpoint, timing tower, slider over generations with a bar chart of finished cars, "Trénuj N" button that appends the new generations without reloading. Checked in a real browser at 390 px and 1440 px: replay, slider, training an empty run, no console errors. Found while looking at screenshots: the main padding was overridden by `.container`, the empty state collapsed the grid, and the selected bar was invisible when no car finished.

Next: track list and "new run" form, so a run can be started from the UI; then the track editor.

## 2026-12-04 – Track list, track page and new-run form

`/tracks` lists presets, my tracks and other users' public tracks as tiles with a drawn preview. `/tracks/{id}` shows the track and my runs on it. `/runs/create?track=` validates the F12 ranges (StoreRunRequest) and picks a random seed when none is given, then opens the run page. TrackPolicy: public tracks and your own, admin everything; a private track of someone else is 403 for the page, the form and the POST.

The track drawing moved from run.js into `public/js/track.js` (ES module), shared by the replay and the previews. 74 tests. Checked the whole flow in a browser at 390 and 1440 px: home, list, track, form (the browser blocks 60 cars), new run, training 5 generations, no console errors. Fixed from screenshots: runs created in the same second were in the wrong order; the big preview pushed the run list off screen.

Next: the track editor (F6–F10), so users can draw their own tracks.

## 2026-12-04 – Track look, presets and home page

Tomáš asked for a more polished design and better looking tracks.

- Tracks are no longer drawn as grey squares. Each surface is a cell mask, blurred and cut at 50 %: corners get round, but the edge stays where the physics has it, so a car still leaves the road exactly where it looks like it does. On top: red-and-white kerbs, mowed grass, asphalt and mud/ice textures, a bridge with planks, a checkered finish and a start line with an arrow. Cars got a body with a cockpit.
- The two missing presets (F11): Střední (hairpin, S-bend, mud) and Těžká (narrow, two hairpins, ice, a bridge over a lake), drawn by `database/data/tracks/draw-presets.php` with a round brush along a Catmull-Rom curve. 30 cars first finish in generation 7 and 16.
- Home page: a live demo on Lehká, where 11 random generation-1 cars crash while the pretrained car (F17) drives to the finish, next to a short explanation and the three presets. Computed from files by `DemoService`, so it works before seeding.
- Car drawing is shared in `public/js/replay.js`.

77 tests. Checked at 390 and 1440 px for guests and logged-in users, no console errors. Fixed from screenshots: letterbox bars around wide tracks (grass token is now the real grass colour), the demo legend wrapping on phone.

Next: the track editor (F6–F10).

## 2026-12-04 – Track editor

F6–F10: `/tracks/create` and `/tracks/{id}/edit` with a round brush (1–8 cells), tools for road, mud, ice, water, bridge, finish, grass (eraser) and start (click and drag in the driving direction), undo (Ctrl+Z, 50 steps) and number keys 1–8. While dragging, painted cells are drawn as flat squares; on release the smooth track is drawn again (~50 ms), so painting stays fluid.

The server never trusts the canvas (N9): TrackRequest checks the size (160 × 100), the cell alphabet, the start range, then TrackGrid's BFS (finish exists, start on road, finish reachable) and returns the reason in Czech. A failed save returns to the editor with the drawing intact. TrackPolicy: only the owner edits or deletes; presets have no owner, so only an admin. Deleting a track deletes its runs. Editor is desktop only (N11); a phone gets a short message.

87 tests (10 new). Mutation check: an update policy that always allows makes the permission test fail. Drove the editor in a browser: drew a road, saving without a finish showed "Na trati chybí cíl.", then added finish, mud and start and saved. Fixed from screenshots: preview grass had a seam where the canvas ended; previews now leave grass to CSS.

Review by hand (no worker budget left today).

Next: transfer and pretrained start in the new-run form (F16, F17), leaderboard (F22), graph with several runs (F20).

## 2026-12-04 – Transfer and the pretrained model

F16 and F17 share one mechanism. `PretrainedRunSeeder` stores the pretrained car as a run without an owner, with one generation that holds just that car. "Start from the pretrained model" is then a transfer from that run, which TrainingService already supported (`parent_run_id`). The new-run form has a "Začít z" choice: random weights, the pretrained model, or any of my runs that have a generation, on any track. The hidden layer size is taken from the source, so a transferred brain always fits.

StoreRunRequest only accepts my own runs or the ownerless one, and only with at least one generation (mutation check: without the owner condition the test fails). Nobody can open or train the ownerless run through the app. On the easy track, generation 1 from the pretrained model already has cars in the finish; from random weights it has none (tested). 94 tests.

Next: leaderboard (F22) and the graph comparing runs (F20).

## 2026-12-04 – Compare training scores

F20 shows best and mean fitness on a shared generation axis for the current run and one other run. The server scopes the comparison to the viewer's own runs on the same track and sends only the generation numbers and two scores. The chart keeps each run's real length and updates after training.

108 tests pass. Chromium at 390 px and 1440 px confirmed selecting and clearing a comparison, and adding a generation without reloading. The final desktop form uses a single row for the selector and button.

Next: guest access to public tracks and preset leaderboards.

## 2026-12-04 – Preset track leaderboard

F22 ranks each driver by their quickest finish across every generation and run on the selected preset. The query skips unfinished generations and the ownerless starter. Equal times are ordered by user ID. The track page shows names and times in simulation steps.

95 tests pass. The new ranking test covers ties, multiple finishes per driver, unfinished generations, and another track. The standings rendered at 390 px and 1440 px without overflow or script errors. Reviewed locally after the worker pool reached its limit.

Next: compare runs on the same track (F20).

## 2026-12-04 – Public track browsing

Visitors can browse public tracks and view preset standings without an account. The track policy rejects private tracks for guests. Editing, creating runs, training, and replay still require authentication. Guest views show a sign-in action in place of training controls.

109 tests pass. The access tests cover public and private tracks, hidden presets, guest standings, and login redirects for protected actions. Chromium at 390 px and 1440 px confirmed navigation, standings, and the sign-in link without overflow or script errors. Reviewed locally after the worker pool reached its limit.

Next: race mode and administration.

## 2026-12-04 – Monza stage and stronger starter models

Added Monza as a fourth, medium-difficulty preset. Its outline comes from the bundled centerline, with wider chicanes and a gap on the main straight. The shortest drivable route is 388 grid steps. The original three grids regenerate byte-for-byte, preserving their geometry for saved runs. Track previews and replay canvases now draw deterministic tyre stacks and barriers on the grass verge with no new asset requests.

The easy starter still finishes in 168 steps. A five-seed sweep selected seed 19 for offspring robustness. Across three separate mutation batches of 100 offspring with rate 0.1 and strength 0.3, the old starter finished 205 times and the new one finished 233 times. Neither starter's tested offspring completed Monza. The dedicated Monza starter finishes in 352 steps and was selected from generation 148. At generation 220, 34 of 50 trained cars finished. Both starters are available in the new-run form.

Training commands:

```bash
php artisan neuro:pretrain --track=easy --seed=19 --population=50 --generations=220
php artisan neuro:pretrain --track=monza --seed=19 --population=50 --generations=220
```

111 tests passed. Chromium rendered Monza at 390 px and 1440 px, and the Monza starter produced finishers in the first generation. Reviewed locally after the worker pool reached its limit.

Next: race mode and administration.

## 2026-12-05 – Keyboard race and administration

F21 and F23 now have a desktop race against the highest-fitness saved car. The AI path is computed in PHP and delivered without weights. Both cars launch after the same three-second signal. Leaving the canvas or pressing Escape pauses the race. Player results stay in the browser.

F24 and F25 now have paginated admin pages for accounts, tracks, and runs. The admin gate runs before target lookup, and every mutation rechecks the actor in its transaction. Account changes protect the acting admin's own account. Deletes use the existing cascades and show their scope before confirmation.

SQLite now takes the write lock before reading state in these transactions. A two-process check produced generations 2–5 with consecutive numbering, and simultaneous reciprocal demotions left one administrator. Legacy generations with no per-car fitness can race, continue and transfer from their stored genomes.

121 PHP tests and three JavaScript physics checks passed. Chrome and Firefox covered 390 and 1440 px, desktop countdown and keyboard controls, and admin role changes. The clean-install setup and seed also passed. A forced 45,000-step sample took 0.522–0.686 seconds per generation across seven trials on the development laptop. N6 still needs the school PC measurement.

Next: sync the private changes into the school stack when requested.

## 2026-12-05 – PHP 8.3 clean install

The old lock selected Symfony 8.2 packages requiring PHP 8.4.1. Composer now resolves against the declared PHP 8.3 baseline. Only Symfony packages changed, and Laravel stayed at 13.44.1. A clean install, seed, and all 121 PHP tests passed on PHP 8.3.37 and on the development laptop's PHP 8.5.12. Composer reported no locked dependency advisories.

## 2026-12-05 – Release rehearsal and training trials

The complete app, including comparison, guest browsing, Monza, race, and administration, was replayed above school PR #34 in a temporary checkout. It merged cleanly with school `main`, and the app files matched the private branch. Setup, seed, all 123 PHP tests, and three JavaScript physics checks passed. The PHP suite also passed on PHP 8.3.37. The same 45,000-step sample took 0.449–0.462 seconds on PHP 8.3 in a container on the development laptop. Firefox confirmed canceling a deletion preserves the item and that confirmed run, track, and account deletes work in an isolated database.

A long-budget sweep used random starts with seeds 1–16, 50 cars, six hidden neurons, mutation rate 0.1, strength 0.3, and 360 generations per run. All 16 runs on each preset found at least one finisher. The fastest saved cars took 264 steps on medium and 427 on hard.

A separate paired trial used seeds 1–12, 30 cars, and an 80-generation budget. The transfer group started from the easy model with one unmodified car and mutated copies. Both groups used the same six-neuron architecture and mutation settings. Median generation is among successful runs.

| Preset | Start | Runs with a finisher | Median first finish |
| --- | --- | ---: | ---: |
| Medium | Random | 12 / 12 | 11 |
| Medium | Easy transfer | 12 / 12 | 9 |
| Hard | Random | 12 / 12 | 22 |
| Hard | Easy transfer | 8 / 12 | 32 |

The hard preset is a useful example of negative transfer under this budget. School submission and a performance measurement on the school PC remain open.

## 2026-12-05 – Repeatable school-PC training benchmark (N6)

Run `php tools/benchmark-training.php` in the installed app on the school PC. It creates a separate temporary SQLite file, migrates it, loads the four official presets and removes the file at exit. No account or running web server is required.

For each track, seeds 1–5 start from random weights with 30 cars and six hidden neurons. The timer measures the second generation, including reading the previous weights, evolution, simulation and saving the result. On the development laptop (PHP 8.5.12), median times were 31 ms on easy, 19 ms on medium, 17 ms on hard and 20 ms on Monza. The highest individual time was 36 ms. Early crashes shorten these samples, so they do not establish worst-case performance.

A separate stationary-driver sample disables early stall termination to exercise all 45,000 simulation steps. It took 0.452 s without a database write. A second launch with an empty application database confirmed the application file stayed empty and the temporary benchmark database was removed. N6 remains open until the same command is measured on school hardware.

## 2026-12-05 – Starter for every preset, starter trial

Every preset ships its own starter (presets.php names the file). `php artisan neuro:evaluate-starters` drives each starter on each preset with unchanged weights:

| Starter | Lehká | Střední | Těžká | Monza |
|---|---|---|---|---|
| Lehká | 168 | DNF | DNF | DNF |
| Střední | DNF | 264 | DNF | DNF |
| Těžká | 174 | 274 | 432 | 362 |
| Monza | DNF | DNF | DNF | 352 |

Only the hard-track starter generalises; the others learned their own track. That is the transfer story for the defense: a car that learned a harder track with ice and a bridge drives easier tracks too, not the other way round.

The track page can try all four starters on any track (`?trial=1`) and link the run form with the best one preselected. 132 tests.

Review: done by hand (no worker available). Checked admin actions (gate, self-protection, row locks), that no route writes a race time (F23), privacy of `?starter=` and the trial, and PHP 8.3 compatibility. No blocking findings.

## 2026-12-06 – Final cleanup and defense notes

All work through PR #11 is in school PR #35 (stacked on #34); the school copy matches this repo except `radek.txt` and passes 132 tests. `docs/obhajoba.md` walks through one training request, the learning core with a worked forward pass, permissions, data, likely questions and the demo. Every number in it was checked against the code or this log. A dead-code sweep found no unused routes, views, JS exports or CSS classes. It did find stale comments that still described three presets and one pretrained model, and an admin delete warning that left out the user's own runs on other tracks; all are fixed. The unused 3D assets in `public/assets/racing/` stay for the optional 3D replay. Open: N6 measured on the school PC.

## 2026-12-06 – Livelier 2D replay, Form Requests, future plan

Tomáš chose to keep 2D and make it feel more alive instead of building the 3D replay. Every new effect explains the simulation: the best car draws its five sensor rays (`public/js/sensors.js`, a copy of `Car::sensors()`), crashes leave a fading red ring and then a ×, finishes pulse green, and timing-tower rows flash when a car stops. Playback is now time-based and interpolated, so it no longer runs faster on 120/144 Hz screens. A new node test checks the JS rays against PHP on 14 poses, including water and rays leaving the grid; it fails if the out-of-grid check is removed. Screenshots at 390 and 1440 px checked; the first crash marks were too faint and got more contrast.

Earlier today: a requirements check traced every F/N item to code and tests and found nothing missing; N9 now holds literally (login, registration and role changes use Form Requests). `docs/plan.md` has a ranked "Co dál po odevzdání" list. 132 PHP tests and 5 JS tests pass.

## 2026-12-07 – N6 measured on the presentation laptop

Tomáš presents the app from his own laptop, so N6 now names that machine instead of a school PC. `php tools/benchmark-training.php` on an Intel Core Ultra 9 285H with PHP 8.5.12: a normal generation 2 including the database write took a median of 0.020–0.041 s across the four preset tracks (max 0.053 s, seeds 1–5), and the full 45,000-step worst case took 0.453 s against the 2 s limit. Every requirement is now met; what remains is merging the school PR stack and defense practice.
