{{-- Feature F (F-03, Figma J1): Request to Join. Filled from the button's data attributes. --}}
<div class="modal fade sa-page" id="saJoinModal" tabindex="-1" aria-labelledby="saJoinTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content" id="saJoinForm">
            @csrf
            <input type="hidden" name="from" value="{{ $from }}">
            <div class="modal-header">
                <h2 class="modal-title h5" id="saJoinTitle">Request to Join</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex gap-3 p-2 rounded mb-3" style="background: var(--bs-tertiary-bg)">
                    <span class="sa-cover" id="saJoinCover" style="width:84px;height:62px;border-radius:.4rem;flex:none"><i class="bi sa-icon" id="saJoinIcon" style="font-size:1.6rem" aria-hidden="true"></i></span>
                    <div class="small">
                        <div class="fw-bold" id="saJoinName"></div>
                        <div class="sa-sub" id="saJoinMeta"></div>
                        <div class="sa-sub" id="saJoinSpots"></div>
                    </div>
                </div>
                <label for="saJoinMessage" class="form-label small">Message to the organiser (optional)</label>
                <textarea id="saJoinMessage" name="message" class="form-control mb-1" rows="3" maxlength="{{ \App\Services\ClubSociety\SocietyActivityJoinService::MESSAGE_MAX }}"></textarea>
                <div class="sa-sub text-end mb-3"><span id="saJoinLen">0</span>/{{ \App\Services\ClubSociety\SocietyActivityJoinService::MESSAGE_MAX }}</div>
                <div class="sa-info small">
                    <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                    <div><span id="saJoinWho"></span> (organiser) will approve or decline your request. You can cancel it any time before it’s approved.<span id="saJoinClose"></span></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Send Request</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const modal = document.getElementById('saJoinModal');
    if (! modal) return;
    const msg = document.getElementById('saJoinMessage');
    const len = document.getElementById('saJoinLen');
    msg.addEventListener('input', () => { len.textContent = msg.value.length; });
    modal.addEventListener('show.bs.modal', (e) => {
        const b = e.relatedTarget;
        if (! b) return;
        document.getElementById('saJoinForm').action = b.dataset.action;
        document.getElementById('saJoinName').textContent = b.dataset.title;
        document.getElementById('saJoinMeta').textContent = b.dataset.meta;
        document.getElementById('saJoinSpots').textContent = b.dataset.spots;
        document.getElementById('saJoinWho').textContent = b.dataset.who;
        document.getElementById('saJoinClose').textContent = b.dataset.close ? ' Join requests close on ' + b.dataset.close + '.' : '';
        document.getElementById('saJoinCover').className = 'sa-cover ' + b.dataset.cover;
        document.getElementById('saJoinIcon').className = 'bi sa-icon ' + b.dataset.icon;
        msg.value = ''; len.textContent = '0';
    });
})();
</script>
@endpush
