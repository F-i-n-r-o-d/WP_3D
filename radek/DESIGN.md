# Design

## Direction
"Boxová zeď" (pit wall): dark asphalt panels, a red-and-white kerb, and a live timing tower that ranks the cars as the replay runs. Mock: [design/mocks/2026-12-04-run-page.html](design/mocks/2026-12-04-run-page.html), option B, picked by Tomáš on 2026-12-04.
Rejected: A graph paper (calm, but no racing identity), C orienteering map (distinctive, but does not fit the 3D racing assets).

## The one memorable thing
The kerb stripe along the track panel and the timing tower that switches cars to "mimo" or their time while the replay plays. On the home page: random generation-1 cars crash while the yellow pretrained car drives to the finish.

## Color
| Name | Value | Used for |
|---|---|---|
| asphalt | #2A2C2F | page background, inputs |
| panel | #34373B | panels, track grass |
| edge | #474B50 | borders, dividers |
| grass | #262E28 | track grass, preview letterbox |
| text | #ECEDEE | text, other cars |
| muted | #9EA4AA | labels, crashed cars |
| kerb | #E10600 | main action, track edge, slider |
| best | #FFD400 | best car, best time, selected generation, focus ring |
| ok | #3DDC84 | finished car times |
| error | #FF6B5E | form errors |

## Track
Drawn by `public/js/track.js`. Each surface is a cell mask that is blurred and cut at 50 %, so corners are round but edges stay where the physics has them.

| Part | Value |
|---|---|
| grass / mowing stripes (30°, 5 cells) | #262E28 / #29312B |
| asphalt (light speckle) | #4A4E53 |
| kerb rim, red/white blocks 1.2 cells | #E10600 / #ECEDEE |
| mud (dark speckle) | #6B5434 |
| ice (white speckle) | #B7D3E0 |
| water / shore | #1E4A66 / #2F6A8C |
| bridge planks | #6E6253 |
| finish | black/white checker, 1 cell |
| start | white line across the road and a chevron in the driving direction |

Previews (tiles, track page) draw no grass; CSS paints it behind them with the same stripes, so there is no seam where the canvas ends.

Cars: 12 × 6 px rounded body with a dark cockpit; best car #FFD400, crashed cars faded.

## Type
| Role | Family | Size / weight |
|---|---|---|
| Headings, numbers, buttons | Barlow Condensed | 32 / 700 h1, 30 / 700 readout, 22 / 700 button, 17 / 500 tower |
| Text, labels | Barlow | 16 / 400 body, 13–14 / 400 labels |

Numbers use `font-variant-numeric: tabular-nums` so they do not jump.

## Space, radius, shadow
Spacing scale 4 8 12 16 24 32 48 (`--s1`…`--s7`). Radius 4 px everywhere. No shadows: panels are separated by color.

## Components
- Track panel: canvas cropped to the road + 4 cells, kerb stripe on the left.
- Timing tower: ranked list, best car yellow, crashed muted, finished time green.
- Readout: 4 numbers in a row (2×2 on phone).
- Train control: number input joined to the red button; disabled state "Trénuju…".
- Ghost button: outlined, for secondary actions (Upravit, Smazat with a red hover, Zpět).
- Editor (desktop only, from 1024 px): tool list with surface swatches and number keys 1–8, brush slider, full 160 × 100 canvas; painted cells show as flat squares while dragging and the smooth track is drawn on release.
- Flash message: panel with a green left edge after save or delete; form errors use a red edge.

## Motion
App level: feedback only (button hover/press). The replay itself is the content and every effect in it explains the simulation:
- The best car shows its five sensor rays (yellow, 50 %), with a dot where a ray hits the edge. These are exactly the network's inputs.
- A car that crashes leaves a red ring that fades over 24 path points, then a small × (60 % white). Clusters of × show where a generation fails.
- A finishing car pulses a green ring.
- Playback is time-based (60 path points per second) and interpolated, so it runs the same at any refresh rate.
- A timing-tower row flashes red or green for 240 ms when its car stops.

`prefers-reduced-motion` shows the finished replay without animation and no tower flash.

The score chart reuses the race readout palette. Yellow is the current run, blue is the comparison. Solid lines show best fitness and dashed lines show average fitness. Both runs share one axis so their progress can be read directly.

Track thumbnails, previews, and replays place muted tyre stacks and barriers on the grass verge. They are drawn into the same cached canvas to preserve the contrast of kerbs, the start chevron, and the finish line.

Race mode reuses the track canvas and timing readouts. The player's car uses the text color and the AI uses the yellow timing accent. The canvas shows keyboard focus. Three red start lights give both cars a shared launch, and leaving the canvas pauses the race.

The admin console uses the existing standings table palette. Account roles sit under the name and email at both widths, leaving room for row actions.
