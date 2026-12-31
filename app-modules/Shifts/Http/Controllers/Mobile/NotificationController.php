<?php

namespace AppModules\Shifts\Http\Controllers\Mobile;

use App\Http\Controllers\Api\Mobile\MobileController;
use App\Notifications\LeaveFromSheetNotice;
use AppModules\Shifts\Notifications\ShiftNotice;
use AppModules\TimePermissions\Notifications\PermissionNotice;
use AppModules\EmailLog\Notifications\PortalAlert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The employee's notices for the app: a shift request approved, moved on or rejected, "not logged in", and leave the
 * system added from an attendance sheet. The same records as the bell of the website, so read here is read there.
 */
class NotificationController extends MobileController
{
    private const TYPES = [ShiftNotice::class, LeaveFromSheetNotice::class, PermissionNotice::class, PortalAlert::class];

    public function index(Request $request)
    {
        $request->validate(['unread' => 'nullable|boolean', 'per_page' => 'nullable|integer|between:1,100', 'page' => 'nullable|integer|min:1']);

        $page = $this->notices()->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))->paginate((int) ($request->per_page ?: 20));

        $notices = collect($page->items())->map(fn ($n) => $this->notice($n));
        // my own request, or one of my team to decide: the app opens another screen for each
        $owners = DB::table('shift_requests')->whereIn('id', $notices->pluck('shift_request_id')->filter())->pluck('user_id', 'id');

        return $this->ok([
            'unread_count' => $this->unread(),
            'notifications' => $notices->map(fn ($n) => ['shift_request_of' => $n['shift_request_id'] && isset($owners[$n['shift_request_id']])
                ? ((int) $owners[$n['shift_request_id']] === (int) $this->me()->id ? 'me' : 'team') : null] + $n)->values(),
            'pagination' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Mark some (ids) or all of them as read. */
    public function read(Request $request)
    {
        $request->validate(['ids' => 'nullable|array|max:200', 'ids.*' => 'string|max:64']);

        $this->notices()->whereNull('read_at')->when($request->filled('ids'), fn ($q) => $q->whereIn('id', $request->ids))->update(['read_at' => now()]);

        return $this->ok(['unread_count' => $this->unread()], 'Marked as read.');
    }

    private function notices()
    {
        return $this->me()->notifications()->whereIn('type', self::TYPES);
    }

    private function unread(): int
    {
        return $this->notices()->whereNull('read_at')->count();
    }

    private function notice($n): array
    {
        $data = (array) $n->data;

        // an alert written by HR / admin (Email Log): its own words, not translated
        if ($n->type === PortalAlert::class) {
            return ['id' => $n->id, 'type' => 'alert', 'title' => (string) ($data['title'] ?? 'Alert'),
                'text' => (string) ($data['text'] ?? '') . (!empty($data['by_name']) ? "\n— " . $data['by_name'] : ''),
                'shift_request_id' => null, 'permission_id' => null, 'read' => $n->read_at !== null, 'created_at' => $this->time($n->created_at)];
        }

        if ($n->type === LeaveFromSheetNotice::class) {
            [$type, $title, $text, $params] = ['leave_added', 'Leave added and approved: :v1', 'Created by the system from the attendance Excel upload', ['v1' => $data['days'] ?? '']];
        } elseif ($n->type === PermissionNotice::class) {
            $params = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) ($data['params'] ?? []));
            [$type, $title, $text] = ['permission', $data['title'] ?? 'Permission', $data['text'] ?? ''];
        } else {
            $params = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) ($data['params'] ?? []));
            [$type, $title, $text] = [($data['kind'] ?? '') === 'request' ? 'shift_request' : 'shift_alert', $data['title'] ?? 'Shift', $data['text'] ?? ''];
        }

        return [
            'id' => $n->id,
            'type' => $type,                                                 // shift_request | shift_alert | leave_added | permission | alert
            'title' => __($title, $params),
            'text' => __($text, $params),
            'shift_request_id' => $type === 'shift_request' && !empty($params['request_id']) ? (int) $params['request_id'] : null,
            'permission_id' => $type === 'permission' ? (int) ($params['permission_id'] ?? 0) : null,
            'read' => $n->read_at !== null,
            'created_at' => $this->time($n->created_at),
        ];
    }
}
