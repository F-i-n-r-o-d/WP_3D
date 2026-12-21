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

## 2026-12-07 – Training in the background

Tomáš asked for the app to work much better; the 10-generations-per-click limit was the biggest brake. "Trénuj" now only raises `training_runs.target_generation` (up to 100 per click, 1000 per run) and queues `TrainRunJob`, which trains one generation per transaction until the target is reached. The page polls `/runs/{run}/progress?after=N` every 800 ms, follows the newest generation in the numbers and bars, shows a progress bar and a "Zastavit" button, and resumes polling after a reload. `composer dev` now runs `php artisan neuro:dev`, which starts the server and a queue worker together.

What did not work at first: the worker only picked up jobs every 3 s (`queue:work --sleep` default), and progress requests stalled for 3–5 s because SQLite in rollback-journal mode blocks readers during the worker's commits and the database session driver had to write on every poll. Fixed with WAL mode, `--sleep=1` and file sessions. Measured: 100 generations on Monza in about 7 s with the page updating every poll. 138 tests pass, 7 of them new for the queue flow (target capping, stop, failed job, progress filtering, permissions).
## 2026-12-07 – Editor on phones, line and fill tools, random tracks

The editor now uses pointer events, so it works with touch and pen, and phones get a scrolling tool row instead of a "desktop only" notice. Shift+drag draws a straight line and a fill tool fills a connected area. "Náhodná trať" generates a smooth seeded loop.

The first generator put the finish 10 cells behind the start on open road, so the shortest way to the finish (and the BFS fitness) was to turn around. It now cuts the road with a grass wall right behind the start, like the Monza straight, and checks with a BFS that the finish is more than half a lap away, trying other start positions if a tight bend leaks. A node test over 200 seeds fails without the wall ("start is 10 cells from the finish"). On a 390 px phone the tool row first widened the page to 727 px: a fieldset's default min-width and absolutely positioned radio inputs; both fixed and checked in Chromium.

## 2026-12-07 – Verified race times

The race against the AI now counts. The browser records one digit per simulation step, (steer + 1) * 3 + (throttle + 1), and posts the string when the lap ends. `App\Neuro\LapCheck` drives a fresh `Car` through those keys and returns the step count only when the car reaches the finish exactly on the last key; crashes, short laps and keys after the finish are refused with 422. Saved laps go to a new `race_laps` table, and the track page has a second board, "Řidiči · ověřená kola", with each driver's best lap.

Numbers: a cross-check drove 1,600 random and 100 lookahead laps (up to 547 steps) through both the JS and the PHP physics. Status and step count matched in every lap. Positions differed by at most 3e-14 cells in 2 laps, because V8 and PHP use different `cos`/`sin`; angles are identical, so the error does not grow. One recorded 521-step lap on the hard preset is now a unit test, and a Chromium run drove the same lap through the real race page, which showed "Ověřeno: 521 kroků, 1. místo".

Also fixed on the race page: the AI readout no longer jumps to its final time when the player finishes first (the final time is in the result text), the finished button says "Dojeto" instead of "Pozastavit", and the lights turn green for one second at the start.

Next: 3D replay with camera views.

## 2026-12-07 – 3D replay with camera views

The run page has a 2D/3D switch. 3D draws the same replay JSON with three.js: the ground is the 2D track drawing as a texture (up to 4096 px, anisotropic filtering), every car is the lod2 formula car with its own paint, and the start gantry and a grandstand are placed where their footprint is all grass. Nothing changed on the server; the simulation and replay endpoint are the same.

Five cameras (keys 1–5): TV posts every 90 steps beside the road that cut hard and zoom so the car keeps its size, a chase camera, an onboard view over the helmet, a helicopter and the whole track. Clicking a row in the timing tower follows that car. The caption shows place, car and speed; speed comes from the distance between path points, so full throttle reads 216 km/h (1 cell per step × 2 m × 30 steps/s).

What did not work at first: 30 cars start on the same spot and the onboard view was a wall of identical cars, so cars near the followed one now fade to ghosts. Easing the chase camera's position left it 40 m behind at speed on a slow machine; easing only its heading keeps it fixed behind the car. The 2D speed (4× real time) made a 3D lap last under 2 seconds, so 3D now plays in real time.

Checked in headless Chromium (SwiftShader) at 1440 and 390 px: all cameras, the tower pick, switching back to 2D and the remembered choice, no console errors. 162 PHP tests and the Node tests pass. Not checked: frame rate on a real GPU and on a real phone.

Next: 3D on the race page, then visual polish of the other pages.

## 2026-12-07 – Trackside models in 3D

The 3D replay now uses all trackside models: grandstands, pit wall, tyre walls, foam barriers, catch fences, kerbs and the gantry. `public/js/scenery-plan.js` places them from the track grid alone, with no three.js, so a Node test checks it. Each model is one InstancedMesh, so 100 fence panels are one draw call. A new "Shora" camera looks straight down at the followed car.

How a spot is classified: a circle of radius 10 cells, 3 cells out from the road edge, counts road cells and divides by what a straight road of the same width would put there. About 1 on a straight (fences), below 0.88 on the outside of a bend (foam, below 0.7 tyres and grandstands), above 1.35 at the apex (kerbs). Road from another part of the track is not counted, using the steps-to-finish search, or a parallel straight would look like a bend. Planning takes 11–25 ms per preset.

What went wrong first: I had the ratio backwards (barriers ended up inside bends). Neighbouring sections shared a border cell and every second one was dropped. The kerb direction from the 8 neighbours tilted 45° on stair-stepped edges, so it is now averaged over a circle. TV posts stood behind the catch fence and now stand 4 m from the road.

Checked in headless Chromium at 1440 and 390 px on Monza and the easy track: all six cameras, no console errors. 12 Node tests and the PHP suite pass. Not checked: frame rate on a real GPU.

Next: 3D on the race page.


## 2026-12-07 – Kaňon and Průsmyk replace Střední and Těžká

Tomáš wanted the two harder presets to be more fun. Both are drawn by `draw-presets.php` like before and keep the keys `medium` and `hard`, so existing runs and leaderboards stay attached to them.

- Kaňon (medium, road radius 4.2): a switchback up the left side, an S over a creek on a bridge, a tight hairpin at the top, sand traps (mud) at two corner exits.
- Průsmyk (hard, radius 3.2): four switchbacks, ice on the fast top section and before the last climb, a bridge over a frozen lake.

New starters (`neuro:pretrain`, 30 cars): Kaňon first finishes properly late, best car from generation 180 of 200 (465 steps, 17 s); Průsmyk from generation 230 of 250 (516 steps, 15 s). The old tracks needed 7 and 16 generations for a first finisher, so these are really harder.

| Starter | Lehká | Kaňon | Průsmyk | Monza |
|---|---|---|---|---|
| Lehká | 168 | DNF | DNF | DNF |
| Kaňon | 171 | 465 | DNF | 364 |
| Průsmyk | 174 | 472 | 516 | 363 |
| Monza | DNF | DNF | DNF | 352 |

The Průsmyk starter again finishes every track, like the old hard one. The Kaňon starter now also manages Lehká and Monza.

Next: hills, trees and themes in the 3D view.

## 2026-12-07 – Hills, themes and body motion in 3D

Tomáš wanted the 3D view to look like a modelled game: hills, scenery, height and some car physics. He chose height and car motion as visual only (the simulation, replays, leaderboards and starters stay valid) and one landscape per preset.

- `terrain.js` (no three.js, Node-tested): one height per cell corner over the grid plus 140 cells around it. Road height = two layers of smooth noise (140 m and 66 m waves). Beside it the ground rises or falls with a distance-from-road field (same chamfer trick as the scenery plan), and mountains grow from 150 m out. Lakes sit 1.2 m below the bridge. Trees and rocks grow in clumps at least 14 cells from the road. Built in 40–70 ms.
- `landscape3d.js`: one vertex-coloured mesh (about 167k corners) and the track drawing on the same corners with a transparent grass layer, so road and ground cannot cut through each other. Sky dome, theme lights and fog. Trees are low-poly instanced meshes: 300–1700 per track, a handful of draw calls.
- Cars: position on the ground, pitch and roll from the slope, roll out of corners up to 3.4° and pitch up to 2° from acceleration, all derived from the replay path.

What went wrong: the snow theme's snow line of minus infinity made every ground colour NaN, which draws black (now a test). Bridge corners were pulled down to lake level. A TV post stood inside the pit garages, so posts now keep clear of buildings. The first mountains rose 150 m within 130 m of the track and looked like walls; they now start further out.

Checked in headless Chromium at 1440 and 390 px on all four themes, no console errors. 17 Node tests and 163 PHP tests pass. Not checked: frame rate on a real GPU or a phone. The terrain is about 330k triangles, so a weak phone may struggle.

Next: dust and spray particles behind the followed car, and 3D on the race page.


## 2026-12-07 – End-to-end pass after the 3D scenery

- What: a Playwright pass over every flow at 1440 px and 390 px (register, wrong password, login, editor save, run create, queued training, 2D/3D with all six cameras, race, runs list, starter trial, transfer run).
- Result: 0 console errors, 0 failed requests, no horizontal overflow on the phone. Two layout bugs fixed: the rename/delete block above the replay was a stacked form with no styles (now one compact row with a "Trénink #N" placeholder), and the score chart letterboxed in wide panels because of fixed 360-unit coordinates (the viewBox now follows the real width and redraws on resize).
- Next: training visualisation and a less generic look, after picking a direction from mocks.

## 2026-12-08 – Live training view

- What: the run page now follows a running training job like a live broadcast (Tomáš picked mock A plus B's stinger). The replay plays a generation to the end of its lap, then switches to the newest one; a ŽIVĚ bug, a lower third (P1 and cars still on the track), fading best lines of the five previous generations, and a yellow wipe before each replay.
- Before: numbers followed training but the replay stayed frozen until the job ended.
- Found while testing: on this laptop 30 generations of the easy track train in about 2 s, so the first poll already brings ~20 generations and the live view shows roughly two laps. The final jump now waits for the playing lap, so it never cuts mid-lap.
- Next: graphics pass on the rest of the page in the same broadcast language.

## 2026-12-09 – Redesign as a record attempt, 1000 cars, Google sign-in

Tomáš found the app looked poor past the first screen and asked for the training to feel like the YouTube videos "can 1000 AIs beat a world record on this track?". He picked direction A ("Světový přenos") for the whole app with C's track pages from the mock `design/mocks/2026-12-09-record-attempt.html`.

- What: every track has a record (the fastest lap of any training on it). The run page shows it as a purple ghost, counts the gap to it in three sectors, and charts every generation's best time against it. The page also shows the brain of the watched car (inputs, hidden layer, outputs along its path), how the car was bred and its family tree.
- Population up to 1000 cars. All of them train; the replay carries the 30 best with their original numbers, the others only leave the place where they stopped.
- Track page as a challenge: 3D overview, medals (bronze = finish, silver within 1.5× the record, gold within 1.15×), my best time. Track tiles show the map and the record. Times are seconds everywhere (30 steps = 1 s).
- Sign-in with Google through Laravel Socialite, next to the e-mail form.
- New tokens (Archivo wide and Barlow, near-black page, red for the action, purple only for the record), and every page restyled: home, sign-in, lists, the run form, the race, the admin tables. `DESIGN.md` describes the direction.

Numbers, measured on this laptop through the real page: 1000 cars × 5 generations on Monza trained in 4.0 s, about 0.8 s per generation. One generation of 1000 cars stores about 1.1 MB of genomes (110 kB for 100 cars), so 100 generations of 1000 cars are about 110 MB in SQLite. 215 PHP tests pass. Screens checked in headless Chromium at 1440 and 390 px with no console errors and no horizontal overflow.

What did not work: the first run page put the brain panel over the finish of the track, so the tower and the brain moved into one left rail and the canvas keeps clear of every overlay.

Not done: the record ghost is not drawn in the 3D view, the race page has no 3D, and the 3D frame rate is still unchecked on a real GPU and on a phone. The genome size of 1000-car runs needs a decision (accept, round the weights, or drop the genomes of old generations and lose their lineage).

Next: decide on genome storage, then the ghost in 3D.

## 2026-12-09 – Whole generation as a swarm, 3D first, deep design pass

**What and why.** Tomáš said the project "does not look that good" yet and chose three things: a real swarm, 3D first with the ghost, and a deep design pass.

- **Swarm.** `/runs/{run}/generations/{n}/swarm` returns every car of a generation as a thinned path (every 3rd point, tenths of a cell). 2D draws it as three `Path2D`s, 3D as one `InstancedMesh`. It replaced the stored end points (`ends` column and migration removed). Measured for 1000 cars: 0,5–0,6 s to compute, 144–183 kB JSON (about 22 kB gzipped), cached for a day; 61 fps in 2D, 60 fps in 3D at 1440×900 on the Intel Arc iGPU.
- **3D first.** On screens from 900 px the run page opens in 3D on the TV camera; the record ghost is a see-through purple car with a dashed line on the road. A phone starts in 2D.
- **Design pass.** Critique (my own plus one delegated review): strong above the picture, a stack of equal small sections under repeated small labels below it, and the train button low on the right. Changed: one console under the picture (chase + train), a headline computed from the data over the record chart, the studio as one section with three views, no small label above any heading in the app, the home page as a full-width stage, themed selection, caret and scrollbars.

**What worked.** Thinning the paths on the server kept 1000 cars at about 150 kB. Screenshots of four run states (near the record, far from it, no finisher, empty) caught things no test would: time labels overlapping in the chart, a 300 px empty chart when nobody finished, and the 3D TV camera standing inside the start gantry on Kaňon.

**What did not.** The Impeccable detector could not run (its launcher has Windows line endings), so the critique had no automated half. Free review workers were mixed: one real finding (the swarm cache key ignored its thinning step), one false alarm (`InstancedMesh.dispose()` does not free shared geometry; checked in the vendored three.js and by switching generations in 3D).

**Numbers.** 217 tests pass.

**Next.** 3D on a real phone is unverified. The best car is usually an elite copy, so the breeding view often has little to show; picking the best bred car instead is an option. `best_time` stored per generation goes stale after a track edit.

## 2026-12-09 – Water as a river and a lake

**What and why.** Tomáš: "fix the water, it is just a circle and looks really bad". The lake under each bridge was one stamped disc in the preset files, painted in two flat dark blues, and in 3D just a hollow in the ground with the drawing on it.

- **Shape.** `draw-presets.php` now draws rivers (the brush follows a curve, swells and narrows, and thins to a trickle at a loose end) and lakes (overlapping blobs). Kaňon: a river through the canyon. Průsmyk: a mountain lake with a creek.
- **2D.** Four layers like on a map: wet bank, shallows, body, channel.
- **3D.** The bed slopes down from the shore (0,15 m at the bank to 1,8 m), and a see-through sheet with lighter shallows lies 0,5 m under the road's level.

**Checked.** The drivable cells of all three redrawn presets are identical to the old files (compared cell by cell), and each track still has one bridge; a bridge drives like road, so lap times and records do not change. 217 tests pass.

**Note.** An existing database gets the new water with `php artisan db:seed --class=PresetTrackSeeder` (the seeder updates the presets in place).

## 2026-12-10 – Polish pass over the whole site

**What and why.** Tomáš after the deep pass: "definitely looks a lot better but polish it a bit more, also for the whole site". Every page was opened at 1440 and 390 px and compared side by side.

- **Edges of the app.** Own error pages (403, 404, 419, 429, 500, 503) instead of Laravel's white default, a footer, a favicon, a page description.
- **One language for the same thing.** Selected is white everywhere (admin tabs, editor tool, studio rail, switches); messages have a square marker instead of a side stripe; all sliders share one look.
- **Runs list.** Each row starts with the map of its track; the track data is printed once per track.
- **Training page.** The breeding view follows an elite back to the generation where it was really bred; a short lap is no longer replayed in a second; on a phone the train button comes right under the picture.

**What worked.** Contact sheets of all pages at once made the inconsistencies obvious (three different "selected" styles). **What did not.** No worker had budget left and the swarm's free models may train on inputs, so the review of about 290 changed lines of scripts was done by hand along a list of edge cases; it found one defect (several error messages laid side by side).

**Numbers.** 219 tests pass.

**Next.** 3D on a real phone and on the race page; a tag for the run that holds the track record in the runs list.

## 2026-12-10 – Training simulator: tracks to choose, a score against overfitting, a lab of settings

**What and why.** Tomáš: the site looks better, but a user does not know what to do, drawing a track is hidden and hard, the time to beat is too busy, and the settings should offer more (activations, optimizer, loss) so it feels like a training simulator. His decisions: one population with one epoch budget that he spends on tracks of his choice; the full set of settings; the simpler time to beat on both pages.

- **One run, many tracks.** A run has an epoch budget (10–1000). Every generation remembers the track it trained on; the run moves only between trainings. Replay, chart, race and record all take the track that is on screen.
- **Overall score.** After every generation its best car drives every preset track: up to 50 points for the share of the track, 50 more in the finish by time. The score is the average over the presets, so learning one track by heart does not pay.
- **Lab.** Activation (tanh, ReLU, SiLU, sigmoid), optimizer (genetic algorithm, evolution strategy, random search), crossover, score function, elites, tournament size, mutation decay. The form explains each one with its machine-learning name and one sentence and draws the network and the activation curve live. Adam, SGD and a learning rate are not offered: there is no gradient here; the real counterparts are named as such.
- **One line makes a track.** The editor smooths one dragged line into a road with start and finish; a line that ends where it began becomes a circuit.
- **Guidance.** Three steps on the home page with "continue your training", a draw banner on the track list, one sentence "Co teď" on the run page, the overall score in the runs list.
- **Time to beat.** One row of three numbers (record, best, gap) on the run page and on the track page; sectors only while a car is chasing; medals as one row of marks.

**Numbers.** 259 tests pass (219 before). Run 9 in the dev database: 26 generations on Lehká only gave an overall score of 27.6; 10 more on Kaňon raised it to 67.6 (Lehká 94.0, Kaňon 83.4, Průsmyk 5.0, and Monza, never trained on, 87.8). One generation of 1000 cars takes about 1.4 s with the score table (1.2 s without).

**What worked.** Default settings draw the same random numbers as the old fixed recipe, so old runs replay identically (a test compares them). Putting each preview under its step on a phone with `display: contents` instead of a second layout. **What did not.** A worker brief sent without a named target went to a free model and was cancelled within seconds; the paid worker had no budget left, so everything including the review was done by hand. The review found three defects: deleting a visited track cut generations out of the middle of other runs (now the generation only forgets the track), a train request without budget still moved the run, and the budget could be lowered under a running training.

**Next.** A small experiment that compares the activations and the three optimizers on the same seeds, so the lab has numbers to show at the defense. 3D on a real phone is still unverified. A track that its owner makes private stays listed in the score table of other people's runs that trained on it.

## 2026-12-11 – Settings experiment: measured numbers in the lab

**What and why.** Tomáš chose "compare the settings" as the next step, so the lab can show at the defense what each choice really does instead of what it should do. `tools/compare-settings.php` trains the default recipe and eleven variants, each with one setting changed, on the same 20 seeds (100 cars, 30 generations on Lehká, then 30 on Kaňon) and writes `resources/lab-results.json`. The new-run form prints each choice's average overall score and an arrow ▲/▼ when the difference is bigger than chance.

- **Seeds 1000 apart.** Generation n of a run draws from seed + n, so seeds 1 and 2 would share random streams one generation apart.
- **Chance test.** Every variant ran on the same seeds as the default, so the comparison is seed by seed: d = variant − default per seed, and the difference counts as real only when the mean of d is more than twice its standard error (about 95 % confidence, a paired t-test with 2 instead of 2.09).

**Numbers** (overall score, mean ± SD over 20 seeds; default 62.4 ± 7.7, from 37.6 to 67.9):

| Variant | Score | Difference to default |
|---|---|---|
| no elites | 67.8 ± 8.9 | +5.4, real (95 % interval +0.3 to +10.5) |
| evolution strategy | 63.4 ± 9.1 | chance |
| one-point crossover | 62.5 ± 10.0 | chance |
| SiLU | 61.6 ± 10.7 | chance |
| distance only | 59.5 ± 9.0 | chance |
| tournament 7 | 59.0 ± 9.3 | chance |
| decay 0.97 | 58.8 ± 15.1 | chance |
| ReLU | 58.3 ± 14.7 | chance |
| sigmoid | 54.5 ± 14.5 | −7.8, on the edge, counted as chance |
| average speed | 50.5 ± 18.7 | −11.9, real |
| random search | 32.5 ± 11.5 | −29.8, real; finished Kaňon on 2 seeds of 20 (default 19) |

**What worked.** Learning beats random search by about 30 points on every seed, and a badly chosen score (average speed) clearly hurts: both are the points worth showing at the defense. **What did not.** Pairing by seed helped less than expected: a variant's score on a seed barely follows the default's score on that seed (correlation −0.28 to +0.21), probably because a changed setting consumes the random numbers differently, so the two runs part ways after the first generation (a hypothesis, not measured). Scores also come in steps (about 38, 56–68 and 86–87) that match how many preset tracks the best car finishes, so the mean is coarse. With eleven comparisons at 95 %, about one false alarm is expected; "no elites" at +5.4 is the likely candidate and needs a rerun on new seeds before it is believed.

**Next.** Rerun "no elites" and sigmoid on 20 fresh seeds. 3D on a real phone is still unverified.

## 2026-12-16 – Seasons on real circuits and an unseen exam

**What and why.** Tomáš wants the game to be about transfer: as team principal you choose the circuits your cars train on, and a frozen champion gets one drive on a circuit it never saw. Monaco, Silverstone, Spa and Monza GP come from bacinger/f1-circuits (MIT) and the Nordschleife from OpenStreetMap (ODbL), all at 5 m per cell, closed laps, with a BFS check that no lap can be cut short. Each track now carries its own step limit (2.5 × lap cells). The Nordschleife is marked `is_exam` and a guard keeps it out of every run, race, lap, list, record and board drive. A season is ten generations per stint, up to six stints, then `/sezona` sends the chosen champion onto the exam once and stores the result. The study page `/jak-to-funguje` explains the architecture for the defense.

**Numbers.** A hand-written reference driver finishes every circuit within its step limit (Monaco 747 of 1668 steps, Silverstone 1262/3024, Spa 1500/3536, Monza GP 1216/2954, Nordschleife 4337/10400), so the limits are fair. A demo season of 10 generations on Monaco and 10 on Spa (100 cars) trained in 1.4 s and its champion crashed 0.6 % into the Nordschleife after 47 steps. 344 tests pass.

**What worked.** One shared fixed scale made all five circuits comparable, and the reference driver turned "is this limit fair?" into a measurement. A server-side exam flag plus a scope (`Track::trainable`) is one place to keep the exam unseen, and eight tests pin every way onto it. **What did not.** Workers committing in the shared checkout pulled unfinished files into a docs commit (fixed forward; commits now name their paths). The exam read its landmarks from a Track property that never existed, so it could not say where a champion stopped; the landmarks were in circuits.json all along and `Track::circuitInfo()` now reads them. Suzuka needs a bridge over its crossover and waits.

**Next.** The breakthrough replay in the chosen look (overhead map, the old crash point against the new car, sensor rays and controls). A longer season experiment to see whether any training mix transfers at all.

## 2026-12-16 – Breakthrough replay on the season page

Each completed stint now has its one moment worth watching. `BreakthroughService` drives the best car of every generation in the stint once on its circuit. The record holder's stop point is the corner, and a generation counts as through only when it gets 12 cells (60 m) past it. Small gains move the record but keep counting the same corner. Of several breakthroughs, the one that ended the longest wait is shown. Without one, the page shows where the field keeps stopping instead, as the plan asked: show only genuine events.

The page follows the chosen look (B with C's rays). The whole lap is drawn as a flat road at true scale, so Monaco stays a line. Next to it, the corner zoom uses the real road texture: the old path is dashed and ends at a red ×, the challenger is white with its five rays, and a steering/throttle readout sits in the corner. The caption names the breakthrough only after the exit. With reduced motion the replay opens as a still of the whole comparison. A slider scrubs it.

Results on the screenshot database: Silverstone stint 1 has gen 5 past the spot where 4 generations had ended. Spa stint 2 has 10 generations stopping at La Source, shown as a stuck stint.

Two bugs found on the way. A season's run could be stopped or retrained from its run page, which would have shifted every later stint off its 10-generation block. The run policy now refuses update for season runs, admins included. Circuit tracks also raised a null-offset deprecation in `theme()`.

Line widths first used the canvas's width ratio, which is wrong under `object-fit: contain` for a tall zoom, so the cars almost vanished. They now use the displayed scale.

Next: a pre-PR review of the branch, then Suzuka's bridge.

## 2026-12-16 – Campaign engine: plan once, train, test on unseen tracks

**What and why.** Tomáš rejected the stint-by-stint season: he wanted an IOAI-style game where everything is decided before training and the final test shows overfitting. The backend for that now exists next to the season, which the UI will replace. A plan (`App\Campaign\Plan`) is up to 3 tracks in order, a split of 60 generations and 300 cars across them, a start (scratch or one of three mystery brains), a method (genetic, evolution strategy, policy gradient, random search) and a learning curve (constant, decay, warm restarts). A queued job trains it without any input. The final test sends the 3 best cars onto the training tracks and onto 2 drawn untrained tracks plus the Nordschleife, with 4 × the normal time: a slow car passes, a car that crashes, stalls or runs out of time fails. Rules and thresholds are in [campaign-plan.md](campaign-plan.md).

**Numbers.** Three real campaigns on the seeded database, seed 42: a three-track curriculum from scratch trained in 14.0 s and finished 7 of 9 test drives; all 60 generations and 300 cars on Lehká took 21.3 s, finished 3 of 3 at home and 0 of 9 on the test (overfit); mystery brain 2 with policy gradient on three tracks took 20.8 s and finished 9 of 9. The Nordschleife test replay is about 80 kB and builds in 0.2 s. 448 tests pass (35 for the plan, 29 for the engine).

**What worked.** Writing the learning curve out as 60 numbers at plan time means the plan screen and the trainer cannot disagree. Keeping start and method as two choices instead of one "strategy" list made every pair valid. A partial unique index allows one training campaign per player without a lock. **What did not.** Every job sent to a free worker failed with a spent daily allowance, so all pieces were written in the main thread. A test that tried to evolve an overfit car was dropped: cars trained on two short corridors happened to drive the long ones too, so the verdict is tested through its thresholds and the crash through an L-shaped test track instead.

**Next.** Three mocks of the plan, training and result screens for Tomáš's pick, then the pages on `/sezona` and removal of the season code.

## 2026-12-16 – Campaign page, 3D fixes and polish

**What and why.** Tomáš picked mock A (strategy chart), so `/kampan` replaced the season page: plan, training and test on one page. Then he asked for the 2D maps to match the app's 3D look and for 3D to look better live. Checking the page in a browser at 390 px and desktop width found six real bugs, each fixed with a test where logic was involved: the campaign page had no three.js import map, so 3D never started (now one shared partial with a test of the import graph); a replay's first frame could be negative and froze the 2D view; the hidden 2D canvas was measured at 0 px and threw on every draw; the status line kept an old error; the test replay of the Nordschleife returned 404 because route binding hides exam tracks, so the exam endpoint now looks the track up itself; and the phone layout broke track names mid-word.

**3D.** ACES tone mapping washed the grass to mint and AgX was still pale; Neutral tone mapping with the sky light at 1.1 keeps it green. TV cameras sometimes filmed the car through the pit garages; a post now films only when its line to the car is clear of buildings.

**Numbers.** On a three-track campaign (Lehká, Monako, Silverstone, from scratch, genetic, decaying curve) the verdict was "Naučeno nazpaměť": 6 of 9 drives finished on the training tracks and 3 of 9 on the test, and only the Nordschleife was finished. 421 PHP tests and 20 browser-module tests pass.

**What did not.** Most free workers ran out of their daily allowance, so most of the pieces were written in the main thread. The ground still looks soft near the car on large circuits.

**Next.** Tomáš's review of PR #30, then a test on a real phone.

## 2026-12-16 — Suzuka and campaign verification

Added Suzuka as an open circuit without a starter model or record. A flat crossing would have let cars skip half the lap. The distance map, sensors and driving physics keep both roads separate. A scripted reference car completed the 5,803 m layout in 1,613 steps, passing below at step 654 and above at 1,312. The importer reproduced the grid byte for byte.

An isolated 60-generation campaign trained on three tracks including Suzuka and replayed all six results. The local queue now uses persistent SQLite. The overview initially clipped the circuit on narrow screens. After adjusting camera distance, the full circuit fit at 390 and 1366 px. Targeted checks passed (150 PHP, 28 JavaScript). A physical phone check remains.

## 2026-12-16 — Trackside graphics

The requested graphics pass keeps all placement in the renderer. Suzuka now has 119 cones, 28 flags, 13 marshal stations and 134 tyre wall sections (previously 22). Repeated shapes share instanced meshes. The static overview redraws when the models arrive. Removed duplicate kerb panels after the chase view showed them cutting across the asphalt.

Checked the same scripted lap at 1440 and 390 px and verified placement on all ten tracks. Two replay disposals released all 55 tracked instanced resources per scene. Fine grass and asphalt detail now repeats at a fixed scale. Painted edges can still soften on long tracks. Physical phone performance remains unverified.

## 2026-12-16 — More life around the track

**What and why.** Tomáš asked for more models and more life by the track, mainly for the TV camera. The planner now places sponsor boards, crowd banks, hospitality tents and team trucks. On Silverstone that is 578 boards, 597 crowd spots, 11 tents and 5 trucks. The renderer draws them as instanced meshes. Crowds hop and flags wave in the shaders from one shared time uniform, so the extra life costs no JavaScript per instance.

**What did not work first.** Trucks never appeared, because boards and fences had already claimed their band. Trucks are now placed first, 5 to 9 cells out. Capping the crowd with a slice bunched it on one part of the lap. Even sampling to 600 spots spreads it over the whole lap. Without the cap the Nordschleife would draw about 58 000 people. All flags waved in step until each instance got its own phase. Long sponsor names were cut off on the board until the font was fitted to the width.

**Checks.** 35 browser-module tests pass, including overlap, determinism and TV sightline tests for the new props. The TV view was checked on Silverstone at 1366 and 390 px.

**Next.** People on the grandstand seats, and a frame-rate check on a real phone.

## 2026-12-16 — Project finished

Tomáš called the project done. The campaign, the real circuits with Suzuka, the 3D trackside and the study page are in one branch for the teacher's review. Checks at the end: 430 PHP tests and 35 browser-module tests pass. Still unverified: frame rate and layout on a real phone.

## 2026-12-20 — School campaign build

The campaign now learns with grip, slope and a target speed. The three selected cars get a skippable 12-second broadcast opening on each test circuit. Verified a fresh SQLite migration and seed, 486 PHP tests with a 768 MB limit and 159 JavaScript tests. The default PHP memory limit was insufficient for the full suite. Use a fresh database or back up before upgrading. The physics reset removes previous training data, race laps, queued jobs and retired presets.

## 2026-12-20 — GT broadcast close-ups

Rebuilt the three GT bodies for the low TV camera. Curved wheel arches, split spokes, fixed calipers and twin exhausts fit in seven meshes per car. Cup uses 5,756 triangles, Endurance 4,620 and Prototype 4,956. Checked ten liveries and the 3D broadcast at 1,200 and 390 CSS pixels in Chromium. Physical phone performance remains unmeasured.

The skippable 12-second test opening now shows each car arriving under light braking with a short exhaust plume. The first rear view exposed an ordering issue where the transparent road hid the plume. Drawing the plume after the road restored it. Fans raise their arms and canvas roofs move with the flags. All 33 approaches passed the road check, all 161 JavaScript tests passed, and the Suzuka WebGL smoke test exercised the handoff to replay. Race paths and training are unchanged by this visual update.
