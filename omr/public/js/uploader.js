/* Chunked uploader for OMR scans — no dependencies */
(function () {
    const cfg = window.OMR_UPLOAD;
    const drop = document.getElementById('drop');
    const picker = document.getElementById('picker');
    const list = document.getElementById('files');
    const startBtn = document.getElementById('start');
    const clearBtn = document.getElementById('clear');
    const summary = document.getElementById('summary');
    const live = document.getElementById('live');
    const PARALLEL = 2;          // files uploaded at the same time
    const RETRIES = 3;           // retries per chunk
    let queue = [];
    let running = false;
    let polling = null;

    const uid = () => (window.crypto && crypto.randomUUID)
        ? crypto.randomUUID()
        : 'u' + Date.now().toString(36) + Math.random().toString(36).slice(2, 12);
    const human = b => b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.ceil(b / 1024) + ' KB';
    const esc = s => s.replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function add(files) {
        for (const f of files) {
            const ext = f.name.split('.').pop().toLowerCase();
            const row = document.createElement('div');
            row.className = 'file';
            row.innerHTML = `<div><strong>${esc(f.name)}</strong> <span class="muted small">${human(f.size)}</span></div>
                             <div class="bar"><i></i></div><div class="st">Ready</div>`;
            list.appendChild(row);
            const sel = document.getElementById('series');
            const item = { file: f, row, state: 'ready', series: sel ? sel.value : '' };
            if (item.series) row.querySelector('div').insertAdjacentHTML('beforeend', ' <span class="badge b-pending">Series ' + item.series + '</span>');
            if (!cfg.extensions.includes(ext)) fail(item, 'Not JPG/PNG/PDF');
            else if (f.size > cfg.maxBytes) fail(item, 'Too large');
            queue.push(item);
        }
        refresh();
    }

    function fail(item, msg) {
        item.state = 'error';
        item.row.classList.add('err');
        item.row.querySelector('.st').textContent = msg;
        item.row.querySelector('.bar i').style.width = '100%';
    }

    function refresh() {
        const n = queue.length;
        const done = queue.filter(i => i.state === 'done').length;
        const err = queue.filter(i => i.state === 'error').length;
        const ready = queue.filter(i => i.state === 'ready').length;
        summary.textContent = n ? `${n} files · ${done} uploaded · ${err} with errors · ${ready} to send` : 'No files selected.';
        startBtn.disabled = running || ready === 0;
        clearBtn.disabled = running || n === 0;
    }

    async function sendChunk(item, uploadId, index, total) {
        const start = index * cfg.chunkSize;
        const blob = item.file.slice(start, Math.min(start + cfg.chunkSize, item.file.size));
        const fd = new FormData();
        fd.append('upload_id', uploadId);
        fd.append('index', index);
        fd.append('total', total);
        fd.append('filename', item.file.name);
        fd.append('chunk', blob, 'chunk');
        if (item.series) fd.append('series', item.series);
        for (let attempt = 1; ; attempt++) {
            try {
                const res = await fetch(cfg.chunkUrl, {
                    method: 'POST', body: fd, credentials: 'same-origin',
                    headers: { 'X-CSRF-TOKEN': cfg.csrf, 'Accept': 'application/json' }
                });
                const data = await res.json().catch(() => ({}));
                if (res.status === 419) throw Object.assign(new Error('Session expired — reload the page'), { fatal: true });
                if (res.status === 422) throw Object.assign(new Error(data.message || 'Rejected'), { fatal: true });
                if (!res.ok) throw new Error(data.message || ('Server error ' + res.status));
                return data;
            } catch (e) {
                if (e.fatal || attempt >= RETRIES) throw e;
                await new Promise(r => setTimeout(r, 800 * attempt));
            }
        }
    }

    async function upload(item) {
        item.state = 'busy';
        const st = item.row.querySelector('.st');
        const bar = item.row.querySelector('.bar i');
        const total = Math.max(1, Math.ceil(item.file.size / cfg.chunkSize));
        const id = uid();
        try {
            for (let i = 0; i < total; i++) {
                await sendChunk(item, id, i, total);
                const pct = Math.round((i + 1) / total * 100);
                bar.style.width = pct + '%';
                st.textContent = pct + '%';
            }
            item.state = 'done';
            item.row.classList.add('done');
            st.textContent = 'Uploaded';
        } catch (e) {
            fail(item, e.message);
        }
        refresh();
    }

    async function run() {
        running = true; refresh();
        const work = queue.filter(i => i.state === 'ready');
        let next = 0;
        const worker = async () => { while (next < work.length) await upload(work[next++]); };
        await Promise.all(Array.from({ length: PARALLEL }, worker));
        running = false; refresh();
        poll();
    }

    async function poll() {
        clearInterval(polling);
        const tick = async () => {
            try {
                const res = await fetch(cfg.statusUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
                const c = await res.json();
                const waiting = (c.pending || 0) + (c.processing || 0);
                live.innerHTML = `Read: ${(c.processed || 0) + (c.verified || 0)} · Needs review: ${c.review || 0} · Failed: ${c.failed || 0} · Waiting: ${waiting}`
                    + (waiting ? ' <span class="muted">(queue worker must be running)</span>' : ` — <a href="${cfg.resultsUrl}">open results</a>`);
                if (!waiting) clearInterval(polling);
            } catch (e) { /* ignore */ }
        };
        await tick();
        polling = setInterval(tick, 3000);
    }

    drop.addEventListener('click', () => picker.click());
    drop.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); picker.click(); } });
    picker.addEventListener('change', () => { add(picker.files); picker.value = ''; });
    ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
    drop.addEventListener('drop', e => add(e.dataTransfer.files));
    startBtn.addEventListener('click', run);
    clearBtn.addEventListener('click', () => { queue = []; list.innerHTML = ''; refresh(); });
    window.addEventListener('beforeunload', e => { if (running) { e.preventDefault(); e.returnValue = ''; } });
    poll();
})();
