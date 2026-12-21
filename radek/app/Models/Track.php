<?php

namespace App\Models;

use App\Neuro\LapCheck;
use App\Neuro\TrackGrid;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'is_public', 'width', 'height', 'cells', 'start_x', 'start_y', 'start_angle', 'circuit', 'is_exam', 'max_steps', 'heights'])]
class Track extends Model
{
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'start_angle' => 'float',
            'is_exam' => 'boolean',
            'heights' => 'array',
        ];
    }

    /** Tracks that may be trained on, raced or listed as a choice: never an exam track. */
    public function scopeTrainable($query): Builder
    {
        return $query->where('is_exam', false);
    }

    /** Easiest first: the starter circuits, then any other track by id. */
    public function scopeEasiestFirst($query): Builder
    {
        return $query->orderByRaw("case difficulty when 'easy' then 0 when 'medium' then 1 when 'hard' then 2 else 3 end")->orderBy('id');
    }

    /**
     * The track with this id, but an exam track is not found: it is the frozen final
     * test, so no run, race or lap may use it.
     */
    public static function findTrainable(int $id): self
    {
        return static::query()->whereKey($id)->trainable()->firstOrFail();
    }

    /**
     * Route model bindings find the track by id. An exam track is not found, like a
     * missing one, so its page cannot be opened either.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return static::query()->where($field ?? $this->getRouteKeyName(), $value)->trainable()->firstOrFail();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function trainingRuns(): HasMany
    {
        return $this->hasMany(TrainingRun::class);
    }

    public function raceLaps(): HasMany
    {
        return $this->hasMany(RaceLap::class);
    }

    /**
     * After an edit, drives every saved lap again on the new layout (F23).
     * Laps that still reach the finish keep their new time, the others are deleted.
     */
    public function recheckLaps(): void
    {
        if ($this->is_exam) {
            return;
        }

        $grid = $this->grid();

        foreach ($this->raceLaps as $lap) {
            $steps = LapCheck::steps($grid, $this->start_x, $this->start_y, $this->start_angle, $lap->inputs, $this->simConfig());

            if ($steps === null) {
                $lap->delete();
            } else {
                $lap->update(['steps' => $steps]);
            }
        }
    }

    /**
     * The fastest lap any training has driven on each track, in steps: [track id => steps].
     * A track nobody has finished yet is not in the list.
     */
    public static function records(): Collection
    {
        $trainable = static::query()->trainable()->pluck('id');

        return DB::table('generations')
            ->whereNotNull('best_time')
            ->whereNotNull('track_id')
            ->whereIn('track_id', $trainable)
            ->groupBy('track_id')
            ->selectRaw('track_id, MIN(best_time) as steps')
            ->pluck('steps', 'track_id');
    }

    /** Czech names of the special surfaces on this track, for the track page. */
    public function surfaces(): array
    {
        $names = ['m' => 'bláto', 'i' => 'led', 'w' => 'voda', 'b' => 'most'];

        return array_values(array_filter($names, fn (string $cell) => str_contains($this->cells, $cell), ARRAY_FILTER_USE_KEY));
    }

    /** The record lap of a built-in track in steps; a player's own track has none. */
    public function recordSteps(): ?int
    {
        return $this->user_id === null ? (config('neuro.records')[$this->name] ?? null) : null;
    }

    /** One of the real circuits of the campaign (CircuitSeeder). */
    public function isCircuit(): bool
    {
        return $this->circuit !== null;
    }

    /**
     * What the circuit import knows about this circuit beyond its cells: the real lap length
     * (length_m) and named places along the lap (landmarks, grid x/y). Null for other tracks.
     */
    public function circuitInfo(): ?array
    {
        static $circuits = null;

        if ($this->circuit === null) {
            return null;
        }
        $circuits ??= json_decode(file_get_contents(database_path('data/tracks/circuits.json')), true, flags: JSON_THROW_ON_ERROR);

        return $circuits[$this->circuit] ?? null;
    }

    /** Most steps a drive may take here. The long real circuits have their own limit. */
    public function maxSteps(): int
    {
        return $this->max_steps ?? config('neuro.max_steps');
    }

    /** The simulation config for this track: config/neuro.php with this track's step limit. */
    public function simConfig(): array
    {
        return ['max_steps' => $this->maxSteps()] + config('neuro');
    }

    public function isPreset(): bool
    {
        return $this->difficulty !== null;
    }

    /** Czech name of the difficulty for presets, null for user tracks. */
    public function difficultyLabel(): ?string
    {
        return ['easy' => 'Lehká', 'medium' => 'Střední', 'hard' => 'Těžká'][$this->difficulty ?? ''] ?? null;
    }

    /**
     * The landscape around the track in the 3D view, chosen by circuit.
     * User tracks keep the green hillside.
     */
    public function theme(): string
    {
        return match ($this->circuit) {
            'bahrain' => 'canyon',
            'monza-gp', 'imola' => 'tuscany',
            default => 'alpine',
        };
    }

    /** What the canvas scripts in public/js/track.js need to draw the track. */
    public function forCanvas(): array
    {
        $bridge = $this->circuitInfo()['bridge'] ?? null;
        $cells = $this->cells;
        $levels = [];
        if ($bridge) {
            preg_match_all('/[UDX]/', $cells, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[0] as [$level, $index]) {
                $levels[$index] = $level;
                $cells[$index] = '#';
            }
        }

        return [
            ...($bridge ? ['bridge' => $bridge, 'levels' => $levels] : []),
            'width' => $this->width,
            'height' => $this->height,
            'cells' => $cells,
            'start_x' => $this->start_x,
            'start_y' => $this->start_y,
            'start_angle' => $this->start_angle,
            'theme' => $this->theme(),
            'circuit' => $this->circuit,
            'heights' => $this->heights,
        ];
    }

    /** The track as the plain-PHP object the simulation works with. */
    public function grid(): TrackGrid
    {
        return new TrackGrid($this->width, $this->height, $this->cells, $this->heights);
    }
}
