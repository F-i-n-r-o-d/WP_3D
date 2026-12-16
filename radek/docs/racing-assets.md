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

`monza.geojson` has 125 points in a closed line in longitude/latitude order. The bundled 2D Monza stage follows a rotated and simplified version of that line. Chicanes are enlarged for the 160 × 100 grid, and a gap in the main straight keeps start and finish separate. The 3D replay on the run page (`public/js/replay3d.js`) uses the lod2 car for every car and all eight trackside models; `public/js/scenery-plan.js` decides where they stand. three.js 0.170.0 with GLTFLoader, KTX2Loader, the Meshopt decoder and the Basis transcoder is vendored in `public/vendor/three/` (MIT, license included) and is loaded only when someone switches to 3D.

## Trackside details for drawn circuits

| File | Size | Triangles | Placement |
| --- | ---: | ---: | --- |
| `tyre-barrier-lod2.glb` | 61 KiB | 2,976 | Outside tight bends. Repeat every 4 m where there is room. |
| `foam-barrier-lod2.glb` | 54 KiB | 592 | Alternate corner barrier, with 4 m spacing. |
| `start-gantry-lod2.glb` | 119 KiB | 628 | Once across the start line, with both posts clear of the road. |
| `pit-wall-lod2.glb` | 52 KiB | 814 | Beside a straight with room for the team stand. Each section is 6 m long. |
| `catch-fence-lod2.glb` | 71 KiB | 172 | Behind the spectator side of a straight. Each section is 5 m long. |

Place props from the fitted road edge and align repeating sections to the local track tangent. Check each prop footprint against the road and nearby props. Skip positions that do not fit. Favor short groups at key corners over lining the whole circuit. The pit wall canopy is a spot for a fictional sponsor banner. Trackside props are visual scenery and should stay outside the simulation grid's collision logic.

The five props total 365,372 bytes (357 KiB). Fetch models after the user opens a 3D replay and only when its layout uses them. The overhead car, kerb, tyre wall, and gantry together cost 391,684 bytes (383 KiB) in GLBs, excluding the renderer and decoders. Reuse each loaded model and instance repeated sections to limit draw calls. Defer the grandstand, alternate barriers, fencing, and higher car detail until the view needs them.

## Sources

- Tevy v1 models under CC0 1.0. [Formula car](https://tevy.dev/models/formula-car), [grandstand](https://tevy.dev/models/grandstand), [kerb](https://tevy.dev/models/track-kerb).
- Tevy v1 trackside models under CC0 1.0. [Tyre wall](https://tevy.dev/models/tyre-barrier), [foam barrier](https://tevy.dev/models/foam-barrier), [start gantry](https://tevy.dev/models/start-gantry), [pit wall](https://tevy.dev/models/pit-wall), [catch fence](https://tevy.dev/models/catch-fence).
- Suzuka geometry by Tomislav Bacinger, MIT. [Pinned GeoJSON](https://github.com/bacinger/f1-circuits/blob/fda4a2f74728fa033c81ba8d3b628966a4a095d2/circuits/jp-1962.geojson). The importer assigns separate levels to the two crossing segments.
- Monza geometry by Tomislav Bacinger, MIT. The source geometry and its license are included. [Pinned GeoJSON](https://github.com/bacinger/f1-circuits/blob/fda4a2f74728fa033c81ba8d3b628966a4a095d2/circuits/it-1922.geojson).

All ten GLBs match the publisher's SHA-256 checksums. The Khronos validator reported zero errors and warnings about KTX2 recognition and runtime-generated tangent space.
All ten GLBs also loaded and rendered in headless Chromium with Three.js, Meshopt and the Basis transcoder.
