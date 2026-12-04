<?php

namespace App\Models;

use App\Neuro\TrackGrid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'is_public', 'width', 'height', 'cells', 'start_x', 'start_y', 'start_angle'])]
class Track extends Model
{
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'start_angle' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trainingRuns(): HasMany
    {
        return $this->hasMany(TrainingRun::class);
    }

    public function isPreset(): bool
    {
        return $this->difficulty !== null;
    }

    /** Czech name of the difficulty for presets, null for user tracks. */
    public function difficultyLabel(): ?string
    {
        return ['easy' => 'Lehká', 'medium' => 'Střední', 'monza' => 'Střední', 'hard' => 'Těžká'][$this->difficulty] ?? null;
    }

    /** What the canvas scripts in public/js/track.js need to draw the track. */
    public function forCanvas(): array
    {
        return [
            'width' => $this->width,
            'height' => $this->height,
            'cells' => $this->cells,
            'start_x' => $this->start_x,
            'start_y' => $this->start_y,
            'start_angle' => $this->start_angle,
        ];
    }

    /** The track as the plain-PHP object the simulation works with. */
    public function grid(): TrackGrid
    {
        return new TrackGrid($this->width, $this->height, $this->cells);
    }
}
