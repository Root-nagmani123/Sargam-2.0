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

<style>
    /* Panel shell (offcanvas body, #chatBody) lives in notice-memo-discipline.css under #chatOffcanvas.disc-chat. */
    .disc-chat .chat-wrapper{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;height:100%;overflow:hidden}
    .disc-chat .chat-container{flex:1 1 auto;min-height:0;overflow-y:auto;padding:var(--ds-space-3);background:var(--ds-canvas)}
    .disc-chat .chat-container::-webkit-scrollbar{width:6px}
    .disc-chat .chat-container::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:3px}

    /* Date divider: hairline rule with the day in the middle */
    .disc-chat .date-separator{display:flex;align-items:center;gap:var(--ds-space-2);margin:var(--ds-space-3) 0}
    .disc-chat .date-separator::before,.disc-chat .date-separator::after{content:"";flex:1;border-top:1px solid var(--ds-line)}
    .disc-chat .date-chip{font-size:.75rem;font-weight:600;color:var(--ds-ink-muted);white-space:nowrap}

    /* Messages */
    .disc-chat .chat-row{display:flex;margin-bottom:var(--ds-space-3)}
    .disc-chat .chat-left{justify-content:flex-start}
    .disc-chat .chat-right{justify-content:flex-end}
    .disc-chat .chat-bubble{position:relative;max-width:80%;padding:var(--ds-space-2) .75rem;border:1px solid var(--ds-line);border-radius:var(--ds-radius-2);background:var(--ds-surface);color:var(--ds-ink);box-shadow:var(--ds-shadow-sm)}
    .disc-chat .chat-left .chat-bubble{border-top-left-radius:2px}
    .disc-chat .chat-right .chat-bubble{border-color:var(--ds-primary);border-top-right-radius:2px;background:var(--ds-primary);color:#fff}

    .disc-chat .chat-head{display:flex;justify-content:space-between;align-items:baseline;gap:var(--ds-space-3);margin-bottom:var(--ds-space-1);font-size:.75rem;line-height:1.3}
    .disc-chat .chat-user{font-weight:600;color:var(--ds-primary)}
    .disc-chat .chat-right .chat-user{color:#fff}
    .disc-chat .chat-time{white-space:nowrap;font-size:.6875rem;color:var(--ds-ink-muted)}
    .disc-chat .chat-right .chat-time{color:rgba(255,255,255,.75)}
    .disc-chat .chat-text{margin:0;font-size:.875rem;line-height:1.5;color:inherit;white-space:pre-wrap;overflow-wrap:anywhere}

    /* Read receipt on own messages */
    .disc-chat .chat-receipt{display:flex;justify-content:flex-end;margin-top:var(--ds-space-1);font-size:.75rem;line-height:1;color:rgba(255,255,255,.75)}
    .disc-chat .tick-single::after{content:'✓'}
    .disc-chat .tick-double::after{content:'✓✓';letter-spacing:-2px}

    /* Attachment card */
    .disc-chat .chat-file{display:flex;align-items:center;gap:var(--ds-space-2);max-width:240px;margin-bottom:var(--ds-space-2);padding:var(--ds-space-2);border:1px solid var(--ds-line);border-radius:var(--ds-radius-1);background:var(--ds-surface-2);text-decoration:none}
    .disc-chat .chat-right .chat-file{border-color:transparent;background:var(--ds-surface)}
    .disc-chat .chat-file:hover{border-color:var(--ds-primary)}
    .disc-chat .chat-file .file-ic{display:flex;align-items:center;justify-content:center;flex-shrink:0;width:32px;height:32px;border-radius:var(--ds-radius-1);background:rgba(var(--bs-primary-rgb,0,67,132),.08);color:var(--ds-primary);font-size:1rem}
    .disc-chat .chat-file .file-info{display:flex;flex-direction:column;min-width:0;line-height:1.3}
    .disc-chat .chat-file .file-name{max-width:170px;overflow:hidden;font-size:.8125rem;font-weight:600;color:var(--ds-ink);white-space:nowrap;text-overflow:ellipsis}
    .disc-chat .chat-file .file-sub{font-size:.6875rem;color:var(--ds-ink-muted)}

    .disc-chat .chat-empty{margin:var(--ds-space-4) 0;background:var(--ds-surface)}
    .disc-chat .chat-empty .bi{display:block;margin-bottom:var(--ds-space-2);font-size:1.75rem;color:var(--ds-primary)}

    .disc-chat .flash-new{animation:discChatFlash .9s ease}
    @keyframes discChatFlash{from{box-shadow:0 0 0 .2rem rgba(var(--bs-primary-rgb,0,67,132),.35)}to{}}

    /* Composer */
    .disc-chat .chat-composer{display:flex;align-items:flex-end;gap:var(--ds-space-2);padding:.75rem var(--ds-space-3);border-top:1px solid var(--ds-line);background:var(--ds-surface)}
    .disc-chat .chat-attach-btn,.disc-chat .chat-send-btn{display:flex;align-items:center;justify-content:center;flex-shrink:0;width:var(--ds-control-h);height:var(--ds-control-h);margin:0;padding:0;border-radius:var(--ds-radius-1);font-size:1.1rem;transition:background-color .15s ease,border-color .15s ease}
    .disc-chat .chat-attach-btn{border:1px solid var(--ds-line);background:var(--ds-surface);color:var(--ds-ink-muted);cursor:pointer}
    .disc-chat .chat-attach-btn:hover{border-color:var(--ds-primary);color:var(--ds-primary)}
    .disc-chat .chat-input{flex:1;min-height:var(--ds-control-h);max-height:120px;padding:.5rem .75rem;border:1px solid var(--ds-line);border-radius:var(--ds-radius-1);background:var(--ds-surface);color:var(--ds-ink);font-size:.875rem;line-height:1.5;resize:none}
    .disc-chat .chat-input::placeholder{color:var(--ds-ink-muted)}
    .disc-chat .chat-input:focus{outline:none;border-color:var(--ds-primary);box-shadow:var(--ds-focus-ring)}
    .disc-chat .chat-send-btn{border:1px solid var(--ds-primary);background:var(--ds-primary);color:#fff}
    .disc-chat .chat-send-btn:hover{filter:brightness(.9)}
    .disc-chat .chat-send-btn[disabled]{opacity:.6;cursor:not-allowed}
    .disc-chat .chat-attach-btn:focus-visible,.disc-chat .chat-send-btn:focus-visible{outline:none;box-shadow:var(--ds-focus-ring)}

    .disc-chat .chat-file-preview{padding:0 var(--ds-space-3);background:var(--ds-surface)}
    .disc-chat .chat-file-preview:not(:empty){padding-bottom:var(--ds-space-2)}
    .disc-chat .file-preview-chip{display:inline-flex;align-items:center;gap:var(--ds-space-2);padding:var(--ds-space-1) var(--ds-space-2);border:1px solid var(--ds-line);border-radius:var(--ds-radius-1);background:var(--ds-surface-2);color:var(--ds-ink);font-size:.75rem}
    .disc-chat .file-preview-chip.is-error{border-color:rgba(var(--ds-secondary-rgb),.35);background:rgba(var(--ds-secondary-rgb),.06);color:var(--ds-secondary)}
    .disc-chat .file-preview-chip .chip-meta{color:var(--ds-ink-muted)}
    .disc-chat .file-preview-chip .chip-remove{cursor:pointer;line-height:1;color:var(--ds-ink-muted)}
    .disc-chat .file-preview-chip .chip-remove:hover{color:var(--ds-secondary)}

    /* Closed / not-started footer, in place of the composer */
    .disc-chat .chat-status{display:flex;align-items:center;gap:var(--ds-space-2);padding:.75rem var(--ds-space-3);border-top:1px solid var(--ds-line);background:var(--ds-surface-2);color:var(--ds-ink-muted);font-size:.8125rem}
    .disc-chat .chat-status .bi{font-size:1rem}
    .disc-chat .chat-status strong{color:var(--ds-ink);font-weight:600}

    .disc-chat .chat-send-toast{position:absolute;top:0;left:0;right:0;z-index:10;margin:var(--ds-space-2);padding:var(--ds-space-2) .75rem;border-radius:var(--ds-radius-2);background:var(--ds-primary);color:#fff;font-size:.8125rem;font-weight:500;text-align:center;box-shadow:var(--ds-shadow);animation:chatToastIn .25s ease}
    @keyframes chatToastIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
    @media (max-width:575.98px){.disc-chat .chat-bubble{max-width:88%}.disc-chat .chat-container{padding:.75rem}}
</style>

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
