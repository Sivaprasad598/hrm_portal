{{-- The bell: a new employee sent their joining form (AppModules\JoiningForms\Notifications\JoiningFormNotice) --}}
@php $jn = $notification->data; @endphp
<x-cards.notification :notification="$notification"
                      :link="route('joining-forms.index', ['open' => $jn['id'] ?? null])"
                      :image="company()->logo_url"
                      :title="__('Joining form from :v1', ['v1' => $jn['name'] ?? ''])"
                      :text="!empty($jn['again']) ? __('Corrected and sent again. Please check it.') : __('Filled in and sent. Please check it.')"
                      :time="$notification->created_at"/>
