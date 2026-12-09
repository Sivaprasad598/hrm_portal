<x-cards.notification :notification="$notification"
                      :link="$notification->data['url'] ?? route('crm.meetings.index')"
                      :image="company()->logo_url"
                      :title="$notification->data['title'] ?? 'Sales'"
                      :text="$notification->data['text'] ?? ''"
                      :time="$notification->created_at"/>
