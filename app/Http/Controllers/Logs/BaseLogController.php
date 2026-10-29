<?php

namespace App\Http\Controllers\Logs;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreForstwirtLogRequest;
use App\Http\Requests\StoreRueckezugLogRequest;
use App\Http\Requests\StoreHarvesterLogRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use App\Services\WorkerLogService;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;

abstract class BaseLogController extends Controller
{
    protected WorkerLogService $workerLogService;
    protected ProjectService $projectService;

    public function __construct(WorkerLogService $workerLogService, ProjectService $projectService)
    {
        $this->workerLogService = $workerLogService;
        $this->projectService = $projectService;
    }
    // Subklassen müssen diese liefern:
    abstract protected function logModel(): string;       // z.B. ForstwirtLog::class
    abstract protected function logService(): string;     // z.B. ForstwirtLogService::class
    abstract protected function route(): string;    // z.B. 'log.forstwirt' oder 'log.harvester'
    abstract protected function addPreviousData(int $user_id, Collection $projects): Collection;


    private function getWorker(?int $worker_id): array
    {
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $isAdmin = false;

        // If an id is provided and the authenticated user is an admin, load the specified user.
        // Permission to view other users' logs is enforced in middleware.
        if ($user->isAdmin() && $worker_id !== null) {
            $worker = User::findOrFail($worker_id);
            $isAdmin = true;
        }else{
            $worker = $user;
        }

        $worker->full_name = $worker->first_name . ' ' . $worker->last_name;
        $worker->type = $worker->role->slug; // e.g. 'forstwirt' or 'harvester'

        return [$worker, $isAdmin];
    }

    private function getProjects(User $worker): Collection
    {
        // Get all open projects for the user's role
        $projects = $worker->openActiveProjects()->get();

        // Change $projects keys to id's
        $projects = $projects->keyBy('id');

        $projects = $this->addPreviousData($worker->id, $projects);

        return $projects;
    }

    /**
     * Common logic for showing the log form
     * 
     * Note: $id is optional and only used when an admin wants to view the log form for a specific user.
     *       Regular users will not provide an id and will see their own log form (when they try to add an id, the middelware handels the restriction).
     */
    public function show(?int $worker_id = null)
    {
        [$worker, $isAdmin] = $this->getWorker($worker_id);

        $projects = $this->getProjects($worker);

        // Check if today is alreay logged
        $today = now()->toDateString();
        //query date param
        $date = request()->query('date', $today);

        $existingLogs = $this->workerLogService->loadLogs($worker, $date);

        return view('log-forms/log', compact(['date', 'projects', 'worker', 'existingLogs', 'isAdmin']));      
    }

    public function storeLog(StoreForstwirtLogRequest|StoreRueckezugLogRequest|StoreHarvesterLogRequest $request): JsonResponse
    {
        $validated = $request->validated();
        /** @var \App\Models\User $user */
        $user = Auth::user();
        $workerId = (int) $validated['worker_id'];

        // prevent form spoofing: only allow admins to log for other users
        if (! $user->isAdmin() && $user->id !== $workerId) {
            return response()->json(['error' => 'Ungültige Benutzer-ID.'], 422);
        }

        $log = $this->workerLogService->saveLog($validated);

        $log->projectTitle = $log->project->title;
        $json = response()->json([
            'success' => true,
            'html' => view('log-forms.partials.log-summary-item', ['savedLog' => $log])->render(),
        ]);
    
        return $json;
    }

    public function editLog(int $worker_id, int $log_id): JsonResponse
    {
        return response()->json(['html' => $this->renderEditForm($worker_id, $log_id)]);
    }

    public function adminEditLog(int $worker_id, int $log_id): View
    {
        $worker = User::findOrFail($worker_id);
        $log = app($this->logService())->getLogById($worker->id, $log_id);
        $editDate = Carbon::parse($log->date)->toDateString();
        $projects = $this->projectService->getOpenProjects($worker->id, $editDate, $editDate);

        if (! $projects->contains('id', $log->project_id)) {
            $projects->push($this->projectService->getProjectById($log->project_id));
        }

        $projects = $projects->sortBy('title')->values();
        $prefill = app($this->logService())->getPrefill($log);
        $prefill['date'] = $editDate;
        $worker->full_name = $worker->first_name . ' ' . $worker->last_name;

        return view('log-forms.admin-edit', [
            'worker' => $worker,
            'projects' => $projects,
            'prefill' => $prefill,
            'editingLogId' => $log->id,
            'logType' => $prefill['type'],
        ]);
    }

    private function renderEditForm(int $worker_id, int $log_id): string
    {
        $worker = User::findOrFail($worker_id);
        $log = app($this->logService())->getLogById($worker->id, $log_id);
        $editDate = Carbon::parse($log->date)->toDateString();
        $projects = $this->projectService->getOpenProjects($worker->id, $editDate, $editDate);

        if (! $projects->contains('id', $log->project_id)) {
            $projects->push($this->projectService->getProjectById($log->project_id));
        }

        $projects = $projects->sortBy('title')->values();

        $prefill = app($this->logService())->getPrefill($log);

        return view('components.' . $prefill['type'] . '-form', [
            'projects' => $projects,
            'prefill' => $prefill,
            'worker_id' => $worker_id,
            'editingLogId' => $log->id,
        ])->render();
    }

    public function updateAdminLog(
        StoreForstwirtLogRequest|StoreRueckezugLogRequest|StoreHarvesterLogRequest $request
    ): RedirectResponse {
        $validated = $request->validated();
        $this->workerLogService->saveLog($validated);

        return redirect()->route('worker.show', ['worker_id' => $validated['worker_id']])
            ->with('success', 'Log erfolgreich gespeichert.');
    }

    public function deleteLog(int $worker_id, int $log_id): RedirectResponse
    {
        app($this->logService())->deleteLogById($worker_id, $log_id);

        return redirect()->back()->with('success', 'Log erfolgreich gelöscht.');

    }
}
