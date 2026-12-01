# Progress

## 2026-12-01 – Neuro core

Pure-PHP core in `app/Neuro` (TrackGrid, NeuralNetwork, Car, Simulation, Evolution), 28 unit tests.

Benchmark on a 160 × 100 ring track, 30 cars, hidden layer 6: one generation takes 0.01–0.03 s (about 3 000 simulated steps). The worst case of 30 × 1 500 steps is roughly 0.3 s, well under the 2 s budget (N6). 1 car reached the finish in generation 1 and 13 by generation 10, so evolution works.

Bug found in review: the first NeuralNetwork draft read each output bias right after that output's weights. With one output that is the same thing, so the first tests passed. A two-output test caught it.

Next: Laravel side (migrations, models, train endpoint).

Review (done by hand, the reviewer workers could not start): no blocking bugs. Known limitation: a car moving diagonally can pass between two grass cells that only touch at a corner, because collision checks only the cell where the car ends the step. Brush-drawn walls are several cells thick, so this is left as is.
