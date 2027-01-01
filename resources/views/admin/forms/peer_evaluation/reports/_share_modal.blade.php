{{-- "Share report with …?" and the calls behind every sharing switch, used by the
     Evaluation Reports grid and the single report. --}}
<div class="modal fade" id="peShareModal" tabindex="-1" aria-labelledby="peShareTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content pe-modal border-0 shadow">
            <div class="modal-header pe-modal-header">
                <h5 class="modal-title" id="peShareTitle"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pe-modal-body">
                <p class="mb-3" id="peShareText"></p>
                <ul class="pe-share-box ps-4 mb-3" id="peShareList"></ul>
                <div class="pe-share-warn mb-2" id="peShareWarn">You can turn this off at any time. OTs are notified on their dashboard when results are shared.</div>
            </div>
            <div class="modal-footer pe-modal-footer">
                <button type="button" class="btn pe-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn pe-btn-submit" id="peShareOk"></button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
window.PeerShare = (function ($) {
    'use strict';

    var $modal = $('#peShareModal');
    var pending = null;

    function save(url, data) {
        return $.ajax({
            url: url, type: 'POST', dataType: 'json', data: data,
            headers: { 'X-CSRF-TOKEN': @json(csrf_token()) }
        }).done(function (res) {
            if (window.Swal) { window.Swal.fire({ icon: 'success', title: res.message }); }
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not save. Please try again.';
            if (window.Swal) { window.Swal.fire({ icon: 'error', title: 'Error', text: msg }); } else { window.alert(msg); }
        });
    }

    // opts: title, text, list, button, notify, onOk() -> promise, onCancel()
    function confirmShare(opts) {
        pending = opts;
        $('#peShareTitle').text(opts.title);
        $('#peShareText').text(opts.text);
        $('#peShareOk').text(opts.button).prop('disabled', false);
        $('#peShareWarn').toggleClass('d-none', !opts.notify);
        $('#peShareList').toggleClass('d-none', !(opts.list || []).length)
            .empty().append($.map(opts.list || [], function (line) { return $('<li>').text(line).get(0); }));
        bootstrap.Modal.getOrCreateInstance($modal.get(0)).show();
    }

    $('#peShareOk').on('click', function () {
        var opts = pending;
        if (!opts) { return; }
        $(this).prop('disabled', true);
        opts.onOk()
            .done(function () { pending = null; })
            .always(function () { bootstrap.Modal.getOrCreateInstance($modal.get(0)).hide(); });
    });

    // Closed any way but a successful save: put the switch back.
    $modal.on('hidden.bs.modal', function () {
        if (pending) { pending.onCancel(); pending = null; }
    });

    // One OT's switch. Sharing asks first; hiding does not.
    function toggle(share, box, done) {
        var on = box.checked;
        var request = function () { return save(share.url, { is_shared: on ? 1 : 0 }).done(done); };

        if (!on) {
            request().fail(function () { box.checked = true; });
            return;
        }

        confirmShare({
            title: 'Share report with ' + share.name + '?',
            text: share.evaluators
                ? share.name + ' will see the ratings their ' + share.evaluators + (share.evaluators === 1 ? ' peer' : ' peers')
                    + ' gave them, the parameter-wise average and their overall peer score'
                    + (share.overall === null ? '.' : ' (' + share.overall + ').')
                : 'No one has rated ' + share.name + ' yet. They will see ratings as peers submit them.',
            list: [
                'Evaluator names: ' + (share.names ? 'Shown' : 'Hidden (shown as Peer 1, Peer 2…)'),
                'Overall remarks: ' + (share.remarks ? 'Shown' : 'Hidden'),
                'Reflection answers: ' + (share.reflections ? 'Shown' : 'Hidden')
            ],
            button: 'Share with OT',
            notify: true,
            onOk: request,
            onCancel: function () { box.checked = false; }
        });
    }

    return { save: save, confirm: confirmShare, toggle: toggle };
})(jQuery);
</script>
@endpush
