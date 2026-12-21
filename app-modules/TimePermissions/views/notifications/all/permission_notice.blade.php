{{-- A permission in the bell (AppModules\TimePermissions\Notifications\PermissionNotice). --}}
@php $pn = $notification->data; $pp = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) ($pn['params'] ?? [])); @endphp
<x-cards.notification :notification="$notification"
                      :link="$pn['url'] ?? route('my-permissions.index')"
                      :image="company()->logo_url"
                      :title="__($pn['title'] ?? 'Permission', $pp)"
                      :text="__($pn['text'] ?? '', $pp)"
                      :time="$notification->created_at"/>
