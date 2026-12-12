<?php

namespace AppModules\WorkSchedule\Http\Controllers;

use App\Helper\Reply;
use App\Services\Tracker\ProjectTracker;
use AppModules\WorkSchedule\Services\MapLayers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A project's map layers: add (GeoJSON, KML / KMZ, Shapefile), link their features to work items by one attribute,
 * rename / recolour, delete. The map itself is drawn by ScheduleController::show (?tab=map).
 */
class MapController extends ScheduleController
{
    public function create($id)
    {
        $this->project = $this->project($id, true);

        return $this->panel('work-schedule.layer-add', 'Add a map layer');
    }

    public function store(Request $request, $id)
    {
        $project = $this->project($id, true);
        $files = [];
        foreach ((array) $request->file('files', []) as $file) {
            if (!$file || !$file->isValid()) {
                $this->fail('A file did not arrive whole; try again.');
            }
            if ($file->getSize() > MapLayers::MAX_BYTES) {
                $this->fail('"' . $file->getClientOriginalName() . '" is larger than ' . (MapLayers::MAX_BYTES / 1048576) . ' MB.');
            }
            $files[] = ['path' => $file->getRealPath(), 'name' => $file->getClientOriginalName()];
        }
        if (!$files) {
            $this->fail('Choose the file: GeoJSON, KML / KMZ, or a Shapefile (.shp with its .dbf, or one .zip).');
        }

        try {
            $read = (new MapLayers())->read($files);
        } catch (\RuntimeException $e) {
            $this->fail($e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $this->fail('The file could not be read as a map layer.');
        }

        $name = trim((string) $request->name);
        $sort = (int) DB::table('tracker_map_layers')->where('project_id', $project->id)->max('sort');
        $first = null;
        DB::transaction(function () use ($read, $project, $name, &$sort, &$first) {
            foreach ($read as $layer) {
                $p = MapLayers::prepare($layer);
                $id = DB::table('tracker_map_layers')->insertGetId([
                    'company_id' => company()->id, 'project_id' => $project->id,
                    'name' => mb_substr(count($read) === 1 && $name !== '' ? $name : $layer['name'], 0, 120),
                    'format' => $layer['format'], 'geometry' => $p['geometry'], 'geographic' => $p['geographic'], 'crs' => $p['crs'] ? mb_substr($p['crs'], 0, 191) : null,
                    'features' => json_encode($p['features'], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'feature_count' => count($p['features']),
                    'fields' => json_encode($p['fields'], JSON_UNESCAPED_UNICODE), 'bbox' => json_encode($p['bbox']),
                    'link_field' => $p['link_field'], 'label_field' => $p['label_field'], 'sort' => ++$sort,
                    'created_by' => user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $first ??= $id;
            }
        });

        $count = array_sum(array_map(fn ($l) => count($l['features']), $read));

        return Reply::successWithData((count($read) === 1 ? 'Layer added' : count($read) . ' layers added') . ' (' . number_format($count) . ' features). Link them to the work to see the progress.',
            ['redirectUrl' => route('work-schedule.show', [$project->id, 'tab' => 'map']), 'layer' => $first]);
    }

    /** Name, colour, which attribute names the work, and the links (value -> work item). ?field= shows another attribute's values. */
    public function edit(Request $request, $id, $layer)
    {
        $this->project = $this->project($id, true);
        $this->layer = $this->layer($this->project->id, $layer);
        $this->fields = json_decode((string) $this->layer->fields, true) ?: [];
        $this->field = in_array($request->field, $this->fields, true) ? $request->field : $this->layer->link_field;
        $features = json_decode((string) $this->layer->features, true) ?: [];
        $this->values = MapLayers::values($features, $this->field);
        $this->tooMany = count($this->values) > MapLayers::MAX_VALUES;
        $this->links = $this->field === $this->layer->link_field
            ? DB::table('tracker_map_links')->where('layer_id', $this->layer->id)->pluck('task_id', 'value')->all() : [];
        $t = app(ProjectTracker::class)->forProject($this->project);
        $this->work = MapLayers::workOptions($t);
        $this->suggest = $this->tooMany ? [] : MapLayers::autoMatch(array_keys($this->values), $this->work);

        return $this->panel('work-schedule.layer-form', 'Map layer');
    }

    public function update(Request $request, $id, $layer)
    {
        $project = $this->project($id, true);
        $layer = $this->layer($project->id, $layer);
        $name = trim((string) $request->name);
        if ($name === '') {
            $this->fail('Give the layer a name.');
        }
        $fields = json_decode((string) $layer->fields, true) ?: [];
        $field = in_array($request->link_field, $fields, true) ? $request->link_field : null;
        $label = in_array($request->label_field, $fields, true) ? $request->label_field : $field;
        $color = preg_match('/^#[0-9a-f]{6}$/i', (string) $request->color) ? strtolower($request->color) : null;

        $features = json_decode((string) $layer->features, true) ?: [];
        $values = MapLayers::values($features, $field);
        $workIds = app(ProjectTracker::class)->forProject($project)['tasks']->pluck('id')->map(fn ($i) => (int) $i)->all();
        $links = [];
        foreach ((array) $request->input('links', []) as $k => $taskId) {
            $value = MapLayers::text(is_array($taskId) ? null : ($request->input('values.' . $k) ?? null));
            $taskId = (int) $taskId;
            if ($value !== '' && $taskId && isset($values[$value]) && in_array($taskId, $workIds, true)) {
                $links[$value] = $taskId;
            }
        }

        DB::transaction(function () use ($layer, $name, $field, $label, $color, $links) {
            DB::table('tracker_map_layers')->where('id', $layer->id)->update(['name' => mb_substr($name, 0, 120), 'link_field' => $field,
                'label_field' => $label, 'color' => $color, 'updated_at' => now()]);
            DB::table('tracker_map_links')->where('layer_id', $layer->id)->delete();
            foreach (array_chunk(array_map(fn ($v, $t) => ['layer_id' => $layer->id, 'value' => $v, 'task_id' => $t, 'created_at' => now(), 'updated_at' => now()],
                array_keys($links), $links), 500) as $chunk) {
                DB::table('tracker_map_links')->insert($chunk);
            }
        });

        $linked = 0;
        foreach ($links as $v => $t) {
            $linked += $values[$v];
        }

        return Reply::successWithData('Layer saved: ' . number_format($linked) . ' of ' . number_format(count($features)) . ' features linked to work.',
            ['redirectUrl' => route('work-schedule.show', [$project->id, 'tab' => 'map'])]);
    }

    public function destroy($id, $layer)
    {
        $project = $this->project($id, true);
        $layer = $this->layer($project->id, $layer);
        DB::transaction(function () use ($layer) {
            DB::table('tracker_map_links')->where('layer_id', $layer->id)->delete();
            DB::table('tracker_map_layers')->where('id', $layer->id)->delete();
        });

        return Reply::success('Layer deleted.');
    }

    private function layer(int $projectId, $id): object
    {
        $layer = DB::table('tracker_map_layers')->where('project_id', $projectId)->where('id', (int) $id)->first();
        abort_if(!$layer, 404);

        return $layer;
    }
}
