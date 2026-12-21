# Design

## Direction
"Světový přenos" (world feed): the app looks like the TV broadcast of a record attempt. The question on every screen is the one from the YouTube videos Tomáš named: can a thousand neural cars beat the record of this track? Mock: [design/mocks/2026-12-09-record-attempt.html](design/mocks/2026-12-09-record-attempt.html). Tomáš picked A for the whole app and C's composition for the track pages (3D overview as the hero, a challenge card with medals, track cards with pictures) on 2026-12-09.
Rejected: B as a whole (a lab notebook: clear, but no race), C as a whole (a game paddock: right for picking a track, too soft for watching training).
Before this the app used "Boxová zeď" (pit wall, mock 2026-12-04) and its live view (mock 2026-12-07). The live bug, the lower third and the wipe come from there.

## The one memorable thing
The purple ghost. The fastest lap ever driven on a track is its record, and it is the only purple thing in the app: a dashed purple line and a purple car on the track, the purple clock that shows how far the watched car is behind it, the purple line in the chart that every generation's time steps down towards. When a generation beats it, the purple moves to that run.

## Color
Tokens live in `:root` of `public/css/app.css`.

| Token | Value | Used for |
|---|---|---|
| --page | #111316 | page background |
| --panel | #181B1F | inputs, tables, raised blocks |
| --deep | #0B0D10 | the bars under a picture (clocks, timing) |
| --glass | rgba(10, 12, 15, 0.87) | graphics laid over a picture |
| --line | rgba(255, 255, 255, 0.11) | hairlines, borders |
| --text | #F4F5F6 | text |
| --dim | #9AA1A8 | labels, secondary text |
| --live | #E10600 | the main action, LIVE, the active nav item, the plate edge |
| --rec / --rec-text | #A44BF5 / #C9A2FF | the track record and nothing else |
| --fin | #22C55E | a car that finished, an earned medal |
| --warn | #FF6A63 | errors, cars that are out |
| --stop | #E8B923 | campaign test: a car that stopped or ran out of time without crashing (set in `campaign.css`) |
| --parent-a / --parent-b | #4CC9F0 / #F4A259 | genetics: which parent a gene came from; --parent-a is also the AI car in the race |

Medals: bronze #C0794A, silver #C8CDD2, gold #E8B923, record = --rec. Focus ring: 2 px white.

## Track
Drawn by `public/js/track.js`. Each surface is a cell mask that is blurred and cut at 50 %, so corners are round but edges stay where the physics has them.

| Part | Value |
|---|---|
| grass / mowing stripes (30°, 5 cells) | #262E28 / #29312B |
| asphalt (light speckle) | #41454A |
| cone (high visibility) | #FF570C |
| kerb rim, red/white blocks 1.2 cells | #E10600 / #ECEDEE |
| mud (dark speckle) | #6B5434 |
| ice (white speckle) | #B7D3E0 |
| water: shallows / body / channel | #62AFCF / #3A8AB2 / #276C95 |
| wet bank around water | rgba(12, 24, 30, 0.2) |
| bridge planks | #6E6253 |
| finish | black/white checker, 1 cell |
| start | white line across the road and a chevron in the driving direction |

Detailed maps show three orange cones beside the verge barriers and a white line between the asphalt and striped kerbs. Small previews omit details below a pixel so the route stays readable.

Suzuka uses a shadow and white edges to show the upper road on the map. In 3D the back straight rises four metres over the lower road. The overview fits the whole circuit at the current screen width.
On city circuits, TV posts are closer together and check both sides of the car against building footprints. When no post has a clear shot, the director switches to an overhead view. At Suzuka, recorded approaches determine bridge height even while the car turns.

No canvas outside the editor draws grass; CSS paints the ground behind the track, in one of two ways. Maps (track tiles, the track page, the new run form) sit on one flat colour per landscape, the same four as the 3D view: alpine #BCD3A2, canyon #E6CDA3, snow #E3EBF1, tuscany #DACE92. Live pictures, where cars drive (the run page, the race, the home demo), sit on dark mown stripes (`--stripes`), so the white car and the purple ghost stand out.

Cars: 12 × 6 px rounded body with a dark cockpit. The watched car is white #FFFFFF, the rest of the field #C3C8CD, crashed cars fade out.


Water is drawn like on a map: a see-through wet bank, light shallows along it and a darker channel down the middle. In the presets water is never a plain disc: Kaňon has a river that rises near the top of the map, passes under the bridge and dries up near the bottom; Průsmyk has a lake of overlapping blobs with a creek that thins out before the map's edge. In 3D the bed slopes down from the shore and a see-through sheet lies over it, so the shoreline is where the ground cuts through the water.

## Type
| Role | Family | How |
|---|---|---|
| Headings, numbers, buttons, labels | Archivo (variable width and weight) | wide and heavy: weight 800–900 with `font-stretch` 112–125 %, uppercase for headings and buttons |
| Text | Barlow | 16 / 400 body, 13–14 for hints |

The wide heavy cut is what TV timing graphics use; it also keeps big numbers readable at a glance. The small caps line (`.kicker`) is 11.5 px, weight 700, letter-spacing 0.08em, uppercase, dim. It sits under a heading or labels a number, never above a heading: a label on top of every title is the first thing that makes a page look generated. Only three sizes of the display cut carry a page: the question (h1), a section statement (22 to 34 px), a panel title (20 px). Numbers use `tabular-nums` so they do not jump. Times are always seconds with a comma ("15,50 s"), never simulation steps.

## Space, radius, shadow
Spacing scale 4 8 12 16 24 32 48 (`--s1`…`--s7`). Radius 0 everywhere: broadcast graphics are cut straight. No shadows; blocks are separated by a hairline or by a darker bar.

## Components
- Page head: h1, an optional small caps line under it, optional action on the right, a hairline under it.
- Home stage: the first screen is striped grass from one window edge to the other; the question stands on the left, the demo drives on the right with no frame around it.
- How to: under the home stage three numbered steps (pick a track, build the cars, train and collect the score) in the same numbered boxes as the lab. A signed-in user with a training gets its score, epochs and track in the stage with "Pokračovat v tréninku" as the red button; without one the button leads to the tracks.
- Plate: a glass label on a picture with a 6 px red left edge (track name, home demo, sign-in). The name is the first line, the small caps line the second.
- Switches: white = on, everywhere. The 3D / Mapa and 2D / 3D switches, the studio rail, the admin tabs and the editor's tool in hand all use a white block with dark text; red never marks a selection, it stays for the live state and the main action.
- Messages: a `--deep` box with a hairline and a small square in front, green for done, red for to fix. No coloured stripe down the side.
- Sliders: a thin rail with a white block (the generation slider of the run page, the editor's brush).
- Gene strips: each of the four groups of a genome (weights into the neurons, their thresholds, weights into the steering, its thresholds) has its label right under it. When the strip is narrower than about 820 px the labels would be cut, so the groups keep only their counts and one line below names them from the left.
- Footer: one quiet line with the mark and what the project is; it stands at the bottom of the window also on a short page.
- Error pages (403, 404, 419, 429, 500, 503): the home stage with the error's number as a race number, a plate with the title in the sport's voice ("Mimo trať", "Zastávka v boxech") and the way back. They do not use the app layout, because an error can happen before the session starts.
- Counters: a row of big numbers with small caps labels, split by hairlines; 2 × 2 on phones.
- Run page (`public/css/run.css`): the picture with a left rail (timing tower on top, the brain of the watched car below), the LIVE or replay bug, the lower third, the camera bar in 3D; flush under it the deck, one `--deep` console with the time to beat on the left as one row of three numbers (track record, this run's best, the gap; the lap rail appears only while a car is chasing) and the train console on the right: where to train, how many epochs, the red button, so the main action is on the first screen. Under the console one sentence starting "Co teď" says what the next sensible step is. Then the score table: one row per preset track with points as a bar, the epochs spent there and the best time, "neviděná trať" on tracks the cars never trained on, and the overall score as the one big number; a row leads to the same run seen on that track. Then the road to the record: a headline computed from the data ("Na rekord chybí 0,10 s", "Rekord trati drží tento trénink: 5,60 s", "Zatím žádné auto nedojelo") that answers the question in the h1, the chart at full width, and a slider that lies exactly under the chart's columns. Last the studio: one section with a rail on the left (as wide as the tower) whose three buttons switch between breeding, family tree and score, so only one explanation is on screen at a time. The selected button is white, like the 2D/3D switch. Generations trained on another track show in the chart as a grey band ("trénink jinde"), not as a gap. The settings of the run close the page as a plain list. Gene strips have a legend and the layer each weight belongs to. When the best car is an elite (an unchanged copy), the breeding view follows it back to the generation where it was really bred and shows that. On a phone the order is picture, cameras, deck, brain, so the train button stays next to the picture. The 2D replay runs up to 4× real time, but a replay never lasts under 8 s unless the lap itself is shorter.
- Campaign page (`/kampan`, `public/css/campaign.css`, `public/js/campaign.js`): three numbered sections on one page, Plán, Trénink, Test. The plan is a strategy chart: one block per training track, its width = generations and its height = cars, dragged until 60 generations and 300 cars are spent; under it the start, method and learning curve as rows of switches. Submitting locks the plan (every switch disabled, the heading says "Plán je zamčený"). Training uses the run page's picture (tower, lower third, 2D/3D, cameras) and under it a timeline of nine diamonds, start, half and end of each track; a diamond plays only that moment, the tour plays the available moments once at 2×. Test laps play once at real speed. Both hold the last frame until another selection. The test opens with the verdict as one banner ("Naučeno nazpaměť", training and test scores as two big numbers), then the same picture and the classification table: training tracks first, then "Test · nikdy neviděné", one column per car; green time = finished, yellow = stopped without a crash, red "Havárie" with the share of the lap driven. A row replays that track. On phones the plan blocks keep names on one line with an ellipsis. Next to the test picture the brain of the leading car: its network drawn live with the five sensor inputs, and steering, throttle and brake as three gauges with their numbers, so the outputs the tower only implies are visible; on phones it moves under the picture. Under the verdict one row keeps the best car: a white button "Uložit mozek auta 1" that turns into a green outline "Uloženo v účtu", with one sentence saying where to find it and how many of the 3 slots are used. The Start row is "Od nuly" plus the three saved-brain slots: a filled slot shows the brain's name and is selectable, an empty one reads "Prázdné místo" in dim italics and only explains itself when pressed. Under every switch row a hint panel speaks about the pressed option: a bold uppercase lead with the option's name, then one or two sentences at 15.5 px, and a notch in the white top edge that slides to the pressed button, so the text visibly belongs to it. A quiet line under the Start hint lists the saved brains with an underlined "Smazat" that turns red on hover. Three slots keep the Start row short enough to read in one glance.
- Track page: hero with the 3D overview (map as fallback and second view) and the challenge card: the same row of three numbers as on the run page (track record, my best time, the gap), the four medals as one row of small marks with the next one named in a sentence, one button.
- Track tile: the map on its ground colour, name, level bars, the record in purple.
- Draw banner: the first thing on "Tratě" for a signed-in user, on the striped grass: a white pencil line whose first half has already turned into a road, the sentence "Stačí jedna čára" and the red button.
- Run list: on "Moje tréninky" every row starts with the small map of the track its cars stand on and ends with the overall score; epochs read "36 z 60". On a track page the last number is the best time on that track instead. The track's data is printed once per track, not once per row.
- New run form (the lab): four numbered steps, Auta, Mozek, Učení, Skóre. Every setting carries its machine-learning name and one sentence in plain Czech; choices are rows to click and the chosen one is white. Nothing is folded away, because the page exists to show what a training is made of, and the defaults make it sendable untouched. Next to the form the result of the choices: the network drawn with the chosen number of neurons and its count of weights, the curve of the chosen activation, the budget in drives and seconds. Fields the chosen optimizer does not use disappear. On a phone each preview sits right under the step it describes.
- Race: the track on the dark stripes, start lights on glass, and a bar with two clocks, each with a swatch in the colour of its car (white = you, cyan = AI).
- Sign-in: the white Google button first, "nebo e-mailem", then the form; next to it the plate with the question and three steps.
- Buttons: red filled for the one main action, ghost (hairline border) for the rest, red hover on destructive ones. Disabled buttons drop to 45 % opacity.
- Admin tables: small caps column heads; on phones each row becomes a block with its buttons on the right.
- Editor: the quick way first. "Jedna čára" is the biggest thing in the tool column and the tool in hand on a new track: one dragged line is smoothed and becomes the whole track (road, start, finish); a line that ends near its beginning becomes a circuit, shown by a ring at the start while drawing. Plain grass carries the invitation "Nakresli jednu čáru" instead of a start marker. The cell tools live under "Detaily", open when the track already has a road: tool list with surface swatches and number keys 1–9 (9 = fill, 0 = the line), brush slider, full 160 × 100 canvas; painted cells show as flat squares while dragging and the smooth track is drawn on release. Shift+drag paints a straight line. Pointer events, so touch and pen draw too; below 1024 px the tools become one horizontally scrolling row above the canvas. "Náhodná trať" (`track-generator.js`) builds a seeded loop with a grass gap between start and finish, and checks by BFS that the finish is more than half a lap away.

## Motion
App level: feedback only (button hover and press). The replay is the content and every effect in it explains the simulation:
- The watched car shows its five sensor rays with a dot where a ray hits the edge. These are exactly the network's inputs, and the brain panel shows the same numbers.
- A car that crashes leaves a red ring that fades, then a small ×. Clusters of × show where a generation fails. The swarm: every car outside the 30 replayed ones drives too, as a short light stroke in 2D and a small low-poly car in 3D; where it stops it turns dark and stays, so the wrecks show where the field failed. The lower third counts the cars still driving out of the whole generation.
- A finishing car pulses a green ring.
- Playback is time-based and interpolated, so it runs the same at any refresh rate.
- A timing-tower row flashes when its car stops.
- While a training job runs, the replay follows it: each lap ends and hands over to the newest generation behind a red and white wipe (0.6 s), like a TV replay.

`prefers-reduced-motion` shows the finished replay without animation, no wipe and no tower flash.

## 3D
On a wide screen the run page opens in 3D on the trackside TV camera, because that picture shows the leader with the field behind it; phones start with the lighter 2D map, and a choice made on the page is remembered. The record ghost is in 3D too: a see-through purple car and purple dashes painted along its line.

3D replay (`public/js/replay3d.js`, F27): the same paths drawn with three.js on the 2D track drawing used as the ground texture, so kerbs, ice and the finish look the same in both views. One cell is 2 m, so the road is 14 m wide and the 5.5 m car sits in it like on a real circuit. Overcast test-day sky (#A9B8C4) with matching fog. Neutral tone mapping, because ACES and AgX washed the grass to mint; the sky light is 1.1 so the meadows stay green. Every page with 3D loads three.js through `@include('partials.three')`, the one import map (a test checks every module it needs resolves). The followed car is white like the watched car in 2D; other cars near it turn into see-through ghosts, because cars of one generation never touch each other. The broadcast caption (place, car, km/h) and the camera bar use the tower's condensed type on dark glass; the 2D/3D switch is the white two-way switch used on every picture. 3D plays in real time (30 steps per second) while 2D stays at 4×, so the speed reads like a car's. TV cameras cut hard between trackside posts, and a post films only when its line to the car passes no building (sampled every 2 cells), so the pit garages never fill the picture. The start gantry excludes camera posts but does not block the view of a car beneath it; chase and helicopter keep their distance and only ease their heading. On phones the stage is nearly square and the camera bar sits below it.

3D trackside (`public/js/scenery-plan.js`): The scenery follows the shape of the circuit. Pit wall with garages along the start straight, a grandstand by the start and on the outside of the two sharpest bends, tyre walls on the outside of sharp bends and at the road ends, blue foam barriers on medium bends, catch fences along straights, and cones just beyond the painted apex kerbs. Red tents mark marshal posts behind the tyre walls. Small groups of flags identify spectator areas. The TV camera checks for tents in its sightline. The painted tyre stacks of the 2D view are left off the 3D ground, so nothing is drawn twice. Out on the grass, a row of sponsor boards runs about 10 m from the road. The names are invented (Neuroauta, Genom, Synapse Oil, Vector Tyres, Gradient, Backprop), so the track feels sponsored without borrowing real brands. Behind the boards stand crowd banks: two rows of low-poly people on a riser, kept off the sharpest bends. Hospitality tents sit further out, and team trucks stand behind the pit wall. Tents and trucks block the TV camera like buildings do. The life is in the shaders, not in JavaScript: the crowd hops and the flags wave from one shared time uniform, each instance with its own phase. Both stand still under `prefers-reduced-motion`. The "Shora" camera looks straight down with north up, so the 3D view can be read like the 2D map.

Grass and asphalt use repeating 128 px detail textures. Mowing stripes fade away from the track and stay off snow and canyon walls. The overview redraws after the trackside models load.

3D landscape (`public/js/terrain.js`, `public/js/landscape3d.js`): low-poly with flat shading, like a stylised racing game, because the cars and props are clean models and a photo-real ground would clash with them. Each preset has its own world, so switching tracks feels like travelling: Lehká and user tracks are an Alpine meadow with pine forest and snow-capped peaks; Kaňon is red sandstone with layered walls, cacti and boulders; Průsmyk is snow with snowy pines and rock faces; Monza is a Tuscan patchwork of fields with cypresses. Sky is a dome from the theme's blue to its haze, and the fog has the haze colour, so the mountains fade out instead of ending. The road follows long, gentle waves (up to ±9 m on Průsmyk) and the hills start a few cells off the road, so the track runs along a hillside. Cars follow the slope, lean out of corners and squat or dive with throttle; only for the eye, the simulation stays flat. Weather (`public/js/weather3d.js`): every campaign rolls sun, rain or snow for each track from a hash of the campaign and track ids, so a reload shows the same weather and a new campaign a new one. Rain is long pale streaks and a darker, greyer sky; snow is round soft flakes and a grey-white ground, not pure white, so the road and the snow stay apart. The particles fall in a box that follows the camera height, so hills never hide them. Weather is only for the eye: the cars drive exactly as in sun, and the caption names it ("· Déšť").

### Test broadcast opening

A 2.5-second flyover introduces the country, circuit name, length and weather under the Neuroauta Test GT masthead. A diagonal wipe cuts to the 2.5-second route overview. The three GT portraits share the remaining seven seconds. The 2D feed uses overhead crops of the actual circuit. The lower third carries the car number, weather and location while the race clock and results stay hidden. The same GT meshes return to their recorded paths at frame zero. Every test start, including a selected car or a replay restart, runs the opening. The skip button and Escape go straight to the race. Reduced motion keeps the existing static replay view.

### Test broadcast: grid, cuts and podium

After the opening, the race starts like a game grid: for the first 2.5 s the three cars stand two abreast and staggered, and the TV camera looks back at them from in front, so every car is on screen before anyone moves. The grid offset fades into the recorded line as the cars pull away. Then the TV camera follows one car and cuts between the cars that are still racing (`public/js/tv-director.js`), holding each long enough to read; the timing tower and the brain panel follow the cut. The tower lists standings, not start order: finishers by time, then the rest by how far they got, so a crashed car never shows as P1. A car that finishes does not stop on the line: it rolls on, slowing down, then spins donuts until 4.5 s after its finish, while a crashed car stays where it went off. The replay ends after the last celebration with the podium: P2, P1, P3 as three cards, P1 in the middle and tallest with its car colour as the top edge, a finisher's card shows its time and gap, a crashed car's card reads "Havárie" with its share of the lap in the warning colour. A square button at the right of the control bar (and the F key) puts the whole stage in fullscreen, because the test is the part worth watching on a big screen.
