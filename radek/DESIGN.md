# Design

## Direction
"Boxová zeď" (pit wall): dark asphalt panels, a red-and-white kerb, and a live timing tower that ranks the cars as the replay runs. Mock: [design/mocks/2026-12-04-run-page.html](design/mocks/2026-12-04-run-page.html), option B, picked by Tomáš on 2026-12-04.
Rejected: A graph paper (calm, but no racing identity), C orienteering map (distinctive, but does not fit the 3D racing assets).

## The one memorable thing
The kerb stripe along the track panel and the timing tower that switches cars to "mimo" or their time while the replay plays.

## Color
| Name | Value | Used for |
|---|---|---|
| asphalt | #2A2C2F | page background, inputs |
| panel | #34373B | panels, track grass |
| edge | #474B50 | borders, dividers |
| grass | #3A3D41 | track grass, preview background, row hover |
| text | #ECEDEE | text, other cars |
| muted | #9EA4AA | labels, crashed cars |
| kerb | #E10600 | main action, track edge, slider |
| best | #FFD400 | best car, best time, selected generation, focus ring |
| ok | #3DDC84 | finished car times |
| error | #FF6B5E | form errors |

Track cells on canvas: road #55595E, mud #6B5A45, ice #7C8C96, water #2D4A63, bridge #6A6E73, finish black/white checker.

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

## Motion
App level: feedback only (button hover/press). The replay itself is the content. `prefers-reduced-motion` shows the finished replay without animation.
