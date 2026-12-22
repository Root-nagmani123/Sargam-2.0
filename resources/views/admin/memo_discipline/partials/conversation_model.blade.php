{{-- ===================== --}}
{{-- Discipline Conversation Messages --}}
{{-- Mirrors the Memo/Notice chat UI (WhatsApp-style bubbles + AJAX composer). --}}
{{-- ===================== --}}

@php
    use Carbon\Carbon;
    $tz = 'Asia/Kolkata';
    $currentDateKey = null;
    // OT/student sees their own (non-admin) messages on the right.
    $isStudentView = in_array($type, ['OT', 'student'], true);
@endphp

@include('admin.partials.chat_panel_styles')

<div class="chat-wrapper" data-memo-id="{{ $memoId }}" data-type="{{ $type }}">
  <div class="chat-container" id="conversationScroll">

@forelse ($conversations as $msg)
    @php
        // created_date is stored in the app's local timezone (Asia/Kolkata) already —
        // parsing it as UTC and converting again double-shifts it by +5:30.
        $msgTime = Carbon::parse($msg->created_date ?? 'now', $tz);
        $dateKey = $msgTime->toDateString();
        $label = $msgTime->isSameDay(Carbon::now($tz))
            ? 'Today'
            : ($msgTime->isSameDay(Carbon::yesterday($tz)) ? 'Yesterday' : $msgTime->format('D d M, Y'));
        $isAdminMsg = $msg->user_type == 'admin';
        $isOwn = $isStudentView ? !$isAdminMsg : $isAdminMsg;
        $hasAttachment = !empty($msg->doc_upload);
    @endphp

    @if ($currentDateKey !== $dateKey)
        @php $currentDateKey = $dateKey; @endphp
        <div class="date-separator" aria-label="{{ $label }}">
            <span class="date-chip">{{ $label }}</span>
        </div>
    @endif

    <div class="chat-row {{ $isOwn ? 'chat-right' : 'chat-left' }}">
      <div class="chat-bubble" data-message-id="{{ data_get($msg, 'pk', '') }}">
        <div class="chat-head">
          {{-- Admin identity is always shown (name + role), never collapsed to "You" —
               a memo's admin-side conversation can involve multiple distinct admins. --}}
          <span class="chat-user">
            {{ $isAdminMsg ? $msg->display_name . (!empty($msg->role_name) ? ' · ' . $msg->role_name : '') : ($isOwn ? 'You' : $msg->display_name . ' (OT)') }}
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
            <span class="tick tick-single tick-sent" title="Sent"></span>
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
    // Discipline memo status: 2 = Memo Sent (open), 3 = Closed, else not started.
    $currentStatus = $conversations->isNotEmpty()
        ? (int) ($conversations->last()->notice_status ?? 0)
        : (int) ($noticeStatus ?? 0);
@endphp

@if($currentStatus == 2)

    <form id="discipline_conversation"
          method="POST"
          enctype="multipart/form-data"
          action="{{ route('memo.discipline.conversation.store') }}"
          class="chat-composer"
          novalidate
          onsubmit="return false;">

        @csrf

        <input type="hidden" name="memo_discipline_id" value="{{ $memoId }}">
        <input type="hidden" name="type" value="{{ $type }}">
        <input type="hidden" name="role_type" value="{{ $isStudentView ? 's' : 'f' }}">

        <label class="chat-attach-btn" for="discipline_attachment" title="Attach file" aria-label="Attach file"><i class="bi bi-paperclip"></i></label>
        <input id="discipline_attachment" type="file" name="attachment" hidden accept=".jpg,.jpeg,.png,.pdf,.doc,.docx">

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

@elseif($currentStatus == 3)

    <div class="chat-status" role="status">
        <i class="bi bi-lock" aria-hidden="true"></i>
        <span><strong>Memo closed.</strong> This discipline memo has been closed. You cannot reply.</span>
    </div>

@else

    <div class="chat-status" role="status">
        <i class="bi bi-hourglass-split" aria-hidden="true"></i>
        <span><strong>Memo not started.</strong> Conversation is not yet started.</span>
    </div>

@endif

</div>

<script>
    (function() {
        const chatBody = document.getElementById('chatBody');
        const csrfToken = '{{ csrf_token() }}';

        const scrollToBottom = () => {
            const c = document.querySelector('#conversationScroll');
            if (c) c.scrollTop = c.scrollHeight;
        };
        scrollToBottom();

        // jQuery re-executes injected scripts on each load; register document listeners once.
        if (document._disciplineChatListenersRegistered) {
            return;
        }
        document._disciplineChatListenersRegistered = true;

        let isSending = false;

        function getCurrentWrapper() {
            return document.querySelector('#chatBody .chat-wrapper');
        }

        function doSend(wrapper) {
            if (!wrapper || isSending) return;
            const form = wrapper.querySelector('#discipline_conversation');
            if (!form) return;
            const ta = form.querySelector('.chat-input');
            const sendBtn = form.querySelector('.chat-send-btn');
            const fileBtn = form.querySelector('#discipline_attachment');
            if (!ta.value.trim() && !(fileBtn && fileBtn.files && fileBtn.files.length)) return;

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
                if (data && data.success) {
                    const hadAttachment = !!(fileBtn && fileBtn.files && fileBtn.files.length);
                    if (ta) { ta.value = ''; ta.style.height = 'auto'; }
                    if (fileBtn) fileBtn.value = '';
                    const previewArea = wrapper.querySelector('#file-preview-area');
                    if (previewArea) previewArea.innerHTML = '';
                    showSendSuccess(hadAttachment);
                    reloadConversation(true);
                } else {
                    alert((data && data.message) ? data.message : 'Failed to send message.');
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
            const el = document.createElement('div');
            el.className = 'chat-send-toast';
            el.setAttribute('role', 'status');
            el.textContent = hadAttachment ? 'Message and attachment sent.' : 'Message sent.';
            container.style.position = container.style.position || 'relative';
            container.insertBefore(el, container.firstChild);
            setTimeout(() => { if (el.parentNode) el.remove(); }, 2500);
        }

        function reloadConversation(flashNew) {
            const w = getCurrentWrapper();
            if (!w) return;
            const memoId = w.dataset.memoId;
            const type   = w.dataset.type;
            const target = chatBody || document.getElementById('chatBody');
            if (!target || !memoId) return;

            const url = '/memo/discipline/get_conversation_model/'
                + encodeURIComponent(memoId) + '/' + encodeURIComponent(type);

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

        document.addEventListener('submit', function(e) {
            if (!e.target.matches('#discipline_conversation')) return;
            e.preventDefault();
            const wrap = e.target.closest('.chat-wrapper');
            if (wrap) doSend(wrap);
        });
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.chat-send-btn')) return;
            const wrap = e.target.closest('.chat-wrapper');
            if (wrap && wrap.querySelector('#discipline_conversation')) doSend(wrap);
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

        // File preview chip + client-side validation (matches server: 1 MB, jpg/png/pdf/doc/docx)
        const ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'];
        const MAX_SIZE_BYTES = 1 * 1024 * 1024; // 1 MB

        document.addEventListener('change', function(e) {
            if (!e.target.matches('#discipline_attachment')) return;
            const file = e.target.files && e.target.files[0];
            const form = e.target.closest('form');
            const area = form && form.closest('.chat-wrapper') && form.closest('.chat-wrapper').querySelector('#file-preview-area');
            if (!area) return;
            if (!file) { area.innerHTML = ''; return; }

            const ext = (file.name.split('.').pop() || '').toLowerCase();
            if (!ALLOWED_EXT.includes(ext)) {
                area.innerHTML = `<span class="file-preview-chip is-error">
                    <i class="bi bi-exclamation-circle" aria-hidden="true"></i> Only JPG, PNG, PDF, DOC, DOCX allowed.
                    <span class="chip-remove" title="Remove">✕</span>
                </span>`;
                e.target.value = '';
                return;
            }
            if (file.size > MAX_SIZE_BYTES) {
                const sizeMB = (file.size / 1048576).toFixed(1);
                area.innerHTML = `<span class="file-preview-chip is-error">
                    <i class="bi bi-exclamation-circle" aria-hidden="true"></i> File too large (${sizeMB} MB). Max 1 MB.
                    <span class="chip-remove" title="Remove">✕</span>
                </span>`;
                e.target.value = '';
                return;
            }

            const sizeLabel = file.size >= 1048576
                ? (file.size / 1048576).toFixed(1) + ' MB'
                : (file.size / 1024).toFixed(1) + ' KB';
            area.innerHTML = `<span class="file-preview-chip">
                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                <span>${escHtml(file.name)}</span>
                <span class="chip-meta">${ext.toUpperCase()} · ${sizeLabel}</span>
                <span class="chip-remove" title="Remove">✕</span>
            </span>`;
        });

        document.addEventListener('click', function(e) {
            if (!e.target.matches('.chip-remove')) return;
            const form = e.target.closest('form');
            if (!form) return;
            const fi = form.querySelector('#discipline_attachment');
            if (fi) fi.value = '';
            const area = form.closest('.chat-wrapper') ? form.closest('.chat-wrapper').querySelector('#file-preview-area') : null;
            if (area) area.innerHTML = '';
        });

        function escHtml(str) {
            return str.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        }

        // Real-time refresh: this panel previously only updated after the viewer's own
        // send, so messages from the other party (or another admin) never appeared
        // until the offcanvas was closed and reopened.
        let pollTimer = null;

        // Poll-only refresh: swap in just the new messages, never touch the composer.
        // A background poll replacing the whole panel can race the native file-picker
        // dialog — it stays open (blocking the user) for as long as they're browsing
        // folders, but page timers keep running underneath it. If a poll fires before
        // they've picked a file, the composer (and its <input type=file>) gets replaced
        // while the OS dialog is still open; the eventual file selection then fires a
        // change event on a detached input that can no longer bubble up to our
        // document-level listener, so nothing shows and nothing sends. Only ever
        // touching the message list during polling avoids this race entirely.
        function mergeNewMessages() {
            const w = getCurrentWrapper();
            if (!w) return;
            const memoId = w.dataset.memoId;
            const type   = w.dataset.type;
            if (!memoId) return;

            const url = '/memo/discipline/get_conversation_model/'
                + encodeURIComponent(memoId) + '/' + encodeURIComponent(type);

            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
              .then(r => r.text())
              .then(html => {
                  const w2 = getCurrentWrapper();
                  if (!w2 || w2.dataset.memoId !== memoId) return;

                  const scroll = document.getElementById('conversationScroll');
                  if (!scroll) return;
                  const wasAtBottom = scroll.scrollHeight - scroll.scrollTop - scroll.clientHeight < 60;

                  const parsed = new DOMParser().parseFromString(html, 'text/html');
                  const newScroll = parsed.getElementById('conversationScroll');
                  if (!newScroll) return;

                  scroll.innerHTML = newScroll.innerHTML;
                  if (wasAtBottom) scroll.scrollTop = scroll.scrollHeight;
              })
              .catch(() => {});
        }

        function startPolling() {
            stopPolling();
            pollTimer = setInterval(function () {
                if (isSending) return;
                mergeNewMessages();
            }, 4000);
        }

        function stopPolling() {
            if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
        }

        const offcanvasEl = document.getElementById('chatOffcanvas');
        if (offcanvasEl) {
            offcanvasEl.addEventListener('shown.bs.offcanvas', startPolling);
            offcanvasEl.addEventListener('hide.bs.offcanvas', () => { isSending = false; stopPolling(); });
            // The offcanvas is often already open by the time this script runs
            // (opened right after the AJAX call that fetched this partial), so the
            // 'shown.bs.offcanvas' event above may already have fired — catch that case.
            if (offcanvasEl.classList.contains('show')) startPolling();
        }
    })();
</script>
