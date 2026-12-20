# Physics v2: hidden grip and real elevation

The PHP simulation (`app/Neuro/Car.php`, `TrackGrid.php`) and its browser mirror
(`public/js/race-physics.js`) must follow this spec to the same floating-point steps, because
the server re-drives a human lap (`LapCheck`) with the PHP physics.

## Slick asphalt: cell `s`

- A new drivable cell type `s`: asphalt with low grip (oil, wet patch, polished surface).
- `config('neuro.surfaces')['s'] = ['speed' => 1.0, 'grip' => 0.5]`.
- It is drawn exactly like road (`#`) everywhere a human sees the track: 2D canvas, 3D replay,
  editor previews. Only the car feels it.

## Heights

- A track may carry a height grid. Format (JSON, stored in `tracks.heights`, nullable text):
  `{"every": 4, "w": W, "h": H, "dm": [int, ...]}`.
  Sample `(i, j)` is the terrain height in decimetres at cell corner `(i * every, j * every)`,
  stored row-major: `dm[j * w + i]`. `w = floor((width - 1) / every) + 2`, `h = floor((height - 1) / every) + 2`.
- `heightAt(x, y)` in metres, for float cell coordinates:
  ```
  gx = clamp(x / every, 0, w - 1); gy = clamp(y / every, 0, h - 1)
  i = min(floor(gx), w - 2); j = min(floor(gy), h - 2); fx = gx - i; fy = gy - j
  top = dm[j*w+i] * (1 - fx) + dm[j*w+i+1] * fx
  bottom = dm[(j+1)*w+i] * (1 - fx) + dm[(j+1)*w+i+1] * fx
  return (top * (1 - fy) + bottom * fy) / 10
  ```
  (With w or h below 2, or no height grid, `heightAt` returns 0.0 everywhere.)
- `slope(x, y, angle)` = `(heightAt(x + cos a, y + sin a) - heightAt(x - cos a, y - sin a)) / (2 * cell_meters)`, clamped to ±0.2 (`TrackGrid::MAX_SLOPE`),
  positive uphill. `config('neuro.cell_meters') = 5.0`.

## Car step (after steering, replacing the speed update)

```
slope = slope(x, y, angle)              // after the angle update, before moving
cap = max_speed * surface.speed * clamp(1 - hill_cap * slope, 0.6, 1.15)
speed = clamp(speed + throttle * acceleration - hill_pull * slope, 0, cap)
```
`config('neuro.hill_cap') = 2.0`, `config('neuro.hill_pull') = 0.1`.
On a flat track (no heights) slope is 0, cap and speed are exactly as before.

## Sensors: 8 inputs

`[ray -60, ray -30, ray 0, ray 30, ray 60, speed / max_speed, grip, slope_in]`
- `grip` = the `grip` of the surface under the car (1.0 on road, 0.5 on `s`, 0.4 on ice).
- `slope_in` = `clamp(slope(x, y, angle) / 0.15, -1, 1)`.
- `config('neuro.inputs') = 8`. Every brain with 6 inputs is no longer valid.
