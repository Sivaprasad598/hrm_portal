<x-cards.notification :notification="$notification" :link="route('leaves.index')"
                      :image="user()->image_url"
                      :title="__('Leave added and approved: :v1', ['v1' => $notification->data['days'] ?? ''])"
                      :text="__('Created by the system from the attendance Excel upload')"
                      :time="$notification->created_at"/>
