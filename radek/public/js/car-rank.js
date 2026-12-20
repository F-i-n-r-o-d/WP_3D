export function topThree(cars) {
    const indexed = cars.map((car, i) => ({
        car,
        index: i,
        finished: car.finished,
        pathLength: car.path ? car.path.length : 0,
        progress: car.progress,
    }));

    const compare = (a, b) => {
        // Finished cars before unfinished
        if (a.finished && !b.finished) return -1;
        if (!a.finished && b.finished) return 1;

        // Both finished: fewer path points (faster) first
        if (a.finished && b.finished) {
            if (a.pathLength !== b.pathLength) return a.pathLength - b.pathLength;
        }

        // Both unfinished: higher progress first, then longer path
        if (!a.finished && !b.finished) {
            if (a.progress !== undefined && b.progress !== undefined && a.progress !== b.progress) {
                return b.progress - a.progress;
            }
            if (a.pathLength !== b.pathLength) return b.pathLength - a.pathLength;
        }

        // Ties by lower index
        return a.index - b.index;
    };

    indexed.sort(compare);
    return indexed.slice(0, 3).map((item) => item.index);
}