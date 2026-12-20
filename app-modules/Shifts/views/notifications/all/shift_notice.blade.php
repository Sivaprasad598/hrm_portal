{{-- A notice about shifts in the bell (AppModules\Shifts\Notifications\ShiftNotice). --}}
@php $sn = $notification->data; $sp = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) ($sn['params'] ?? [])); @endphp
<x-cards.notification :notification="$notification"
                      :link="$sn['url'] ?? route('attendances.by_member', ['user_id' => user()->id])"
                      :image="company()->logo_url"
                      :title="__($sn['title'] ?? 'Shift', $sp)"
                      :text="__($sn['text'] ?? '', $sp)"
                      :time="$notification->created_at"/>
