# Racing assets

Files live in `public/assets/racing/` and are served under `/assets/racing/`.

| File | Triangles | Use |
| --- | ---: | --- |
| `formula-car-lod0.glb` | 46,816 | Close-up on the lead car |
| `formula-car-lod1.glb` | 11,940 | Trackside replay |
| `formula-car-lod2.glb` | 4,124 | Overhead view and the rest of the field |
| `grandstand-lod1.glb` | 10,342 | One stand by the main straight |
| `track-kerb-lod2.glb` | 48 | Repeated red-and-white corner detail |

The models use meters and +Y up. The formula car faces +Z. Materials and textures are embedded. In Three.js, configure `GLTFLoader` with `MeshoptDecoder` and a `KTX2Loader` with renderer support detection and the Basis transcoder files. Serve those decoder files alongside the eventual viewer.

Use the same car for every driver. The named `paint_primary*`, `paint_secondary*`, and `paint_accent*` materials give the renderer a place to apply team colors. The supplied livery is blue and white. An overhead camera can frame the whole track and a low three-quarter camera can follow the leader.

`monza.geojson` has 125 points in a closed line in longitude/latitude order. Use it as the reference for an Italian circuit preset. Project it to local meters before fitting it to the simulator grid. Road width, grid cells, spawn and finish still need to be defined and checked in the simulator.

## Sources

- Tevy v1 models under CC0 1.0. [Formula car](https://tevy.dev/models/formula-car), [grandstand](https://tevy.dev/models/grandstand), [kerb](https://tevy.dev/models/track-kerb).
- Monza geometry by Tomislav Bacinger, MIT. The source geometry and its license are included. [Pinned GeoJSON](https://github.com/bacinger/f1-circuits/blob/fda4a2f74728fa033c81ba8d3b628966a4a095d2/circuits/it-1922.geojson).

All five GLBs match the publisher's SHA-256 checksums. The Khronos validator reported zero errors and warnings about KTX2 recognition and runtime-generated tangent space.
All five files also loaded and rendered in headless Chromium with Three.js, Meshopt and the Basis transcoder.
