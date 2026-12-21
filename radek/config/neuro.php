<?php

// Constants for the car simulation and the neural network.
// Units: positions are in grid cells, angles in radians, time in simulation steps.
// Angle 0 points right (+x), and because y grows downwards, a positive angle turns clockwise on screen.

return [
    // Network shape: 5 rays + speed + grip + slope in, steer + throttle out.
    'inputs' => 8,
    'outputs' => 2,
    'hidden_default' => 6,

    // Sensor rays, relative to the car's heading.
    'sensor_angles_deg' => [-60, -30, 0, 30, 60],
    'sensor_range' => 20,

    // Car physics, per step.
    'max_speed' => 1.0,
    'acceleration' => 0.05,
    // The gap between wanted and real speed that gets the full pedal; smaller gaps get part of it.
    'pedal_band' => 0.5,
    // How far the pedal moves in one step: full gas to full brake takes 2 / 0.1 = 20 steps, about two thirds of a second.
    'pedal_rate' => 0.1,
    'max_turn' => 0.08,
    'cell_meters' => 5.0,
    'hill_cap' => 2.0,
    'hill_pull' => 0.1,

    // How the surface under the car changes it. speed = cap on max speed, grip = share of steering that works.
    'surfaces' => [
        '#' => ['speed' => 1.0, 'grip' => 1.0], // road
        'b' => ['speed' => 1.0, 'grip' => 1.0], // bridge
        'F' => ['speed' => 1.0, 'grip' => 1.0], // finish
        's' => ['speed' => 1.0, 'grip' => 0.5], // slick
        'm' => ['speed' => 0.5, 'grip' => 1.0], // mud
        'i' => ['speed' => 1.0, 'grip' => 0.4], // ice
    ],

    // When a car stops.
    'max_steps' => 1500,
    // The lap clock: this many simulation steps are one second (1500 steps = 50 s).
    'steps_per_second' => 30,
    'stall_steps' => 150,

    // Scoring and replay.
    'finish_bonus' => 1000,
    'path_every' => 2,
    // A replay drives only this many of the best cars again in full detail.
    'replay_cars' => 30,
    // The swarm shows every car, so it keeps only each 3rd path point: 5 positions per second.
    'swarm_every' => 3,

    // Evolution.
    'elite_count' => 2,
    'tournament_size' => 3,

    // The record lap of each built-in track, in steps (30 = one second). Picked around the
    // best laps trained cars have driven: some loose, some tight, every one beatable.
    'records' => [
        'Lehká' => 163,
        'Kaňon' => 520,
        'Průsmyk' => 526,
        'Monza' => 345,
        'Monako' => 1050,
        'Silverstone' => 1340,
        'Spa-Francorchamps' => 1700,
        'Monza GP' => 1228,
        'Nordschleife' => 4600,
        'Suzuka' => 1415,
    ],
];
