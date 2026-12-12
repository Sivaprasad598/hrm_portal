{{-- A Schedule & Map alert in the bell (AppModules\WorkSchedule\Notifications\WorkAlert). --}}
@php $wa = $notification->data; $wp = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) ($wa['params'] ?? [])); @endphp
<x-cards.notification :notification="$notification"
                      :link="$wa['url'] ?? route('work-schedule.alerts')"
                      :image="company()->logo_url"
                      :title="__($wa['title'] ?? 'Schedule alert', $wp)"
                      :text="__($wa['text'] ?? '', $wp)"
                      :time="$notification->created_at"/>
