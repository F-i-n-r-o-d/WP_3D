<?php

// The preset tracks (F11). Cells are in the .txt file next to this one, one row per line.
// start_angle is in radians: 0 = right, -π/4 = up and to the right.

return [
    'easy' => [
        'name' => 'Lehká',
        'file' => 'easy.txt',
        'starter' => 'pretrained.json',
        'start_x' => 12,
        'start_y' => 50,
        'start_angle' => -M_PI / 4,
    ],
    // medium.txt, hard.txt and monza.txt are drawn by draw-presets.php.
    'medium' => [
        'name' => 'Kaňon',
        'file' => 'medium.txt',
        'starter' => 'pretrained-medium.json',
        'start_x' => 12,
        'start_y' => 88,
        'start_angle' => 0.012,
    ],
    'hard' => [
        'name' => 'Průsmyk',
        'file' => 'hard.txt',
        'starter' => 'pretrained-hard.json',
        'start_x' => 10,
        'start_y' => 90,
        'start_angle' => 0.077,
    ],
    'monza' => [
        'name' => 'Monza',
        'file' => 'monza.txt',
        'starter' => 'pretrained-monza.json',
        'start_x' => 72,
        'start_y' => 13,
        'start_angle' => 0.080,
    ],
];
