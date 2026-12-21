<?php

namespace App\Http\Controllers;

use App\Campaign\Plan;
use App\Models\Campaign;
use App\Models\Generation;
use App\Models\SavedBrain;
use App\Models\Track;
use App\Services\CampaignService;
use App\Services\TrainingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * The campaign as JSON for the campaign page: start a locked plan, follow its training,
 * watch the start, middle and end of every track and the drives of the final test.
 */
class CampaignController extends Controller
{
    public function __construct(private CampaignService $campaigns) {}

    /**
     * The campaign page: the plan form and the player's latest campaign, which the page script
     * follows through the JSON routes below. Tracks carry their cells, so every map is drawn
     * by the same track.js as the rest of the app; the huge test circuit only once it is needed.
     */
    public function page(Request $request): View
    {
        $campaign = Campaign::where('user_id', $request->user()->id)->latest('id')->first();
        $pool = $this->campaigns->pool();
        $tracks = $pool;
        if ($campaign?->isFinished()) {
            $extra = array_diff(array_column($campaign->exam['tracks'] ?? [], 'track_id'), $tracks->modelKeys());
            $tracks = $tracks->merge(Track::whereIn('id', $extra)->get());
        }

        return view('campaign.show', ['data' => [
            'campaign' => $campaign ? ['id' => $campaign->id, 'status' => $campaign->status] : null,
            'saved' => $request->user()->savedBrains()->oldest('id')->get(['id', 'name', 'campaign_id'])
                ->map(fn (SavedBrain $brain) => [
                    'id' => $brain->id,
                    'name' => $brain->name,
                    'start' => SavedBrain::startKey($brain->id),
                    'campaign' => $brain->campaign_id,
                ])->all(),
            'savedLimit' => SavedBrain::LIMIT,
            'pool' => $pool->modelKeys(),
            'tracks' => $tracks->mapWithKeys(fn (Track $track) => [$track->id => [
                'id' => $track->id,
                'name' => $track->name,
                'length_m' => $track->circuitInfo()['length_m'] ?? null,
                'record' => $track->recordSteps(),
            ] + $track->forCanvas()]),
            'rules' => [
                'maxTracks' => Plan::MAX_TRACKS,
                'generations' => Plan::GENERATIONS,
                'cars' => Plan::CARS,
                'minCars' => Plan::MIN_CARS,
                'starts' => Plan::STARTS,
                'methods' => Plan::METHODS,
                'curves' => Plan::CURVES,
                'styles' => Plan::STYLES,
            ],
            'stepsPerSecond' => config('neuro.steps_per_second'),
            'pathEvery' => ['training' => config('neuro.path_every'), 'test' => CampaignService::REPLAY_PATH_EVERY],
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $plan = Plan::fromArray($request->only(['start', 'method', 'curve', 'style', 'phases']));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['plan' => $e->getMessage()]);
        }

        $campaign = $this->campaigns->start($request->user(), $plan);

        return response()->json(['id' => $campaign->id], 201);
    }

    /** Everything the page shows: the plan, how far training is, its history and, once done, the final test. */
    public function show(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeOwner($request, $campaign);
        $plan = $campaign->toPlan();
        $trackIds = array_merge($plan->trackIds(), array_column($campaign->exam['tracks'] ?? [], 'track_id'));

        return response()->json([
            'status' => $campaign->status,
            'plan' => $plan->toArray(),
            'phases' => $plan->phases(),
            'timeline' => $plan->timeline(),
            'schedule' => $plan->schedule(),
            'generation' => $campaign->run->lastGenerationNumber(),
            'history' => $this->campaigns->history($campaign),
            'exam' => $campaign->exam,
            'tracks' => Track::whereIn('id', array_unique($trackIds))->orderBy('id')->get(['id', 'name']),
        ]);
    }

    /** One moment of the timeline driven again: only the start, middle and end of a track are kept. */
    public function replay(Request $request, Campaign $campaign, int $number, TrainingService $training): JsonResponse
    {
        $this->authorizeOwner($request, $campaign);
        $moments = [];
        foreach ($campaign->toPlan()->timeline() as $moment) {
            array_push($moments, $moment['start'], $moment['middle'], $moment['end']);
        }
        abort_unless(in_array($number, $moments, true), 404);

        $generation = Generation::where('training_run_id', $campaign->training_run_id)
            ->where('number', $number)
            ->firstOrFail();

        return response()->json($training->replay($campaign->run, $generation));
    }

    /** The three test cars on one track of the final test. */
    /**
     * The track is looked up here, not by route binding: binding hides exam tracks, and they are
     * the point of the test. examReplay() refuses a track this campaign was not tested on.
     */
    public function exam(Request $request, Campaign $campaign, int $track): JsonResponse
    {
        $this->authorizeOwner($request, $campaign);
        abort_unless($campaign->isFinished(), 404);

        return response()->json($this->campaigns->examReplay($campaign, Track::query()->findOrFail($track)));
    }

    /** Keeps the best car of a finished campaign in the player's account. */
    public function saveBrain(Request $request, Campaign $campaign): JsonResponse
    {
        $this->authorizeOwner($request, $campaign);
        $brain = $this->campaigns->saveBrain($campaign);

        return response()->json(['id' => $brain->id, 'name' => $brain->name, 'start' => SavedBrain::startKey($brain->id)], 201);
    }

    /** Throws a saved brain away; a campaign that is still training from it keeps it until it ends. */
    public function deleteBrain(Request $request, SavedBrain $brain): JsonResponse
    {
        abort_unless($brain->user_id === $request->user()->id, 403);
        $inUse = Campaign::query()->where('status', Campaign::TRAINING)
            ->whereHas('run', fn ($run) => $run->where('starter', SavedBrain::startKey($brain->id)))
            ->exists();
        if ($inUse) {
            throw ValidationException::withMessages(['brain' => 'Z tohohle mozku právě trénuje kampaň. Smazat ho jde, až skončí.']);
        }
        $brain->delete();

        return response()->json(null, 204);
    }

    private function authorizeOwner(Request $request, Campaign $campaign): void
    {
        abort_unless($campaign->user_id === $request->user()->id, 403);
    }
}
