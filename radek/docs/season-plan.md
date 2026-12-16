# Neuroauta · Can your car drive a circuit it has never seen?

Revised plan · 16 December 2026 · Supersedes the earlier concept

You run a racing team. You choose where a population learns, watch it break through a difficult corner, then nominate one brain for a single drive on the full Nordschleife. A lap record at Monza is useful evidence of speed. The final result shows how much the car learned that works elsewhere.

## One season, from the player’s seat

**Choose a first circuit.** The proposed roster adds four real F1 circuits to Monza. All four open immediately with no starter, seeded result or ghost. Leave existing Monza history intact. Nordschleife is visible from day one as the final test. Show its map and the rules, never a practice button.

**Run a stint.** Start with one action, „Začít trénink“. Trial budget for playtesting: 100 cars × 10 generations per stint, six stints per season. Show six spaces for circuit names, filled as you go. The actual budget needs a timing test. Keep advanced settings in the existing lab. Let a player repeat a track, switch or submit early.

**Make one decision.** Imagine the cars master Monza’s straights but scatter at the first chicane. The replay shows the old stopping point. One car clears it. Offer „Zůstat v Monze“ to improve consistency or „Přejít do Monaka“ to practise tight bends. Explain what each choice tests. Never predict a guaranteed gain. If the team goes back to Monza it may have lost speed there.

**Compare.** At each stint boundary save the champion and its results on a fixed set of practice circuits. Compare the same two brains on the same roads. Before a finish, show distance reached. After a finish, show time. A team can see what travelling to another circuit cost it. Keep track records, practice comparisons and exam standings distinct.

**Commit.** Pick any eligible saved champion. Show its training history and „Odeslat na Nordschleife“. Confirm once that selection ends the season. Save the selected weights, network shape, activation, sensors, physics, start state and circuit version before evaluation. Exactly one car drives. No mutation, selection, best-of-many or stopping to retune.

**Reveal.** Start with the car on the line. Reveal progress as the replay reaches each landmark. A crash still earns a precise result, with a marker on the route and the last clean corner. Finishers rank ahead of unfinished cars, then by elapsed steps. Others rank by furthest valid distance along the course. No time record or purple ghost until someone finishes. A replay reads the same result. A new season starts a fresh attempt.

## The proposed practice calendar

Each entry pairs a real feature with a training hypothesis to test. No fictional tracks.

| Circuit | What to practise | Why the player recognizes it |
|---|---|---|
| Monza · existing | Recover from high speed before a chicane | Preserve the long straights and tighten the visual relationship between braking boards and turn-in. Keep the existing layout for old runs. |
| [Monaco](https://www.formula1.com/en/latest/article/explained-how-every-monaco-grand-prix-corner-got-its-name.5ClYqWmfpeUpsRJA6mDNaX) | Slow steering in confined space | A tight hairpin, close barriers and a strip of harbour water. Fade buildings that block the car. |
| [Silverstone](https://www.formula1.com/fr-FR/latest/article/explained-how-every-silverstone-corner-got-its-name.idMlxFC2gfN2ApcPmifxN) | Change direction without losing the next exit | Frame Maggotts and Becketts together against open airfield grass and broad run-off. |
| [Spa-Francorchamps](https://www.formula1.com/en/latest/article/highs-and-lows-which-f1-track-has-the-most-elevation-changes-.7I9JEcBw3R2AqXbnJ6hyvc) | Carry speed through a sequence of bends | Forest opens at Eau Rouge and the camera looks uphill toward Raidillon. Only teach gradient effects if physics supports them. |
| [Suzuka](https://ticketing.formula1.com/tickets/en/japan/general-admission-f1-suzuka) | Link turns with changing radii | Show the Esses and figure eight. Keep the crossing on separate road segments so neither sensors nor cars can jump decks. |

Check [F1 circuit outlines](https://github.com/bacinger/f1-circuits) and [TUM track widths and centrelines](https://github.com/TUMFTM/racetrack-database) as candidate inputs. Verify each layout year, coverage, provenance and reuse terms before importing. None is approved as a precision source yet.

## What makes the replay worth watching

Keep the existing dark broadcast design. Use the actual track as the main image, a white lead car, a small sector name and one changing number. With no valid record, omit the purple clock. On a phone put the decision below the replay and keep the road unobstructed.

The key shot is two cars entering the same corner. Align the previous best and the challenger at the entry gate. The earlier path ends where the car failed. Let the new car continue through the exit in real time. Only label a breakthrough after a valid exit beyond the previous best. Use a short caption such as „Poprvé za vlásenkou“. Leave the next bend visible so the player sees the next problem.

If generations 7–12 arrive together and 8 clears the bend, preserve 8 for replay. Do not lose it when the live view catches up. Respect manual scrubbing and offer stills with the same comparison for reduced motion. Show only genuine events. If no car improves, show the recurring failure point and a choice.

## The full Nordschleife

Use the [official 20.832 km lap](https://nuerburgring.de/info/nuerburgring/records?locale=en), excluding the GP loop and shorter tourist timing. Choose fidelity over fast training. The extra cost falls mainly on the exam because training never runs here.

1. Source a permitted, high-resolution centreline, boundaries or measured widths, elevation profile and timing line. Check orientation and landmark order. Validate against independent references at the Karussell, Brünnchen and Döttinger Höhe. Total length alone cannot establish geometry accuracy. Report length error, local deviations and missing elevation data before approval.
2. Build the road in metres with distance along the lap and ordered gates. Derive physics boundaries, sensor queries, map and 3D surface from the same reference. Prototype local high-resolution road sections before allocating a huge grid. Preserve consistent sensor ranges, vehicle dimensions and speeds across all five practice circuits and the test.
3. Require a forward start, ordered progress and a forward finish after a full lap. Test reversing, adjacent road sections, shortcuts, bridge crossings and leaving the course. No Monza-style gap, widened hairpins or stretched outline. Keep the existing editor and historical replays on their original physics.
4. Replace the old 1,500-step ceiling for versioned long circuits. At 30 steps per second it allows just 50 simulated seconds. Derive limits from a validated drive, record resource use and keep rendering speed independent. A worker timeout must resume or retry the same frozen entry without awarding another attempt.
5. Establish a legal full drive using an isolated reference controller. Never train the competing networks on Nordschleife. Keep geometry QA separate from game records. If most cars fail early, improve practice variety and progress feedback before changing the exam.

## Fairness and learning

**The important boundary.** TrainingService currently evaluates each generation’s best car across the score table. Simply hiding the result still runs the exam. Keep Nordschleife outside the training catalogue, score table, generic replay probes and starter selection. Check both new-run and switch-track requests on the server. Give the exam its own evaluation path.

**Transfer is the game.** Carry the current population between stints. Preserve earlier champions so switching is reversible at nomination. For comparable competition, start each ranked season from a controlled fresh population. Keep imports from existing runs in open play with their history labelled. Never use an exam result as a parent. This split is a proposal pending playtesting.

**Be honest about generalization.** A frozen network has no Nordschleife training. A returning human can still learn from past exams. Label the first attempt separately from repeat seasons. For the school experiment, preselect the recipe and champion rule before looking at test results.

**Test the main claim.** Compare Monza-only against a mixed calendar using the same seeds, starting weights, total car evaluations and selection rule. Repeat over paired seeds. Record finish rate and course distance for everyone, plus time among finishers. Report ties and failures. The previous Kaňon experiment tested evolution against random search. It cannot establish that a varied calendar wins here.

## Delivery order

1. **Prove the exam boundary and geometry first.** Trace every automatic drive. Verify zero Nordschleife simulations before submission, one immutable result under double submission and no training changes after replay. Validate the full loop and Suzuka crossing before committing to a renderer.
2. **Prove the game on Monza and Silverstone.** Play through two stints, return to Monza, compare champions and nominate one. Use a disposable stand-in course for iteration. Check whether a classmate can explain the decision without help.
3. **Choose the look.** Compare three phone and desktop mockups of the same breakthrough. Try a trackside shot, an overhead path comparison and an onboard view with sensor rays. Pick one before building. Then add Monaco, Spa and Suzuka. Check fresh and repeat seeding, empty records and historical Monza playback.
4. **Run the sealed trial.** Lock the geometry, rules, model and evaluation budget. Verify the paired comparison, replay integrity, mobile readability and failure recovery. Record observed timings before setting the final season length.
5. **Publish the explanation separately inside the project after approval.** Use the [study outline](study-outline.md). No architecture panels interrupt the game.

## Review, 16 December 2026

Checked against the code and real circuit data before implementation. Changes to the plan:

1. **One scale for the season.** The old presets use about 15.6 m per cell and a road about 125 m wide. That is too coarse for Monaco: its harbour front and the pool section are only 28 m apart, and the Nordschleife comes as close near the Karussell. All season circuits use 5 m per cell and a road about 20 m wide (radius 2 cells). A brain trained on the old presets meets a road a third as wide, so the season only counts the new circuits. The old Monza stays unchanged for old runs. The new one is called *Monza GP*.
2. **A closed lap without gates.** A two-cell wall cuts the road just behind the start line, and the finish lies just in front of it. Reversing hits the wall. The importer proves there is no shortcut: the shortest road path from the start to the finish must be at least 90 % of the lap. All five circuits pass.
3. **Suzuka is postponed.** Its figure eight crosses itself. A flat grid would let a car turn onto the crossing road. It needs a two-level road (bridge cells that belong to one direction only) before it can join.
4. **Nordschleife source.** OpenStreetMap relation 38566 (ODbL, attribution required), 53 ordered ways, 20.80 km against the official 20.832 km. The 42 named corners become the landmarks. There is no elevation data, so no gradient effects.
5. **Step limit per circuit.** 1,500 steps cannot cover a 20.8 km lap (4,160 cells). Each circuit gets `max_steps = 2.5 × lap length in cells` (the Nordschleife gets about 10,400). A reference drive must confirm the limit before the exam is final. Old tracks keep 1,500.
6. **The overall score stays as it is.** Season circuits stay off the preset score table, so old scores and the lab experiment stay comparable. The season gets its own results.
7. **The exam boundary is a server-side track flag.** It is not a hidden UI element. Runs cannot train on an exam track, switch to it or score on it, and no automatic drive touches it before the exam.

## Look chosen, 16 December 2026

From the three mocks in [mocks/breakthrough.html](mocks/breakthrough.html), Tomáš picked **B with C's rays**: the overhead map of the whole lap with a zoom on the corner where the old best stopped, the old path ending at its crash marker and the new car continuing through the exit. A small overlay shows the lead car's five sensor rays and its steering and throttle outputs. It builds on the existing 2D replay and stays readable on a phone. The whole-lap map needs a thinner road than the mock, which merged into a blob at Monaco's scale.
