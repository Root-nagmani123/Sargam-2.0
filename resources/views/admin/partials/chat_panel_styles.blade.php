{{-- Chat panel styles shared by the Notice/Memo and Discipline Memo conversation partials,
     built on the --ds-* tokens (docs/design.md). Injected with each AJAX load of the partial. --}}
<style>
    /* Panel shell: flush the thread to the offcanvas edges */
    #chatOffcanvas .offcanvas-body{padding:0;overflow:hidden;background:var(--ds-surface)}
    #chatBody{height:auto;min-height:0;padding:0;border:0;border-radius:0;background:var(--ds-canvas);box-shadow:none;overflow:hidden;display:flex;flex-direction:column}

    .chat-wrapper{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;height:100%;overflow:hidden}
    .chat-wrapper .chat-container{flex:1 1 auto;min-height:0;overflow-y:auto;padding:var(--ds-space-3);background:var(--ds-canvas)}
    .chat-wrapper .chat-container::-webkit-scrollbar{width:6px}
    .chat-wrapper .chat-container::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:3px}

    /* Date divider: hairline rule with the day in the middle */
    .chat-wrapper .date-separator{display:flex;align-items:center;gap:var(--ds-space-2);margin:var(--ds-space-3) 0}
    .chat-wrapper .date-separator::before,.chat-wrapper .date-separator::after{content:"";flex:1;border-top:1px solid var(--ds-line)}
    .chat-wrapper .date-chip{font-size:.75rem;font-weight:600;color:var(--ds-ink-muted);white-space:nowrap}

    /* Messages */
    .chat-wrapper .chat-row{display:flex;margin-bottom:var(--ds-space-3)}
    .chat-wrapper .chat-left{justify-content:flex-start}
    .chat-wrapper .chat-right{justify-content:flex-end}
    .chat-wrapper .chat-bubble{position:relative;max-width:80%;padding:var(--ds-space-2) .75rem;border:1px solid var(--ds-line);border-radius:var(--ds-radius-2);background:var(--ds-surface);color:var(--ds-ink);box-shadow:var(--ds-shadow-sm)}
    .chat-wrapper .chat-left .chat-bubble{border-top-left-radius:2px}
    .chat-wrapper .chat-right .chat-bubble{border-color:var(--ds-primary);border-top-right-radius:2px;background:var(--ds-primary);color:#fff}

    .chat-wrapper .chat-head{display:flex;justify-content:space-between;align-items:baseline;gap:var(--ds-space-3);margin-bottom:var(--ds-space-1);font-size:.75rem;line-height:1.3}
    .chat-wrapper .chat-user{font-weight:600;color:var(--ds-primary)}
    .chat-wrapper .chat-right .chat-user{color:#fff}
    .chat-wrapper .chat-time{white-space:nowrap;font-size:.6875rem;color:var(--ds-ink-muted)}
    .chat-wrapper .chat-right .chat-time{color:rgba(255,255,255,.75)}
    .chat-wrapper .chat-text{margin:0;font-size:.875rem;line-height:1.5;color:inherit;white-space:pre-wrap;overflow-wrap:anywhere}

    /* Read receipt on own messages */
    .chat-wrapper .chat-receipt{display:flex;justify-content:flex-end;margin-top:var(--ds-space-1);font-size:.75rem;line-height:1;color:rgba(255,255,255,.75)}
    .chat-wrapper .tick-single::after{content:'✓'}
    .chat-wrapper .tick-double::after{content:'✓✓';letter-spacing:-2px}
    .chat-wrapper .tick-seen{color:#8ff0a4}

    /* Attachment card */
    .chat-wrapper .chat-file{display:flex;align-items:center;gap:var(--ds-space-2);max-width:240px;margin-bottom:var(--ds-space-2);padding:var(--ds-space-2);border:1px solid var(--ds-line);border-radius:var(--ds-radius-1);background:var(--ds-surface-2);text-decoration:none}
    .chat-wrapper .chat-right .chat-file{border-color:transparent;background:var(--ds-surface)}
    .chat-wrapper .chat-file:hover{border-color:var(--ds-primary)}
    .chat-wrapper .chat-file .file-ic{display:flex;align-items:center;justify-content:center;flex-shrink:0;width:32px;height:32px;border-radius:var(--ds-radius-1);background:rgba(var(--bs-primary-rgb,0,67,132),.08);color:var(--ds-primary);font-size:1rem}
    .chat-wrapper .chat-file .file-info{display:flex;flex-direction:column;min-width:0;line-height:1.3}
    .chat-wrapper .chat-file .file-name{max-width:170px;overflow:hidden;font-size:.8125rem;font-weight:600;color:var(--ds-ink);white-space:nowrap;text-overflow:ellipsis}
    .chat-wrapper .chat-file .file-sub{font-size:.6875rem;color:var(--ds-ink-muted)}

    .chat-wrapper .chat-empty{margin:var(--ds-space-4) 0;background:var(--ds-surface)}
    .chat-wrapper .chat-empty .bi{display:block;margin-bottom:var(--ds-space-2);font-size:1.75rem;color:var(--ds-primary)}

    .chat-wrapper .flash-new{animation:chatFlashNew .9s ease}
    @keyframes chatFlashNew{from{box-shadow:0 0 0 .2rem rgba(var(--bs-primary-rgb,0,67,132),.35)}to{}}

    /* Composer */
    .chat-wrapper .chat-composer{display:flex;align-items:flex-end;gap:var(--ds-space-2);padding:.75rem var(--ds-space-3);border-top:1px solid var(--ds-line);background:var(--ds-surface)}
    .chat-wrapper .chat-attach-btn,.chat-wrapper .chat-send-btn{display:flex;align-items:center;justify-content:center;flex-shrink:0;width:var(--ds-control-h);height:var(--ds-control-h);margin:0;padding:0;border-radius:var(--ds-radius-1);font-size:1.1rem;transition:background-color .15s ease,border-color .15s ease}
    .chat-wrapper .chat-attach-btn{border:1px solid var(--ds-line);background:var(--ds-surface);color:var(--ds-ink-muted);cursor:pointer}
    .chat-wrapper .chat-attach-btn:hover{border-color:var(--ds-primary);color:var(--ds-primary)}
    .chat-wrapper .chat-input{flex:1;min-height:var(--ds-control-h);max-height:120px;padding:.5rem .75rem;border:1px solid var(--ds-line);border-radius:var(--ds-radius-1);background:var(--ds-surface);color:var(--ds-ink);font-size:.875rem;line-height:1.5;resize:none}
    .chat-wrapper .chat-input::placeholder{color:var(--ds-ink-muted)}
    .chat-wrapper .chat-input:focus{outline:none;border-color:var(--ds-primary);box-shadow:var(--ds-focus-ring)}
    .chat-wrapper .chat-send-btn{border:1px solid var(--ds-primary);background:var(--ds-primary);color:#fff}
    .chat-wrapper .chat-send-btn:hover{filter:brightness(.9)}
    .chat-wrapper .chat-send-btn[disabled]{opacity:.6;cursor:not-allowed}
    .chat-wrapper .chat-attach-btn:focus-visible,.chat-wrapper .chat-send-btn:focus-visible{outline:none;box-shadow:var(--ds-focus-ring)}

    .chat-wrapper .chat-file-preview{padding:0 var(--ds-space-3);background:var(--ds-surface)}
    .chat-wrapper .chat-file-preview:not(:empty){padding-bottom:var(--ds-space-2)}
    .chat-wrapper .file-preview-chip{display:inline-flex;align-items:center;gap:var(--ds-space-2);padding:var(--ds-space-1) var(--ds-space-2);border:1px solid var(--ds-line);border-radius:var(--ds-radius-1);background:var(--ds-surface-2);color:var(--ds-ink);font-size:.75rem}
    .chat-wrapper .file-preview-chip.is-error{border-color:rgba(var(--ds-secondary-rgb),.35);background:rgba(var(--ds-secondary-rgb),.06);color:var(--ds-secondary)}
    .chat-wrapper .file-preview-chip .chip-meta{color:var(--ds-ink-muted)}
    .chat-wrapper .file-preview-chip .chip-remove{cursor:pointer;line-height:1;color:var(--ds-ink-muted)}
    .chat-wrapper .file-preview-chip .chip-remove:hover{color:var(--ds-secondary)}

    /* Closed / not-started footer, in place of the composer */
    .chat-wrapper .chat-status{display:flex;align-items:center;gap:var(--ds-space-2);padding:.75rem var(--ds-space-3);border-top:1px solid var(--ds-line);background:var(--ds-surface-2);color:var(--ds-ink-muted);font-size:.8125rem}
    .chat-wrapper .chat-status .bi{font-size:1rem}
    .chat-wrapper .chat-status strong{color:var(--ds-ink);font-weight:600}

    /* The send toast is inserted into #chatBody, outside .chat-wrapper */
    #chatBody .chat-send-toast{position:absolute;top:0;left:0;right:0;z-index:10;margin:var(--ds-space-2);padding:var(--ds-space-2) .75rem;border-radius:var(--ds-radius-2);background:var(--ds-primary);color:#fff;font-size:.8125rem;font-weight:500;text-align:center;box-shadow:var(--ds-shadow);animation:chatToastIn .25s ease}
    @keyframes chatToastIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
    @media (max-width:575.98px){.chat-wrapper .chat-bubble{max-width:88%}.chat-wrapper .chat-container{padding:.75rem}}
</style>
