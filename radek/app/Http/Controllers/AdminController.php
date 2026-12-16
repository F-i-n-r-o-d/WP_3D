<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRoleRequest;
use App\Models\Track;
use App\Models\TrainingRun;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function users(): View
    {
        return view('admin.users', [
            'users' => User::orderBy('id')->simplePaginate(25, ['id', 'name', 'email', 'is_admin']),
        ]);
    }

    public function updateRole(UpdateRoleRequest $request, int $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $account = $this->lockAccountChange($request, $user);
            $account->is_admin = $request->boolean('is_admin');
            $account->save();
        });

        return to_route('admin.users')->with('status', 'Role byla změněna.');
    }

    public function deleteUser(Request $request, int $user): RedirectResponse
    {
        DB::transaction(function () use ($request, $user): void {
            $this->lockAccountChange($request, $user)->delete();
        });

        return to_route('admin.users')->with('status', 'Účet byl smazán.');
    }

    public function tracks(): View
    {
        return view('admin.tracks', [
            'tracks' => Track::select('id', 'name', 'user_id', 'difficulty', 'circuit', 'is_public')
                ->with('user:id,name')->withCount('trainingRuns')->latest('id')->simplePaginate(25),
        ]);
    }

    public function deleteTrack(Request $request, int $track): RedirectResponse
    {
        DB::transaction(function () use ($request, $track): void {
            $this->assertAdmin($request);
            $track = Track::findOrFail($track);
            Gate::authorize('delete', $track);
            $track->delete();
        });

        return to_route('admin.tracks')->with('status', 'Trať byla smazána.');
    }

    public function runs(): View
    {
        return view('admin.runs', [
            'runs' => TrainingRun::select('id', 'user_id', 'track_id')
                ->with(['user:id,name', 'track:id,name'])->withCount('generations')->latest('id')->simplePaginate(25),
        ]);
    }

    public function deleteRun(Request $request, int $run): RedirectResponse
    {
        DB::transaction(function () use ($request, $run): void {
            $this->assertAdmin($request);
            TrainingRun::findOrFail($run)->delete();
        });

        return to_route('admin.runs')->with('status', 'Trénink byl smazán.');
    }

    private function lockAccountChange(Request $request, int $targetId): User
    {
        $actorId = $request->user()->id;
        abort_if($actorId === $targetId, 403);

        // Lock in a consistent order, then recheck the actor after acquiring the locks.
        $accounts = User::whereKey([$actorId, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        abort_unless($accounts->get($actorId)?->is_admin, 403);

        return $accounts->get($targetId) ?? abort(404);
    }

    private function assertAdmin(Request $request): void
    {
        abort_unless(User::whereKey($request->user()->id)->lockForUpdate()->first()?->is_admin, 403);
    }
}
