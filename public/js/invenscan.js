window.InvenScan = (function () {
    const LIB_JSQR = 'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js';
    const LIB_H5 = 'https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js';

    let onResult = null, modal = null, handled = false, token = 0;
    let stream = null, video = null, overlay = null, running = false, detector = null, work = null, drawn = false;
    const $ = id => document.getElementById(id);

    /* ---------- helpers ---------- */
    function loadScript(url, isLoaded) {
        return new Promise((resolve, reject) => {
            if (isLoaded()) return resolve();
            const s = document.createElement('script');
            s.src = url;
            s.onload = resolve;
            s.onerror = () => reject(new Error('Could not load the scanner. Check the internet connection.'));
            document.head.appendChild(s);
        });
    }
    const loadJsQR = () => loadScript(LIB_JSQR, () => !!window.jsQR);
    const loadH5 = () => loadScript(LIB_H5, () => !!window.Html5Qrcode);

    function beep() {
        try {
            const c = new (window.AudioContext || window.webkitAudioContext)();
            const o = c.createOscillator();
            o.frequency.value = 880;
            o.connect(c.destination);
            o.start();
            setTimeout(() => { o.stop(); c.close(); }, 120);
        } catch (e) { /* no sound is fine */ }
    }

    // The browser's built-in QR detector (Android Chrome). Null when not available.
    async function makeDetector() {
        if (!('BarcodeDetector' in window)) return null;
        try {
            const formats = await BarcodeDetector.getSupportedFormats();
            if (!formats.includes('qr_code')) return null;
            return new BarcodeDetector({ formats: ['qr_code'] });
        } catch (e) {
            return null;
        }
    }

    function teardown() {
        running = false;
        if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; }
        video = null;
        overlay = null;
        drawn = false;
        $('scanLive').innerHTML = '';
    }

    function finish(text) {
        if (handled) return;
        handled = true;
        beep();
        const cb = onResult;
        modal.hide();
        setTimeout(() => { if (cb) cb(String(text).trim()); }, 200);
    }

    /* ---------- the picture and the green box ---------- */
    function buildView() {
        $('scanLive').innerHTML = `
            <div style="position:relative;background:#000;border-radius:8px;overflow:hidden">
                <video id="scanVideo" playsinline muted autoplay style="width:100%;display:block"></video>
                <canvas id="scanOverlay" style="position:absolute;left:0;top:0;width:100%;height:100%;pointer-events:none"></canvas>
            </div>
            <div id="scanTools" class="d-flex align-items-center gap-2 mt-2 d-none">
                <div id="scanZoomWrap" class="d-flex align-items-center gap-2 flex-grow-1">
                    <label class="small mb-0" for="scanZoom">Zoom</label>
                    <input type="range" id="scanZoom" class="form-range flex-grow-1">
                </div>
                <button type="button" id="scanTorch" class="btn btn-sm btn-outline-secondary d-none">Light</button>
            </div>`;
    }

    function drawBox(points) {
        const w = video.clientWidth, h = video.clientHeight;
        overlay.width = w;   // also clears the old drawing
        overlay.height = h;
        drawn = true;
        if (!points || points.length < 3 || !video.videoWidth) return;
        const sx = w / video.videoWidth, sy = h / video.videoHeight;
        const ctx = overlay.getContext('2d');
        ctx.beginPath();
        points.forEach(([x, y], i) => (i ? ctx.lineTo(x * sx, y * sy) : ctx.moveTo(x * sx, y * sy)));
        ctx.closePath();
        ctx.lineWidth = 4;
        ctx.strokeStyle = '#22c55e';
        ctx.fillStyle = 'rgba(34,197,94,0.25)';
        ctx.fill();
        ctx.stroke();
    }

    function clearBox() {
        if (!drawn) return;
        overlay.getContext('2d').clearRect(0, 0, overlay.width, overlay.height);
        drawn = false;
    }

    function setupTools(track) {
        const caps = track.getCapabilities ? track.getCapabilities() : {};
        let show = false;

        // keep the picture sharp
        track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});

        if (caps.zoom) {
            const z = $('scanZoom');
            z.min = caps.zoom.min;
            z.max = caps.zoom.max;
            z.step = caps.zoom.step || 0.1;
            z.value = (track.getSettings && track.getSettings().zoom) || caps.zoom.min;
            z.addEventListener('input', () => {
                track.applyConstraints({ advanced: [{ zoom: parseFloat(z.value) }] }).catch(() => {});
            });
            show = true;
        } else {
            $('scanZoomWrap').classList.add('d-none');
        }

        if (caps.torch) {
            const t = $('scanTorch');
            let on = false;
            t.classList.remove('d-none');
            t.addEventListener('click', () => {
                on = !on;
                track.applyConstraints({ advanced: [{ torch: on }] }).catch(() => {});
                t.classList.toggle('btn-warning', on);
                t.classList.toggle('btn-outline-secondary', !on);
            });
            show = true;
        }

        $('scanTools').classList.toggle('d-none', !show);
    }

    /* ---------- finding the code in the picture ---------- */
    async function detectFrame() {
        if (detector) {
            const found = await detector.detect(video);
            if (found.length && found[0].rawValue) {
                return { text: found[0].rawValue, points: (found[0].cornerPoints || []).map(p => [p.x, p.y]) };
            }
            return null;
        }

        const vw = video.videoWidth, vh = video.videoHeight;
        if (!vw) return null;
        const w = Math.min(vw, 1280), h = Math.round(vh * w / vw);
        work = work || document.createElement('canvas');
        work.width = w;
        work.height = h;
        const ctx = work.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(video, 0, 0, w, h);
        const img = ctx.getImageData(0, 0, w, h);
        const code = window.jsQR(img.data, w, h, { inversionAttempts: 'dontInvert' });
        if (!code || !code.data) return null;

        const k = vw / w, L = code.location;
        return {
            text: code.data,
            points: [L.topLeftCorner, L.topRightCorner, L.bottomRightCorner, L.bottomLeftCorner].map(p => [p.x * k, p.y * k]),
        };
    }

    let lastTick = 0;
    async function tick(ts) {
        if (!running) return;

        if (ts - lastTick > 90 && video && video.readyState >= 2) {
            lastTick = ts;
            try {
                const hit = await detectFrame();
                if (hit && running) {
                    running = false;
                    drawBox(hit.points);                       // show the green box
                    setTimeout(() => finish(hit.text), 350);   // then accept it
                    return;
                }
                clearBox();
            } catch (e) {
                // the built-in detector failed on this device: switch to the standard one
                if (detector) {
                    detector = null;
                    try { await loadJsQR(); } catch (x) { running = false; return; }
                }
            }
        }
        requestAnimationFrame(tick);
    }

    async function startLive(myToken) {
        detector = await makeDetector();
        if (!detector) await loadJsQR();

        const s = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
            audio: false,
        });
        if (myToken !== token) { s.getTracks().forEach(t => t.stop()); return; } // window was closed meanwhile

        stream = s;
        buildView();
        video = $('scanVideo');
        overlay = $('scanOverlay');
        video.srcObject = stream;
        video.muted = true;
        await video.play();

        setupTools(stream.getVideoTracks()[0]);
        $('scanMsg').textContent = 'Hold the QR code in front of the camera. It can be anywhere in the picture. ('
            + (detector ? 'smart scan' : 'standard scan') + ')';

        running = true;
        requestAnimationFrame(tick);
    }

    /* ---------- the window ---------- */
    async function open(title, callback) {
        onResult = callback;
        handled = false;
        token += 1;
        const myToken = token;

        teardown();
        $('scanTitle').textContent = title || 'Scan QR code';
        $('scanMsg').textContent = '';
        $('scanErr').textContent = '';
        modal = modal || new bootstrap.Modal($('scanModal'));
        modal.show();

        // Live camera needs https or localhost. Otherwise the photo button does the job.
        if (!(window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia)) {
            $('scanMsg').textContent = 'The live camera is not available on this connection. Use "Take a photo" below.';
            return;
        }

        try {
            $('scanMsg').textContent = 'Starting the camera...';
            await startLive(myToken);
        } catch (e) {
            teardown();
            $('scanMsg').textContent = 'Could not start the camera. Allow camera access, or use "Take a photo" below.';
        }
    }

    $('scanModal').addEventListener('hidden.bs.modal', () => { token += 1; teardown(); });

    /* ---------- photo mode (works on any device) ---------- */
    async function loadBitmap(file) {
        try {
            return await createImageBitmap(file);
        } catch (e) {
            return await new Promise((resolve, reject) => {
                const url = URL.createObjectURL(file);
                const img = new Image();
                img.onload = () => { resolve(img); };
                img.onerror = reject;
                img.src = url;
            });
        }
    }

    async function decodeFile(file) {
        const bmp = await loadBitmap(file);
        const bw = bmp.width || bmp.naturalWidth, bh = bmp.height || bmp.naturalHeight;

        // 1. the browser's own detector
        const det = await makeDetector();
        if (det) {
            try {
                const r = await det.detect(bmp);
                if (r.length && r[0].rawValue) return r[0].rawValue;
            } catch (e) { /* try the next way */ }
        }

        // 2. the standard decoder, at three sizes
        await loadJsQR();
        for (const maxW of [2000, 1000, 600]) {
            const w = Math.min(bw, maxW), h = Math.round(bh * w / bw);
            const c = document.createElement('canvas');
            c.width = w;
            c.height = h;
            const ctx = c.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(bmp, 0, 0, w, h);
            const code = window.jsQR(ctx.getImageData(0, 0, w, h).data, w, h, { inversionAttempts: 'attemptBoth' });
            if (code && code.data) return code.data;
        }

        // 3. the last try
        await loadH5();
        const reader = new Html5Qrcode('scanTmp');
        return await reader.scanFile(file, false);
    }

    $('scanFile').addEventListener('change', async e => {
        const file = e.target.files[0];
        e.target.value = '';
        if (!file) return;
        $('scanErr').textContent = 'Reading the photo...';
        try {
            const text = await decodeFile(file);
            $('scanErr').textContent = '';
            finish(text);
        } catch (err) {
            $('scanErr').textContent = 'No QR code found in that photo. Try again, closer and sharper.';
        }
    });

    return { open };
})();