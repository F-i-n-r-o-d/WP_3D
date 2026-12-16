# Campaign mode plan (16 Dec 2026)

Replaces the stint-by-stint season at `/sezona`. Origin: Tomáš's request for an
"IOAI style" game: plan everything up front, train, then a final test on unseen data
that shows overfitting.

## The game in four sentences

You get a fixed budget and plan a whole training before it starts. Training then runs
by itself and you can only watch. At the end your three best cars drive tracks they
never saw. A car may be slow, but it has to reach the finish: a crash or a car that
stops counts as a fail.

## The plan (locked at Start)

| Choice | Options | Rule |
|---|---|---|
| Tracks | up to **3** of the 9 trainable tracks, in order | the order is the curriculum; a track appears once |
| Generations | **60** in total | split across the tracks, each gets at least 1 |
| Cars | **300** in total | split across the tracks, each gets at least 10 |
| Start | from scratch, or mystery brain 1, 2 or 3 | the brains are pretrained and nobody is told on what |
| Method | genetic algorithm, evolution strategy, policy gradient (REINFORCE), random search | one for the whole campaign |
| Learning curve | constant, decay, warm restarts | how big the changes are in each generation |

Both sums have to be spent exactly. Nothing can change after Start, and a player has
one campaign in training at a time. `App\Campaign\Plan` validates all of this and is
the only place the numbers live.

**Start and method are two separate choices.** The first idea was one list of
"strategies" (scratch, three brains, RL, …), but a brain is where you start and RL is
how you improve, so every pair is allowed: a mystery brain fine-tuned by policy
gradient is a valid plan.

**Learning curves** are written out as a list of 60 numbers when the plan is made, so
what the player sees on the plan screen is exactly what training uses:

- constant: 0.5 every generation;
- decay: 0.5 × 0.96^(n − 1), ending near 0.045;
- warm restarts: 0.6 × 0.87^k, where k counts from 0 again every 15 generations of a
  track, so it drops and jumps back up.

**The split is a real trade-off, not only a matter of taste.** Compute is generations ×
cars per track. One track with everything is 60 × 300 = 18 000 drives. Three equal
tracks are 3 × (20 × 100) = 6 000. Spreading the budget buys variety and pays for it
in drives, which is the point of the choice.

## Training

A queued job (`TrainCampaignJob`) trains generation after generation: at each track's
first generation the run moves to that track and to that track's number of cars. Real
compute is 14 to 21 s for the plans measured below. Training replays play once at 2× and test laps once at real speed.
The page offers three training replays per track: the track's first generation, its middle one and
its last. After the final test only those generations are kept; the per-generation
numbers move into the campaign's `history`.

## Final test

- **Who drives:** the 3 cars with the best score in the last generation.
- **Where:** every training track again, then the test tracks: 2 drawn from the
  trainable tracks the plan did not use, plus the Nordschleife. The draw uses the run's
  seed, so a result can be reproduced, and it is made only after the plan is locked.
- **Time allowed:** 4 × the track's normal step limit. Slow is fine.
- **Outcomes:** finished, crashed, out of time, stalled (150 steps without getting
  closer). Only finished passes.
- **Score:** the number of clean finishes on the test tracks, out of 9. Ties are split
  by the average distance covered on the test tracks.
- **Verdict**, from the share of clean drives on training tracks and on test tracks:

| Verdict | When |
|---|---|
| generalized | test ≥ 75 % |
| underfit | training < 60 % |
| overfit | training is at least 30 points above test |
| partial | anything else |

The scoreboard lists each player's best finished campaign.

## Measured (seed 42, seeded database)

| Plan | Trained in | Training tracks | Test tracks | Verdict |
|---|---|---|---|---|
| scratch, genetic, constant; Lehká, Monza, Spa at 20 × 100 each | 14.0 s | 7 of 9 | 7 of 9 | generalized |
| scratch, genetic, constant; Lehká 60 × 300 | 21.3 s | 3 of 3 | 0 of 9 | overfit |
| brain 2, policy gradient, constant; Kaňon, Monza, Spa | 20.8 s | 9 of 9 | 9 of 9 | generalized |

One seed each, so these show that the game separates plans, not how large the
difference is. In the first plan one car crashed on the Nordschleife at 48 % of the
lap, at Wehrseifen.

## Known limits

- The two drawn test tracks differ between campaigns, so two players are not tested on
  exactly the same set. The Nordschleife is common to all.
- A plan that uses all 3 tracks leaves 6 to draw from; the draw never repeats a
  training track.
- Results depend on the seed. A plan is not proven good by one campaign.

## Playing locally

Use `/kampan` to submit a plan. The queue worker trains in the background. Training
moments play once at 2× and test drives play once at real speed. Campaign runs stay
out of the ordinary run lists. The separate study page is at `/jak-to-funguje`.

On an existing database, run `php artisan db:seed --class=CircuitSeeder` to add
missing circuits. Suzuka can appear in training or in the unseen draw.
