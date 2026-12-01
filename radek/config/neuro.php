<?php

// Constants for the car simulation and the neural network.
// Units: positions are in grid cells, angles in radians, time in simulation steps.
// Angle 0 points right (+x), and because y grows downwards, a positive angle turns clockwise on screen.

return [
    // Network shape: 5 sensors + speed in, steer + throttle out.
    'inputs' => 6,
    'outputs' => 2,
    'hidden_default' => 6,

    // Sensor rays, relative to the car's heading.
    'sensor_angles_deg' => [-60, -30, 0, 30, 60],
    'sensor_range' => 20,

    // Car physics, per step.
    'max_speed' => 1.0,
    'acceleration' => 0.05,
    'max_turn' => 0.08,

    // How the surface under the car changes it. speed = cap on max speed, grip = share of steering that works.
    'surfaces' => [
        '#' => ['speed' => 1.0, 'grip' => 1.0], // road
        'b' => ['speed' => 1.0, 'grip' => 1.0], // bridge
        'F' => ['speed' => 1.0, 'grip' => 1.0], // finish
        'm' => ['speed' => 0.5, 'grip' => 1.0], // mud
        'i' => ['speed' => 1.0, 'grip' => 0.4], // ice
    ],

    // When a car stops.
    'max_steps' => 1500,
    'stall_steps' => 150,

    // Scoring and replay.
    'finish_bonus' => 1000,
    'path_every' => 2,

    // Evolution.
    'elite_count' => 2,
    'tournament_size' => 3,
];
