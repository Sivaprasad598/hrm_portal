{{-- "Yes, send the email" under a link: emails it and shows how that went in the same place --}}
<script>
    window.joiningEmail = function (button, box) {
        $.easyAjax({ url: button.dataset.jfEmail, container: box, type: 'POST', blockUI: true, disableButton: true, data: { _token: '{{ csrf_token() }}' },
            success: function (r) { if (r.status === 'success') { $(box).html(r.html); } } });
    };
</script>
