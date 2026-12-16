# Neuroauta · School defense study page

Content outline for a standalone page. The season and exam are proposed features.

## Can a neural car drive a road it never trained on?

Think of a driving exam. A student practises on several roads. On exam day the examiner gives them an unfamiliar route. Here the player chooses the practice roads and the neural network does the driving.

## One steering decision

Five rays measure the space around the car. Speed is the sixth input. The network combines those six numbers using its weights and produces steering and throttle. Physics moves the car. The next frame has new readings. The weights stay fixed throughout the drive.

**Example for the page.** Pause an actual replay just before a hairpin. Draw the five rays and show the two outputs. Step ahead once to see how the car moved. Use recorded values from the same frame.

## Where learning happens

A generation is a field of cars with different weights. The simulator scores their drives. The genetic algorithm selects parents and produces variations for the next field. A change can help at one corner and hurt at another. The player chooses which road shapes that selection.

## Follow one click through the architecture

| Part | Its job |
|---|---|
| Browser · Blade and JavaScript | Show the controls, ask for progress and draw replays. |
| Laravel · controllers and queue | Check the request, save the target and dispatch TrainRunJob. The worker keeps training while the player watches. |
| TrainingService and app/Neuro | Coordinate generations. Simulation, NeuralNetwork, Car and Evolution perform the driving and learning. |
| SQLite | Retain runs, generations and weights so an earlier car can be replayed. |
| Proposed exam | Take one frozen champion, run it once and save the result separately. No offspring or updates. |

## Three questions worth practising

**Why can the screen skip generation 8 while the car still learned from it?** Training and playback run separately. The browser may catch up to generation 12 after the worker already saved 8.

**Why keep Nordschleife off the training scoreboard?** Seeing the score every generation would let the player choose a champion using the exam itself. That would weaken the evidence for transfer.

**Does a mixed calendar always win?** We do not know. Compare equal budgets and paired starting populations. Show all attempts, including crashes. A single impressive replay illustrates the mechanism but cannot establish the result.
