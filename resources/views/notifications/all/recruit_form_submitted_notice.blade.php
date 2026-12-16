{{-- To HR: a candidate filled in the form from the link they were emailed (RecruitPlus, RecruitFormSubmittedNotice). --}}
<x-cards.notification :notification="$notification"
                      :link="route('candidates.show', $notification->data['id'] ?? 0)"
                      :image="user()->image_url"
                      :title="__('Form received')"
                      :text="__(':name sent their details and resume.', ['name' => $notification->data['candidate'] ?? ''])"
                      :time="$notification->created_at"/>
