{{-- ===================== --}}
{{-- Conversation Messages --}}
{{-- ===================== --}}

@php
    use Carbon\Carbon;
    $tz = 'Asia/Kolkata';
    $currentDateKey = null;
    // $type is always notice/memo (forced by the controller); the viewer is $user_type.
    $isStudentView = $user_type == 'student';
    // Treat stored created_date as UTC (OT/DB) and display in India time
@endphp

@include('admin.partials.chat_panel_styles')

<div class="chat-wrapper" data-memo-id="{{ $id }}" data-type="{{ $type }}" data-user-type="{{ $user_type }}">
  <div class="chat-container" id="conversationScroll">

@forelse ($conversations as $msg)
    @php
        $msgTime = Carbon::parse($msg->created_date ?? 'now', 'UTC')->timezone($tz);
        $dateKey = $msgTime->toDateString();
        $label = $msgTime->isSameDay(Carbon::now($tz))
            ? 'Today'
            : ($msgTime->isSameDay(Carbon::yesterday($tz)) ? 'Yesterday' : $msgTime->format('D d M, Y'));
        $isAdminMsg = $msg->user_type == 'admin';
        $isOwn = $isStudentView ? !$isAdminMsg : $isAdminMsg; // same logic as original alignment
        $hasAttachment = !empty($msg->doc_upload);
        $isRead = (isset($msg->is_read) && (int)$msg->is_read === 1) || !empty(data_get($msg, 'seen_at'));
        $delivered = !empty(data_get($msg, 'delivered_at'));
    @endphp

    @if ($currentDateKey !== $dateKey)
        @php $currentDateKey = $dateKey; @endphp
        <div class="date-separator" aria-label="{{ $label }}">
            <span class="date-chip">{{ $label }}</span>
        </div>
    @endif

    <div class="chat-row {{ $isOwn ? 'chat-right' : 'chat-left' }}">
      <div class="chat-bubble" data-message-id="{{ data_get($msg, 'id', data_get($msg, 'pk', '')) }}">
        <div class="chat-head">
          {{-- Admin identity is always shown (name + role), never collapsed to "You" —
               this conversation can involve multiple distinct admins. --}}
          <span class="chat-user">
            {{ $isAdminMsg ? $msg->display_name . (!empty($msg->role_name) ? ' · ' . $msg->role_name : '') : ($isOwn ? 'You' : $msg->display_name) }}
          </span>
          <span class="chat-time">{{ $msgTime->format('d M Y, h:i A') }}</span>
        </div>

        @if ($hasAttachment)
          @php
            $fileName = basename($msg->doc_upload);
            $ext = strtoupper(pathinfo($fileName, PATHINFO_EXTENSION));
            $filePath = storage_path('app/public/' . $msg->doc_upload);
            $rawSize = @filesize($filePath);
            $fileSize = $rawSize !== false
                ? ($rawSize >= 1048576 ? round($rawSize / 1048576, 2) . ' MB' : round($rawSize / 1024, 1) . ' KB')
                : '';
          @endphp
          <a class="chat-file" href="{{ asset('storage/' . $msg->doc_upload) }}" target="_blank" rel="noopener">
            <span class="file-ic"><i class="bi bi-file-earmark-text-fill"></i></span>
            <span class="file-info">
              <span class="file-name">{{ $fileName }}</span>
              <span class="file-sub">{{ $fileSize !== '' ? $fileSize : $ext }}</span>
            </span>
          </a>
        @endif

        @if (trim((string) $msg->student_decip_incharge_msg) !== '')
          <div class="chat-text">{{ $msg->student_decip_incharge_msg }}</div>
        @endif

        @if ($isOwn)
          <div class="chat-receipt">
            @if ($isRead)
                <span class="tick tick-double tick-seen" title="Seen"></span>
            @elseif ($delivered)
                <span class="tick tick-double tick-delivered" title="Delivered"></span>
            @else
                <span class="tick tick-single tick-sent" title="Sent"></span>
            @endif
          </div>
        @endif
      </div>
    </div>

@empty
    <div class="ds-empty-state chat-empty">
        <i class="bi bi-chat-square-text" aria-hidden="true"></i>
        No conversation yet.
    </div>
@endforelse

  </div>

{{-- ===================== --}}
{{-- Reply / Status Section --}}
{{-- ===================== --}}

@php
    // Use the conversation's last status when available; fall back to the direct $noticeStatus
    // from the source record (passed by controller) — handles empty conversation correctly.
    $currentStatus    = $conversations->isNotEmpty()
        ? (int) ($conversations->last()->notice_status ?? 0)
        : (int) ($noticeStatus ?? 0);
    $currentStudentId = $conversations->isNotEmpty()
        ? ($conversations->first()->student_id ?? $studentPk ?? 0)
        : ($studentPk ?? 0);
@endphp

@if($currentStatus == 1)

    <form id="memo_notice_conversation"
          method="POST"
          enctype="multipart/form-data"
          action="{{ route('memo.notice.management.memo_notice_conversation_model') }}"
          class="chat-composer"
          novalidate
          onsubmit="return false;">

        @csrf

        <input type="hidden" name="memo_notice_id" value="{{ $id }}">
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="user_type" value="{{ $user_type }}">

        @if ($user_type == 'student')
            <input type="hidden" name="created_by" value="{{ $currentStudentId }}">
            <input type="hidden" name="role_type" value="s">
        @else
            <input type="hidden" name="created_by" value="{{ auth()->user()->pk }}">
            <input type="hidden" name="role_type" value="f">
        @endif

        <label class="chat-attach-btn" for="memo_notice_attachment" title="Attach file" aria-label="Attach file"><i class="bi bi-paperclip"></i></label>
        <input id="memo_notice_attachment" type="file" name="document" hidden>

        <textarea name="student_decip_incharge_msg"
                  class="chat-input"
                  rows="1"
                  placeholder="Type your message..."
                  required></textarea>

        <button type="button" class="chat-send-btn" aria-label="Send">
            <span class="visually-hidden">Send</span><i class="bi bi-send-fill"></i>
        </button>
    </form>
    <div id="file-preview-area" class="chat-file-preview"></div>

@elseif($currentStatus == 2)

    <div class="chat-status" role="status">
        <i class="bi bi-lock" aria-hidden="true"></i>
        <span><strong>{{ $type == 'memo' ? 'Memo' : 'Notice' }} closed.</strong>
        This {{ $type == 'memo' ? 'memo' : 'notice' }} has been closed. You cannot reply.</span>
    </div>

@else

    <div class="chat-status" role="status">
        <i class="bi bi-hourglass-split" aria-hidden="true"></i>
        <span><strong>{{ $type == 'memo' ? 'Memo' : 'Notice' }} not started.</strong>
        Conversation is not yet started.</span>
    </div>

@endif

</div>

<script>
    (function() {
        const root = document.currentScript ? document.currentScript.closest('.chat-wrapper') : null
                     || document.querySelector('.chat-wrapper');

        const chatBody = document.getElementById('chatBody');
        const csrfToken = '{{ csrf_token() }}';

        const scrollToBottom = () => {
            const c = document.querySelector('#conversationScroll');
            if (c) c.scrollTop = c.scrollHeight;
        };
        scrollToBottom();

        // ─── Prevent duplicate listener registration ───────────────────
        // jQuery re-executes scripts on each $.ajax load; guard against it
        if (document._memoNoticeListenersRegistered) {
            return; // listeners already on document, just scrolled above
        }
        document._memoNoticeListenersRegistered = true;

        // ─── Send lock ─────────────────────────────────────────────────
        let isSending = false;

        // ─── Helpers ───────────────────────────────────────────────────
        function getCurrentWrapper() {
            return document.querySelector('#chatBody .chat-wrapper');
        }

        function doSend(wrapper) {
            if (!wrapper || isSending) return;
            const form = wrapper.querySelector('#memo_notice_conversation');
            if (!form) return;
            const ta = form.querySelector('.chat-input');
            const sendBtn = form.querySelector('.chat-send-btn');
            const fileBtn = form.querySelector('#memo_notice_attachment');
            if (!ta.value.trim() && !(fileBtn && fileBtn.files && fileBtn.files.length)) return;

            // Block send if file input was cleared due to validation error
            if (fileBtn && fileBtn.files && fileBtn.files.length === 0 && !ta.value.trim()) return;

            isSending = true;
            if (sendBtn) sendBtn.disabled = true;

            const fd = new FormData(form);
            fetch(form.action, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken },
                body: fd
            }).then(r => {
                const ct = r.headers.get('content-type') || '';
                if (ct.includes('application/json')) return r.json();
                return r.text().then(t => ({ success: false, message: t || 'Request failed.' }));
            }).then(data => {
                const ok = data && data.success;
                if (ok) {
                    const hadAttachment = !!(fileBtn && fileBtn.files && fileBtn.files.length);
                    if (ta) { ta.value = ''; ta.style.height = 'auto'; }
                    if (fileBtn) fileBtn.value = '';
                    // Clear file preview chip
                    const previewArea = wrapper.querySelector('#file-preview-area');
                    if (previewArea) previewArea.innerHTML = '';
                    showSendSuccess(hadAttachment);
                    reloadConversation(true);
                } else {
                    const msg = (data && data.message) ? data.message : 'Failed to send message.';
                    alert(msg);
                }
            }).catch(() => {
                alert('Failed to send message.');
            }).finally(() => {
                isSending = false;
                if (sendBtn) sendBtn.disabled = false;
            });
        }

        function showSendSuccess(hadAttachment) {
            const container = chatBody || document.getElementById('chatBody');
            if (!container) return;
            const msg = hadAttachment ? 'Message and attachment sent.' : 'Message sent.';
            const el = document.createElement('div');
            el.className = 'chat-send-toast';
            el.setAttribute('role', 'status');
            el.textContent = msg;
            container.style.position = container.style.position || 'relative';
            container.insertBefore(el, container.firstChild);
            setTimeout(() => { if (el.parentNode) el.remove(); }, 2500);
        }

        function reloadConversation(flashNew) {
            // Always read current memoId/type/userType from live DOM, not stale closure
            const w = getCurrentWrapper();
            if (!w) return;
            const memoId   = w.dataset.memoId;
            const type     = w.dataset.type;
            const userType = w.dataset.userType;
            const target   = chatBody || document.getElementById('chatBody');
            if (!target || !memoId) return;

            const url = '/admin/memo-notice-management/get_conversation_model/'
                + encodeURIComponent(memoId) + '/' + encodeURIComponent(type) + '/' + encodeURIComponent(userType);

            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
              .then(r => r.text())
              .then(html => {
                  target.innerHTML = html;
                  if (flashNew) {
                      const last = target.querySelector('.chat-bubble:last-child');
                      if (last) last.classList.add('flash-new');
                  }
                  scrollToBottom();
              })
              .catch(() => {});
        }

        // ─── Event delegation (registered once) ───────────────────────
        document.addEventListener('submit', function(e) {
            if (!e.target.matches('#memo_notice_conversation')) return;
            e.preventDefault();
            const wrap = e.target.closest('.chat-wrapper');
            if (wrap) doSend(wrap);
        });
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.chat-send-btn')) return;
            const wrap = e.target.closest('.chat-wrapper');
            if (wrap && wrap.querySelector('#memo_notice_conversation')) doSend(wrap);
        });
        document.addEventListener('keydown', function(e) {
            if (e.key !== 'Enter' || e.shiftKey || !e.target.matches('.chat-input')) return;
            const wrap = e.target.closest('.chat-wrapper');
            if (wrap) { e.preventDefault(); doSend(wrap); }
        });
        document.addEventListener('input', function(e) {
            if (!e.target.matches('.chat-input')) return;
            const ta = e.target;
            ta.style.height = 'auto';
            ta.style.height = Math.min(ta.scrollHeight, 120) + 'px';
        });

        // ─── File preview chip + client-side validation ───────────────
        const ALLOWED_TYPES = ['image/jpeg','image/png','application/pdf'];
        const MAX_SIZE_BYTES = 2 * 1024 * 1024; // 2 MB

        document.addEventListener('change', function(e) {
            if (!e.target.matches('#memo_notice_attachment')) return;
            const file = e.target.files && e.target.files[0];
            const form = e.target.closest('form');
            const area = form && form.closest('.chat-wrapper') && form.closest('.chat-wrapper').querySelector('#file-preview-area');
            if (!area) return;
            if (!file) { area.innerHTML = ''; return; }

            // Validate type
            if (!ALLOWED_TYPES.includes(file.type)) {
                area.innerHTML = `<span class="file-preview-chip is-error">
                    <i class="bi bi-exclamation-circle" aria-hidden="true"></i> Only JPG, PNG, PDF allowed.
                    <span class="chip-remove" title="Remove">✕</span>
                </span>`;
                e.target.value = '';
                return;
            }
            // Validate size
            if (file.size > MAX_SIZE_BYTES) {
                const sizeMB = (file.size / 1048576).toFixed(1);
                area.innerHTML = `<span class="file-preview-chip is-error">
                    <i class="bi bi-exclamation-circle" aria-hidden="true"></i> File too large (${sizeMB} MB). Max 2 MB.
                    <span class="chip-remove" title="Remove">✕</span>
                </span>`;
                e.target.value = '';
                return;
            }

            const ext = file.name.split('.').pop().toUpperCase();
            const sizeLabel = file.size >= 1048576
                ? (file.size / 1048576).toFixed(1) + ' MB'
                : (file.size / 1024).toFixed(1) + ' KB';
            area.innerHTML = `<span class="file-preview-chip">
                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                <span>${escHtml(file.name)}</span>
                <span class="chip-meta">${ext} · ${sizeLabel}</span>
                <span class="chip-remove" title="Remove">✕</span>
            </span>`;
        });

        document.addEventListener('click', function(e) {
            if (!e.target.matches('.chip-remove')) return;
            const form = e.target.closest('form');
            if (!form) return;
            const fi = form.querySelector('#memo_notice_attachment');
            if (fi) fi.value = '';
            const area = form.closest('.chat-wrapper') ? form.closest('.chat-wrapper').querySelector('#file-preview-area') : null;
            if (area) area.innerHTML = '';
        });

        function escHtml(str) {
            return str.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        }

        // Clear send lock when offcanvas closes (safety reset)
        const offcanvasEl = document.getElementById('chatOffcanvas');
        if (offcanvasEl) {
            offcanvasEl.addEventListener('hide.bs.offcanvas', () => { isSending = false; });
        }

    })();
</script>
