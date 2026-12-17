<?php

namespace AppModules\Crm\Services;

use App\Models\Task;
use AppModules\Crm\Support\CrmSettings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * One-time move from Zoho Projects (SRS 5.13 / 6.5), 2026-12-17: each Zoho project becomes a Work project (status, dates,
 * per cent complete, the client when its name matches an account) and its tasks become tasks (dates, done or not, the
 * people by e-mail). Each is brought in once (crm_zoho_links); run again to pick up new ones. Nothing is changed in Zoho.
 * Sign-in: the Zoho client of the Connections tab with a refresh token for ZohoProjects.projects.READ and ZohoProjects.tasks.READ.
 */
class ZohoProjects
{
    private ?string $token = null;

    private array $n = ['projects' => 0, 'tasks' => 0, 'seen' => 0];

    public function __construct(private int $cid, private int $userId)
    {
    }

    public static function ready(int $cid): bool
    {
        return CrmSettings::get('zoho.client', '', $cid) !== '' && CrmSettings::get('zoho.secret', '', $cid) !== ''
            && (CrmSettings::get('zoho.projects_refresh', '', $cid) !== '' || CrmSettings::get('zoho.refresh', '', $cid) !== '');
    }

    /** Sign in and read the portals; nothing is imported. */
    public function check(): string
    {
        return implode(', ', array_map(fn ($p) => ($p['name'] ?? '') . ' (' . ($p['id_string'] ?? '') . ')', $this->get('portals/')['portals'] ?? [])) ?: 'signed in, no portal';
    }

    public function run(): array
    {
        $portal = CrmSettings::get('zoho.portal', '', $this->cid) ?: (string) ($this->get('portals/')['portals'][0]['id_string'] ?? '');
        if ($portal === '') {
            throw new RuntimeException('No Zoho Projects portal was found for this login.');
        }
        for ($index = 1; ; $index += 100) {
            $projects = $this->get('portal/' . $portal . '/projects/', ['index' => $index, 'range' => 100])['projects'] ?? [];
            foreach ($projects as $zp) {
                $local = $this->project($zp);
                for ($t = 1; ; $t += 100) {
                    $tasks = $this->get('portal/' . $portal . '/projects/' . $zp['id_string'] . '/tasks/', ['index' => $t, 'range' => 100])['tasks'] ?? [];
                    foreach ($tasks as $zt) {
                        $this->task($zt, $local);
                    }
                    if (count($tasks) < 100) {
                        break;
                    }
                }
            }
            if (count($projects) < 100) {
                break;
            }
        }
        CrmSettings::put(['zoho.projects_last' => now()->toDateTimeString(), 'zoho.projects_counts' => json_encode($this->n)], $this->cid);

        return $this->n;
    }

    private function project(array $zp): int
    {
        if ($id = $this->local('ZProjects', (string) $zp['id_string'])) {
            $this->n['seen']++;

            return $id;
        }
        $status = strtolower((string) ($zp['status'] ?? 'active'));
        $client = DB::table('client_details')->where('company_id', $this->cid)->get(['user_id', 'company_name'])
            ->first(fn ($a) => Accounts::normalName($a->company_name) !== '' && str_contains(Accounts::normalName($zp['name'] ?? ''), Accounts::normalName($a->company_name)));
        $id = (int) DB::table('projects')->insertGetId(['company_id' => $this->cid, 'project_name' => mb_substr((string) ($zp['name'] ?? 'Zoho project'), 0, 191),
            'project_summary' => !empty($zp['description']) ? nl2br(e(strip_tags($zp['description']))) : null, 'start_date' => $this->date($zp['start_date'] ?? null) ?? now()->toDateString(),
            'deadline' => $this->date($zp['end_date'] ?? null), 'client_id' => $client->user_id ?? null, 'completion_percent' => (int) ($zp['percent_complete'] ?? 0),
            'calculate_task_progress' => 'manual', 'status' => str_contains($status, 'complet') || str_contains($status, 'closed') ? 'finished' : 'in progress', 'public' => 0,
            'added_by' => $this->userId, 'last_updated_by' => $this->userId, 'hash' => md5(microtime() . $zp['id_string']), 'created_at' => now(), 'updated_at' => now()]);
        $this->keep('ZProjects', (string) $zp['id_string'], 'project', $id);
        $this->n['projects']++;

        return $id;
    }

    private function task(array $zt, int $projectId): void
    {
        if ($this->local('ZTasks', (string) $zt['id_string'])) {
            $this->n['seen']++;

            return;
        }
        $done = (bool) ($zt['completed'] ?? false) || str_contains(strtolower((string) ($zt['status']['name'] ?? '')), 'clos');
        $task = new Task();
        $task->forceFill(['heading' => mb_substr((string) ($zt['name'] ?? 'Task'), 0, 190), 'description' => !empty($zt['description']) ? strip_tags($zt['description']) : null,
            'project_id' => $projectId, 'company_id' => $this->cid, 'start_date' => $this->date($zt['start_date'] ?? null), 'due_date' => $this->date($zt['end_date'] ?? null),
            'status' => $done ? 'completed' : 'incomplete', 'completed_on' => $done ? now() : null,
            'board_column_id' => DB::table('taskboard_columns')->where('slug', $done ? 'completed' : 'incomplete')->value('id'), 'priority' => 'medium', 'work_type' => 'task',
            'estimate_hours' => 0, 'estimate_minutes' => 0, 'column_priority' => 0, 'hash' => md5(microtime() . $zt['id_string']),
            'created_by' => $this->userId, 'added_by' => $this->userId, 'last_updated_by' => $this->userId])->saveQuietly();   // brought in: nobody is notified
        foreach ($zt['details']['owners'] ?? [] as $o) {
            $uid = !empty($o['email']) ? DB::table('users')->where('company_id', $this->cid)->whereRaw('LOWER(email) = ?', [strtolower($o['email'])])->value('id') : null;
            if ($uid) {
                DB::table('task_users')->insertOrIgnore(['task_id' => $task->id, 'user_id' => $uid, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->keep('ZTasks', (string) $zt['id_string'], 'task', (int) $task->id);
        $this->n['tasks']++;
    }

    /** Zoho Projects gives MM-dd-yyyy. */
    private function date($v): ?string
    {
        if (!$v) {
            return null;
        }
        try {
            return (preg_match('#^\d{2}-\d{2}-\d{4}$#', $v) ? Carbon::createFromFormat('m-d-Y', $v) : Carbon::parse($v))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function local(string $module, string $zid): ?int
    {
        return (int) DB::table('crm_zoho_links')->where('company_id', $this->cid)->where('module', $module)->where('zoho_id', $zid)->value('local_id') ?: null;
    }

    private function keep(string $module, string $zid, string $type, int $localId): void
    {
        DB::table('crm_zoho_links')->insertOrIgnore(['company_id' => $this->cid, 'module' => $module, 'zoho_id' => $zid, 'local_type' => $type, 'local_id' => $localId, 'created_at' => now()]);
    }

    private function get(string $path, array $query = []): array
    {
        $this->token ??= $this->signIn();
        $res = Http::withHeaders(['Authorization' => 'Zoho-oauthtoken ' . $this->token])->timeout(60)
            ->get('https://projectsapi.zoho.' . CrmSettings::get('zoho.dc', 'in', $this->cid) . '/restapi/' . $path, $query);
        if ($res->status() === 204) {
            return [];
        }
        if (!$res->successful()) {
            throw new RuntimeException('Zoho Projects answered ' . $res->status() . '.');
        }

        return (array) $res->json();
    }

    private function signIn(): string
    {
        $c = $this->cid;
        $refresh = CrmSettings::get('zoho.projects_refresh', '', $c) ?: CrmSettings::get('zoho.refresh', '', $c);
        $res = Http::asForm()->timeout(30)->post('https://accounts.zoho.' . CrmSettings::get('zoho.dc', 'in', $c) . '/oauth/v2/token', [
            'refresh_token' => Crypt::decryptString((string) $refresh), 'client_id' => CrmSettings::get('zoho.client', '', $c),
            'client_secret' => Crypt::decryptString((string) CrmSettings::get('zoho.secret', '', $c)), 'grant_type' => 'refresh_token']);
        if (!$res->successful() || !$res->json('access_token')) {
            throw new RuntimeException('Zoho refused the sign-in for Projects' . ($res->json('error') ? ' (' . $res->json('error') . ')' : '') . '.');
        }

        return (string) $res->json('access_token');
    }
}
