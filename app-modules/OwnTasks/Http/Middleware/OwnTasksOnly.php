<?php

namespace AppModules\OwnTasks\Http\Middleware;

use App\Models\Project;
use Closure;
use Illuminate\Http\Request;

/** Who may add tasks at "added" (not "all") adds them for themselves: no other people, no Excel import, no recurring ones. */
class OwnTasksOnly
{
    private const CLOSED = ['tasks.import', 'tasks.import.*', 'recurring-task.create', 'recurring-task.store'];

    public function handle(Request $request, Closure $next)
    {
        if (!$request->routeIs('tasks.create', 'tasks.store', ...self::CLOSED) || !user() || user()->permission('add_tasks') !== 'added') {
            return $next($request);
        }

        abort_if($request->routeIs(...self::CLOSED), 403);

        // the admin of a project goes on adding its tasks for its people
        $project = $request->input('project_id') ?: $request->input('task_project_id');

        if ($project && Project::where('id', $project)->where('project_admin', user()->id)->exists()) {
            return $next($request);
        }

        $request->attributes->set('own_tasks', true);

        foreach (['project_id', 'task_project_id', 'milestone_id', 'taskId', 'duplicate_task', 'repeat', 'mention_user_id', 'template_id'] as $key) {
            $request->query->remove($key);
            $request->request->remove($key);
        }

        if (user()->permission('change_status') !== 'all') {
            $request->request->remove('board_column_id');   // not on their form: it starts at the usual status
        }

        $request->merge($request->routeIs('tasks.store') ? ['user_id' => [user()->id], 'mention_user_ids' => null] : ['default_assign' => user()->id]);

        return $next($request);
    }
}
