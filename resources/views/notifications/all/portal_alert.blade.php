{{-- An alert sent on Admin -> Email Log (AppModules\EmailLog\Notifications\PortalAlert). --}}
@php $alertData = (array) $notification->data; @endphp
<x-cards.notification :notification="$notification" :link="route('email-log.alert', $notification->id)"
                      type="icon" image='<i class="fa fa-bell"></i>'
                      :title="$alertData['title'] ?? __('Alert')"
                      :text="\Illuminate\Support\Str::limit($alertData['text'] ?? '', 90) . (!empty($alertData['by_name']) ? ' · ' . $alertData['by_name'] : '')"
                      :time="$notification->created_at"/>
