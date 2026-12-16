# Status

Updated 2026-12-16. Project finished for the school defense. Branch `t3/clarify-project-architecture`, in review, not merged.

## Works
- Neuroevolution training (Laravel, pure PHP network and genetic algorithm), live run page, 2D/3D replay, human race, lab settings with measured comparisons.
- Real circuits Monaco, Silverstone, Spa, Monza GP and Suzuka with separate roads at the crossover; the Nordschleife as an exam track, unreachable for training (`Track::trainable`).
- `/kampan`: the IOAI-style campaign that replaced the season. One locked plan (up to 3 tracks, a split of 60 generations and 300 cars, start, method, learning curve), background training shown as a 2× timeline of up to nine moments, then the 3 best cars tested on tracks they never saw, with a verdict and a replay per track in 2D or 3D. Rules in `docs/campaign-plan.md`.
- Campaign runs stay out of the ordinary run lists.
- 3D trackside: sponsor boards, cheering crowd banks, hospitality tents and team trucks along every circuit, mainly for the TV camera; animation is shader-only and stops under reduced motion.
- 3D: green grass under Neutral tone mapping, TV cameras that never film through the pit buildings, one shared three.js import map (`partials.three`).
- `/jak-to-funguje`: the study page for the school defense.

## Open
- Painted kerbs can still look soft on long circuits at the 4096 px texture limit. Grass and asphalt now use separate detail tiles.
- 3D and the campaign page on a real phone are unverified (only a 390 px browser window).
