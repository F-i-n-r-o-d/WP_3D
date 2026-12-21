import { roadLevel, sameRoad } from './overpass.js';

// The five distance rays of App\Neuro\Car::sensors(), for drawing. Out of the grid counts as blocked.
export function sensorRays(track, sensors, x, y, angle, approach) {
    const level = roadLevel(track, x, y, angle, approach);
    return sensors.angles.map((angleDeg) => {
        const direction = angle + angleDeg * Math.PI / 180;
        let distance = sensors.range;

        for (let d = 1; d <= sensors.range; d++) {
            const column = Math.floor(x + Math.cos(direction) * d);
            const row = Math.floor(y + Math.sin(direction) * d);
            const inside = column >= 0 && row >= 0 && column < track.width && row < track.height;
            const index = row * track.width + column;
            if (!inside || !sensors.drivable.includes(track.cells[index]) || !sameRoad(level, track.levels?.[index])) {
                distance = d;
                break;
            }
        }

        return { angle: direction, distance };
    });
}
