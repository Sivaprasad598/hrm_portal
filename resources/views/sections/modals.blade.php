<!-- also the modal itself -->
<div id="myModalDefault" class="modal fade" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog d-flex justify-content-center align-items-center">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modelHeading">{{ __('Modal title') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span
                        aria-hidden="true">×</span></button>
            </div>
            <div class="modal-body">
                <div class="brand-loader-box"><span class="brand-a" role="status" aria-label="{{ __('app.loading') }}"></span></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel rounded mr-3" data-dismiss="modal">{{ __('Close') }}</button>
                <button type="button" class="btn-primary rounded">{{ __('Save changes') }}</button>
            </div>
        </div>
    </div>
</div>

<!-- also the modal itself -->
<div id="myModal" class="modal fade" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog d-flex justify-content-center align-items-center modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modelHeading">{{ __('Modal title') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span
                        aria-hidden="true">×</span></button>
            </div>
            <div class="modal-body">
                <div class="brand-loader-box"><span class="brand-a" role="status" aria-label="{{ __('app.loading') }}"></span></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel rounded mr-3" data-dismiss="modal">{{ __('Close') }}</button>
                <button type="button" class="btn-primary rounded">{{ __('Save changes') }}</button>
            </div>
        </div>
    </div>
</div>

<!-- also the modal itself -->
<div id="myModalXl" class="modal fade overflow-auto" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog d-flex justify-content-center align-items-center modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modelHeading">{{ __('Modal title') }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span
                        aria-hidden="true">×</span></button>
            </div>
            <div class="modal-body bg-grey">
                <div class="brand-loader-box"><span class="brand-a" role="status" aria-label="{{ __('app.loading') }}"></span></div>
            </div>

        </div>
    </div>
</div>

<x-right-modal />
