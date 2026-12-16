<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRunRequest;
use App\Http\Requests\UpdateRunRequest;
use App\Jobs\TrainRunJob;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Neuro\TrackGrid;
use App\Services\TrainingService;
use App\Support\Lab;
use App\Support\LabResults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TrainingRunController extends Controller
{
    /** What the run page needs from a generation: everything but the genomes (megabytes for 1000 cars). */
    public const PAGE_COLUMNS = ['number', 'track_id', 'best_fitness', 'avg_fitness', 'finished_count', 'best_time', 'scores', 'score'];

    /** How long a queued training may wait in the jobs table before the page says no worker is picking it up. */
    private const QUEUE_STALL_SECONDS = 20;

    /** "Moje tréninky": every run of the logged-in user, newest first (F26). */
    public function index(Request $request): View
    {
        return view('runs.index', [
            // track and latestGeneration are loaded together with the runs, so the table needs no more queries.
            'runs' => $request->user()->trainingRuns()
                ->outsideCampaigns()
                ->with(['track', 'latestGeneration'])
                ->latest('id')
                ->simplePaginate(20),
        ]);
    }

    /** The form for a new run on one track (F12). */
    public function create(Request $request, TrainingService $training): View
    {
        $request->validate(['track' => ['required', 'integer']]);
        // An exam track is not found, so the form for a new run on it cannot be opened.
        $track = Track::findTrainable($request->integer('track'));
        Gate::authorize('view', $track);

        // Where the first generation can come from: the pretrained starters and my runs that have cars.
        $sources = TrainingRun::with(['track', 'latestGeneration'])
            ->outsideCampaigns()
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $request->user()->id))
            ->has('generations')
            ->orderByRaw('user_id is not null') // pretrained starters first
            ->orderByRaw('case when track_id = ? then 0 else 1 end', [$track->id])
            ->latest('id')
            ->get();

        return view('runs.create', [
            'track' => $track,
            // The lap this run will chase, shown next to the form.
            'record' => $training->record($track),
            'sources' => $sources,
            'starterId' => $sources->first(fn ($source) => $source->isPretrained() && $source->id === $request->integer('starter'))?->id,
            // The lab starts with the recipe that works; every choice can be changed in the form.
            'defaults' => [
                'population_size' => 100,
                'hidden_size' => config('neuro.hidden_default'),
                'mutation_rate' => 0.1,
                'mutation_strength' => 0.5,
            ] + (new TrainingRun)->only(['activation', 'optimizer', 'crossover', 'scoring', 'elite_count', 'tournament_size', 'mutation_decay', 'epochs']),
            'lab' => [
                'activation' => Lab::ACTIVATIONS,
                'optimizer' => Lab::OPTIMIZERS,
                'crossover' => Lab::CROSSOVERS,
                'scoring' => Lab::SCORINGS,
            ],
            // What each choice scored in the experiment (tools/compare-settings.php).
            'results' => new LabResults,
            'inputs' => config('neuro.inputs'),
            'outputs' => config('neuro.outputs'),
        ]);
    }

    public function store(StoreRunRequest $request): RedirectResponse
    {
        $data = $request->validated();
        // Without a seed, pick one, so the run can still be repeated later (N3).
        $data['seed'] ??= random_int(0, 2_147_483_647);
        // A transferred brain keeps its shape: the hidden layer and its activation come from the source run.
        if (isset($data['parent_run_id'])) {
            $source = TrainingRun::findOrFail($data['parent_run_id']);
            $data['hidden_size'] = $source->hidden_size;
            $data['activation'] = $source->activation;
        }

        $run = new TrainingRun($data);
        $run->user()->associate($request->user());
        // A new run trains at once, up to the epoch budget the form asked for, so it does not sit
        // empty until the first "Trénovat" click: the job trains one generation at a time.
        $run->target_generation = min($run->epochs, TrainingService::MAX_GENERATIONS);
        $run->save();

        TrainRunJob::dispatch($run->id);

        return redirect()->route('runs.show', $run);
    }

    /** Rename my run or change its epoch budget. An empty name means "use the default label" again. */
    public function update(UpdateRunRequest $request, TrainingRun $run): RedirectResponse
    {
        Gate::authorize('update', $run);

        $name = $request->validated('name');

        $run->update([
            'name' => $name === '' ? null : $name,
            'epochs' => $request->validated('epochs', $run->epochs),
        ]);

        return redirect()->route('runs.show', $run)->with('status', 'Trénink uložen.');
    }

    /** Deleting a run also deletes its generations (foreign key cascade). */
    public function destroy(TrainingRun $run): RedirectResponse
    {
        Gate::authorize('delete', $run);

        $run->delete();

        return redirect()->route('runs.index')->with('status', 'Trénink smazán.');
    }

    /** The run page: replay, generation slider, chart and the "Trénuj" button (F12–F14, F18–F20). */
    public function show(Request $request, TrainingRun $run, TrainingService $training): View|RedirectResponse
    {
        Gate::authorize('view', $run);
        // A campaign keeps only a few generations, which this page cannot play: the campaign page shows them.
        if ($run->campaign()->exists()) {
            return redirect()->route('campaign.page');
        }

        $run->load(['track', 'parent.track']);
        // The page looks at one track at a time: the one the run stands on, or ?track=<id>.
        $track = $this->viewedTrack($request, $run);

        // Only my own other runs on this track (standing here, or trained here before moving on)
        // can be laid next to this one, whoever owns the run itself.
        $others = $request->user()->trainingRuns()
            ->outsideCampaigns()
            ->where(fn ($query) => $query
                ->where('track_id', $track->id)
                ->orWhereHas('generations', fn ($generations) => $generations->where('track_id', $track->id)))
            ->whereKeyNot($run->id);

        $candidateRuns = (clone $others)->has('generations')->latest('id')->get(['id']);

        // Where the run can train next: the presets and my own tracks, plus the two tracks on this page.
        // An exam track is not a choice, so it is left out here as well.
        $trainTracks = Track::where(fn ($query) => $query->whereNotNull('difficulty')->whereNull('user_id'))
            ->orWhere('user_id', $request->user()->id)
            ->orderByRaw('difficulty is null')->orderBy('id')
            ->get()->push($run->track, $track)->filter(fn (Track $choice) => ! $choice->is_exam)->unique('id');

        // ?compare=<id>: a single positive integer naming one of the runs above, otherwise 404.
        $comparison = null;
        if ($request->query->has('compare')) {
            $compareId = filter_var($request->query('compare'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($compareId === false, 404);
            // Only the numbers for the chart are loaded, never the genomes.
            $comparison = $others->with('generations:training_run_id,number,best_fitness,avg_fitness')
                ->findOrFail($compareId);
        }

        // Everything the replay script needs, passed to it as JSON in the page.
        $data = [
            'trainUrl' => route('runs.train', $run),
            'progressUrl' => route('runs.progress', [$run, 'track' => $track->id]),
            'stopUrl' => route('runs.stop', $run),
            // The track on screen and the track the run stands on; training elsewhere reloads the page there.
            'trackId' => $track->id,
            'standsOn' => $run->track_id,
            'epochs' => $run->epochs,
            'epochsLeft' => $run->epochsLeft(),
            'maxSteps' => $track->maxSteps(),
            // The score table: the best car of the newest generation on every preset track.
            'board' => $training->board($run),
            // The generation the queue job is training towards; the page keeps polling while it is ahead.
            'target' => $run->target_generation,
            'training' => $run->isTraining(),
            // The script appends /generations/{n}/replay to this.
            'runUrl' => route('runs.show', $run),
            // The record ghost, loaded after the page.
            'chaseUrl' => route('runs.chase', [$run, 'track' => $track->id]),
            'runId' => $run->id,
            'hiddenSize' => $run->hidden_size,
            'stepsPerSecond' => config('neuro.steps_per_second'),
            'populationSize' => $run->population_size,
            'pathEvery' => config('neuro.path_every'),
            'swarmEvery' => config('neuro.swarm_every'),
            'track' => $track->forCanvas(),
            // Sensor settings, so the replay can draw the best car's rays.
            'sensors' => [
                'angles' => config('neuro.sensor_angles_deg'),
                'range' => config('neuro.sensor_range'),
                'drivable' => TrackGrid::DRIVABLE,
            ],
            'generations' => $run->generations()
                ->get(self::PAGE_COLUMNS)
                ->map(fn ($generation) => $generation->onTrack($track->id))
                ->all(),
            'comparison' => $comparison === null ? null : [
                'id' => $comparison->id,
                'generations' => $comparison->generations
                    ->map(fn ($generation) => $generation->only(['number', 'best_fitness', 'avg_fitness']))
                    ->all(),
            ],
        ];

        return view('runs.show', [
            'run' => $run,
            'track' => $track,
            'data' => $data,
            // The fastest lap any run has driven on this track; null until a car finishes it.
            'record' => $training->record($track),
            'candidateRuns' => $candidateRuns,
            'comparison' => $comparison,
            'trainTracks' => $trainTracks,
            // True when the run still has generations to train but its job waits in the queue unconsumed.
            'queueStalled' => $this->queueStalled($run),
        ]);
    }

    /**
     * True while the run has generations to train and its training job has waited in the jobs table
     * for longer than QUEUE_STALL_SECONDS: no queue worker is running, so nothing will train until one does.
     */
    private function queueStalled(TrainingRun $run): bool
    {
        if (! $run->isTraining()) {
            return false;
        }

        // The queue is the database: one row per waiting job. A reserved row is one a worker has
        // already taken, so the page stays quiet while training is in progress.
        $waiting = DB::table('jobs')
            ->where('queue', config('queue.connections.database.queue'))
            ->whereNull('reserved_at')
            ->where('payload', 'like', '%TrainRunJob%')
            ->where('payload', 'like', '%runId\\";i:'.$run->id.';%')
            ->min('created_at');

        return $waiting !== null && $waiting <= now()->subSeconds(self::QUEUE_STALL_SECONDS)->getTimestamp();
    }
}
