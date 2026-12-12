<div class="row">
    <div class="col-sm-12">
        <x-form id="save-lead-data-form" method="PUT">
            <div class="add-client bg-white rounded">
                <h4 class="mb-0 p-20 f-21 font-weight-normal  border-bottom-grey">
                    @lang('app.menu.editdesignation')</h4>
                    <div class="row p-20">
                        <div class="col-md-6">
                            <x-forms.text fieldId="designation_name" :fieldLabel="__('app.name')" fieldName="designation_name"
                            :fieldValue="$designation->name"
                                fieldRequired="true" :fieldPlaceholder="__('placeholders.designation')">
                            </x-forms.text>
                        </div>
                        {{-- No parent designation: designations are a flat list --}}
                    <div class="col-md-6">
                        <x-forms.label class="mt-3" fieldId="role_label" fieldLabel="Access role" fieldName="role_label"
                                       popover="Given to every employee with this designation, on top of the base Employee role. Empty = Employee only.">
                        </x-forms.label>
                        <x-forms.input-group>
                            <select class="form-control select-picker" name="role_id" id="role_id" data-size="5">
                                <option value="">{{ __('Employee only') }}</option>
                                @foreach (\App\Models\Role::whereNotIn('name', ['admin', 'employee', 'client'])->orderBy('display_name')->get() as $accessRole)
                                    <option value="{{ $accessRole->id }}" @selected((int) ($designation->role_id ?? 0) === $accessRole->id)>{{ $accessRole->display_name }}</option>
                                @endforeach
                            </select>
                        </x-forms.input-group>
                    </div>
                    </div>

                <x-form-actions>
                    <x-forms.button-primary id="save-leave-form" class="mr-3" icon="check">@lang('app.save')
                    </x-forms.button-primary>
                    <x-forms.button-cancel :link="route('designations.index')" class="border-0">@lang('app.cancel')
                    </x-forms.button-cancel>
                </x-form-actions>

            </div>
        </x-form>

    </div>
</div>


<script>
    $(document).ready(function() {

        $('#save-leave-form').click(function() {

            const url = "{{ route('designations.update', $designation->id) }}";

            $.easyAjax({
                url: url,
                container: '#save-lead-data-form',
                type: "POST",
                disableButton: true,
                blockUI: true,
                buttonSelector: "#save-leave-form",
                data: $('#save-lead-data-form').serialize(),
                success: function(response) {
                    window.location.href = response.redirectUrl;
                }
            });
        });

        init(RIGHT_MODAL);
    });
</script>
