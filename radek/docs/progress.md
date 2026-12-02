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
