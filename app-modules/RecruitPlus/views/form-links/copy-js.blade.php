{{-- Copy link buttons: [data-copy-link] --}}
<script>
    window.recruitCopyLink = function (button) {
        var link = button.getAttribute('data-copy-link');
        var done = function () { Swal.fire({ icon: 'success', text: @js(__('Link copied.')), toast: true, position: 'top-end', timer: 2500, showConfirmButton: false }); };
        var byHand = function () {
            // Without https the browser gives no clipboard: the old way
            var t = document.createElement('textarea'), ok = false;
            t.value = link; t.style.position = 'fixed'; t.style.opacity = '0';
            button.parentNode.appendChild(t); t.select();
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            t.remove();
            if (ok) { done(); } else { window.prompt(@js(__('Copy link')), link); }
        };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(link).then(done, byHand); } else { byHand(); }
    };
</script>
