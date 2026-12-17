<?php

namespace AppModules\CrmDelivery\Services;

use App\Models\Task;
use App\Models\TaskboardColumn;
use Illuminate\Support\Facades\DB;

/**
 * The delivery milestones a client asked for (Revit questionnaire #29: Concept, Design, Coordination, Final submission)
 * become the phases of the project made from the PO (SRS 3.3, 5.13): Epics in the project tracker, without dates yet.
 */
class Phases
{
    public static function fromAnswers(int $projectId, int $opportunityId, ?string $line): int
    {
        $raw = DB::table('crm_opportunity_answers')->where('opportunity_id', $opportunityId)->where('question', 'milestones')
            ->when($line, fn ($q) => $q->where('line', $line))->value('value');
        $names = array_values(array_filter(array_map(fn ($n) => is_string($n) ? trim($n) : '', (array) (json_decode((string) $raw, true) ?: []))));

        if (!$names || DB::table('tasks')->where('project_id', $projectId)->whereNull('deleted_at')->exists()) {
            return 0;
        }

        $project = DB::table('projects')->where('id', $projectId)->first(['company_id', 'start_date']);
        $column = TaskboardColumn::where('slug', 'incomplete')->value('id') ?? TaskboardColumn::value('id');

        foreach ($names as $name) {
            $task = new Task();
            $task->forceFill(['heading' => mb_substr($name, 0, 190), 'work_type' => 'epic', 'project_id' => $projectId, 'company_id' => $project->company_id, 'start_date' => $project->start_date,
                'board_column_id' => $column, 'priority' => 'medium', 'estimate_hours' => 0, 'estimate_minutes' => 0, 'column_priority' => 0, 'hash' => md5(microtime() . $name),
                'created_by' => user()?->id, 'added_by' => user()?->id, 'last_updated_by' => user()?->id])->saveQuietly();   // a group, nobody assigned: no notices
        }

        return count($names);
    }
}
