window.InvenScan = (function () {
    const scriptUrl = document.currentScript.src;
    const LIB_JSQR = new URL('../vendor/jsqr/jsQR.js', scriptUrl).href;
    const WORKER_URL = new URL('qr-worker.js', scriptUrl);
    WORKER_URL.search = new URL(scriptUrl).search;
    const LIB_H5 = 'https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js';

    let onResult = null, modal = null, handled = false, token = 0;
    let stream = null, video = null, overlay = null, running = false, detector = null, work = null;
    let frameCallbackId = null;
    let lastScanTime = 0, passes = 0, worker = null, pendingDecode = null;
    let zoomTrack = null, zoomCaps = null, baseZoom = 1, lastZoomTime = 0, zoomBusy = false;
    const scripts = new Map();
    const CAMERA_KEY = 'invenpos.qr-camera';
    let cameras = [], selectedCamera = '';
    function savedCamera() {
        try { return localStorage.getItem(CAMERA_KEY) || ''; } catch (_) { return ''; }
    }
    function rememberCamera(id) {
        try { if (id) localStorage.setItem(CAMERA_KEY, id); else localStorage.removeItem(CAMERA_KEY); } catch (_) { /* Storage can be disabled. */ }
    }
    const $ = id => document.getElementById(id);

    /* ---------- helpers ---------- */
    function loadScript(url, isLoaded) {
        if (isLoaded()) return Promise.resolve();
        if (!scripts.has(url)) {
            scripts.set(url, new Promise((resolve, reject) => {
                const s = document.createElement('script');
                s.src = url;
                s.onload = resolve;
                s.onerror = () => { scripts.delete(url); s.remove(); reject(new Error('Could not load the scanner.')); };
                document.head.appendChild(s);
            }));
        }
        return scripts.get(url);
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
        if (video && frameCallbackId !== null) {
            if (video.cancelVideoFrameCallback) video.cancelVideoFrameCallback(frameCallbackId);
            else cancelAnimationFrame(frameCallbackId);
        }
        frameCallbackId = null;
        if (stream) stream.getTracks().forEach(t => t.stop());
        stream = null;
        if (worker) worker.terminate();
        worker = null;
        if (pendingDecode) pendingDecode(null);
        pendingDecode = null;
        zoomTrack = null; zoomCaps = null; zoomBusy = false;
        video = null; overlay = null;
        $('scanLive').innerHTML = '';
    }

    function finish(text, myToken = token) {
        if (handled || myToken !== token) return;
        handled = true;
        running = false;
        beep();
        const cb = onResult;
        if ($('scanMsg')) $('scanMsg').textContent = 'QR code found';
        // Briefly keep the detected outline visible before navigating.
        setTimeout(() => {
            if (myToken !== token) return;
            modal.hide();
            if (cb) cb(String(text).trim());
        }, 180);
    }

    /* ---------- the UI ---------- */
    function buildView() {
        $('scanLive').innerHTML = `
            <div class="mb-2">
                <label for="scanCamera" class="form-label small fw-bold mb-1">Camera</label>
                <select id="scanCamera" class="form-select form-select-sm" aria-describedby="scanCameraHelp">
                    <option value="">Automatic camera</option>
                </select>
                <div id="scanCameraHelp" class="small text-muted mt-1">Choose your USB webcam. Camera names appear after access is allowed.</div>
            </div>
            <div style="position:relative;background:#000;border-radius:12px;overflow:hidden; height: 50vh; display: flex; align-items: center; justify-content: center;">
                <video id="scanVideo" playsinline muted autoplay style="width:100%; height:100%; object-fit:contain;"></video>
                <div aria-hidden="true" style="position:absolute;width:65%;height:65%;max-width:300px;max-height:300px;border:2px solid rgba(255,255,255,.65);border-radius:12px;pointer-events:none"></div>
                <canvas id="scanOverlay" style="position:absolute;left:0;top:0;width:100%;height:100%;pointer-events:none;"></canvas>
                
                <div style="position:absolute; bottom: 10px; left: 0; right: 0; text-align: center; color: white; font-size: 14px; font-weight: 600; text-shadow: 1px 1px 4px black;">
                    Keep the QR inside the frame
                </div>
            </div>

            <!-- Centered Controls -->
            <div class="d-flex flex-column align-items-center mt-3 gap-2">
                <div class="d-flex justify-content-between w-100 align-items-center px-2">
                    <button type="button" id="scanTorch" class="btn btn-outline-secondary rounded-circle p-2 d-none" title="Flash">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M5.52.359A.5.5 0 0 1 6 0h4a.5.5 0 0 1 .474.658L8.694 6H12.5a.5.5 0 0 1 .395.807l-7 9a.5.5 0 0 1-.873-.454L6.823 9.5H3.5a.5.5 0 0 1-.48-.641zM9 1H6.73l1.16 3.73a.5.5 0 0 1-.48.641H4.37l5.25-6.75z"/>
                        </svg>
                    </button>
                    
                    <div class="flex-grow-1 text-center" id="scanMsg" style="font-size: 13px; color: #6c757d;"></div>
                    
                    <div style="width: 38px;"></div> <!-- Spacer to keep text centered -->
                </div>

                <div id="scanZoomTools" class="w-100 d-none">
                    <div class="d-flex align-items-center gap-2">
                        <label for="scanZoom" class="small text-nowrap">Zoom <output id="scanZoomValue">1×</output></label>
                        <input id="scanZoom" type="range" class="form-range" aria-label="Camera zoom">
                    </div>
                    <div class="form-check">
                        <input id="scanAutoZoom" type="checkbox" class="form-check-input" checked>
                        <label for="scanAutoZoom" class="form-check-label small">Auto zoom for small QR codes</label>
                    </div>
                </div>
                <!-- CENTERED TAKE PHOTO BUTTON -->
                <label class="btn btn-primary rounded-pill px-5 py-2 shadow d-flex align-items-center justify-content-center gap-2 mb-0 w-100" style="max-width: 300px;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M15 12a1 1 0 0 1-1 1H2a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h1.172a3 3 0 0 0 2.12-.879l.83-.828A1 1 0 0 1 6.827 3h2.344a1 1 0 0 1 .707.293l.828.828A3 3 0 0 0 12.828 5H14a1 1 0 0 1 1 1v6zM2 4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-1.172a2 2 0 0 1-1.414-.586l-.828-.828A2 2 0 0 0 9.172 2H6.828a2 2 0 0 0-1.414.586l-.828.828A2 2 0 0 1 3.172 4H2z"/>
                        <path d="M8 11a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5zm0 1a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7z"/>
                    </svg>
                    Take Photo
                    <input type="file" accept="image/*" capture="environment" id="scanFile" hidden>
                </label>
            </div>`;
        renderCameras();
        $('scanCamera').addEventListener('change', event => {
            selectedCamera = event.target.value;
            restartCamera(selectedCamera, true);
        });
    }

    function renderCameras() {
        const select = $('scanCamera');
        if (!select) return;
        select.replaceChildren(new Option('Automatic camera', ''));
        cameras.forEach((camera, index) => select.add(new Option(camera.label || `Camera ${index + 1}`, camera.deviceId)));
        if (selectedCamera && !cameras.some(camera => camera.deviceId === selectedCamera)) {
            select.add(new Option('Selected webcam', selectedCamera));
        }
        select.value = selectedCamera;
        select.disabled = !navigator.mediaDevices?.getUserMedia;
    }

    async function refreshCameras(myToken) {
        if (!navigator.mediaDevices?.enumerateDevices) return;
        try {
            const devices = await navigator.mediaDevices.enumerateDevices();
            if (myToken !== token) return;
            cameras = devices.filter(device => device.kind === 'videoinput' && device.deviceId);
            renderCameras();
        } catch (_) { /* Live scanning can work even when listing devices is restricted. */ }
    }

    async function restartCamera(deviceId, explicit = false) {
        const myToken = ++token;
        handled = false;
        teardown();
        selectedCamera = deviceId;
        buildView();
        $('scanMsg').textContent = 'Starting camera…';
        try {
            await startLive(myToken, deviceId, explicit);
        } catch (_) {
            if (myToken !== token) return;
            teardown(); buildView();
            $('scanMsg').textContent = 'Could not start this camera. Choose another camera, allow access, or use Take Photo.';
            void refreshCameras(myToken);
        }
    }

    /* ---------- drawing the green box ---------- */
    function drawBox(points) {
        if (!video || !overlay) return;
        
        overlay.width = video.clientWidth;
        overlay.height = video.clientHeight;
        
        if (!points || points.length < 3 || !video.videoWidth) return;
        
        const videoRatio = video.videoWidth / video.videoHeight;
        const boxRatio = video.clientWidth / video.clientHeight;
        let offsetX = 0, offsetY = 0;
        let drawWidth = video.clientWidth, drawHeight = video.clientHeight;

        if (boxRatio > videoRatio) {
            drawWidth = video.clientHeight * videoRatio;
            offsetX = (video.clientWidth - drawWidth) / 2;
        } else {
            drawHeight = video.clientWidth / videoRatio;
            offsetY = (video.clientHeight - drawHeight) / 2;
        }

        const finalScaleX = drawWidth / video.videoWidth;
        const finalScaleY = drawHeight / video.videoHeight;

        const ctx = overlay.getContext('2d');
        ctx.clearRect(0, 0, overlay.width, overlay.height);
        ctx.beginPath();
        
        points.forEach(([x, y], i) => {
            const px = (x * finalScaleX) + offsetX;
            const py = (y * finalScaleY) + offsetY;
            if (i === 0) ctx.moveTo(px, py);
            else ctx.lineTo(px, py);
        });
        
        ctx.closePath();
        ctx.lineWidth = 5;
        ctx.strokeStyle = '#22c55e';
        ctx.fillStyle = 'rgba(34,197,94,0.25)';
        ctx.fill();
        ctx.stroke();
    }

    async function applyZoom(value, myToken) {
        if (!zoomTrack || zoomBusy || myToken !== token) return;
        const track = zoomTrack;
        zoomBusy = true;
        try {
            await track.applyConstraints({advanced: [{zoom: value}]});
            if (myToken !== token) return;
            const actual = track.getSettings?.().zoom ?? value;
            $('scanZoom').value = actual;
            $('scanZoomValue').textContent = Number(actual).toFixed(1) + '×';
        } catch (_) {
            if (myToken === token) {
                $('scanAutoZoom').checked = false;
                $('scanMsg').textContent = 'Zoom unavailable. Move closer and hold steady.';
            }
        } finally { if (myToken === token) zoomBusy = false; }
    }

    function setupTools(track, myToken) {
        const caps = track.getCapabilities ? track.getCapabilities() : {};
        if (caps.focusMode?.includes('continuous')) {
            // Do not force focusDistance: it can fight continuous autofocus.
            track.applyConstraints({advanced: [{focusMode: 'continuous'}]}).catch(() => {});
        }
        if (caps.zoom && caps.zoom.max > caps.zoom.min) {
            zoomTrack = track; zoomCaps = caps.zoom;
            baseZoom = track.getSettings?.().zoom ?? caps.zoom.min;
            const slider = $('scanZoom');
            slider.min = caps.zoom.min; slider.max = caps.zoom.max;
            slider.step = caps.zoom.step || 0.1; slider.value = baseZoom;
            $('scanZoomValue').textContent = Number(baseZoom).toFixed(1) + '×';
            $('scanZoomTools').classList.remove('d-none');
            slider.addEventListener('input', () => {
                $('scanAutoZoom').checked = false;
                applyZoom(Number(slider.value), myToken);
            });
        }
        if (caps.torch) {
            const button = $('scanTorch');
            let on = false;
            button.classList.remove('d-none');
            button.addEventListener('click', async () => {
                const next = !on;
                try {
                    await track.applyConstraints({advanced: [{torch: next}]});
                    if (myToken !== token) return;
                    on = next;
                    button.classList.toggle('btn-warning', on);
                    button.classList.toggle('btn-outline-secondary', !on);
                } catch (_) { /* Camera may advertise an unavailable torch. */ }
            });
        }
    }

    function autoZoom(myToken) {
        if (!zoomCaps || !$('scanAutoZoom')?.checked || Date.now() - lastZoomTime < 2000 || zoomBusy) return;
        lastZoomTime = Date.now();
        const max = Math.min(zoomCaps.max, baseZoom * 2);
        const current = Number($('scanZoom').value);
        // Return to the wider view periodically so edge codes remain reachable.
        const desired = current >= max - 0.05 ? baseZoom : Math.min(max, current + baseZoom * 0.5);
        const step = zoomCaps.step || 0.1;
        const next = Math.max(zoomCaps.min, Math.min(zoomCaps.max,
            zoomCaps.min + Math.round((desired - zoomCaps.min) / step) * step));
        void applyZoom(next, myToken);
    }

    function prepareDecoder() {
        if (!window.Worker) return loadJsQR();
        try {
            worker = new Worker(WORKER_URL);
            worker.onmessage = ({data}) => {
                const resolve = pendingDecode; pendingDecode = null;
                if (resolve) resolve(data);
            };
            worker.onerror = () => {
                worker?.terminate(); worker = null;
                const resolve = pendingDecode; pendingDecode = null;
                if (resolve) resolve(null);
            };
            return Promise.resolve();
        } catch (_) { return loadJsQR(); }
    }

    async function decodePixels(image, inverted) {
        if (worker) {
            return new Promise(resolve => {
                pendingDecode = resolve;
                worker.postMessage({buffer: image.data.buffer, width: image.width, height: image.height, inverted}, [image.data.buffer]);
            });
        }
        await loadJsQR();
        const code = window.jsQR(image.data, image.width, image.height,
            {inversionAttempts: inverted ? 'attemptBoth' : 'dontInvert'});
        return code && code.data ? {text: code.data, points: [code.location.topLeftCorner,
            code.location.topRightCorner, code.location.bottomRightCorner,
            code.location.bottomLeftCorner].map(p => [p.x, p.y])} : null;
    }

    /* Native decoding first; otherwise rotate a fast crop, full frame, and
       detailed center crop. The full frame prevents a center-only blind spot. */
    async function detectFrame(myToken) {
        if (!video || !video.videoWidth) return null;
        const source = video;
        const vw = source.videoWidth, vh = source.videoHeight;
        if (detector) {
            try {
                const found = await detector.detect(source);
                if (myToken !== token) return null;
                if (found[0]?.rawValue) return {text: found[0].rawValue,
                    points: (found[0].cornerPoints || []).map(p => [p.x, p.y])};
                return null;
            } catch (_) {
                if (myToken !== token) return null;
                detector = null;
                await prepareDecoder();
            }
        }
        if (myToken !== token || !running) return null;
        const pass = passes++ % 3;
        const crop = pass === 1 ? null : Math.floor(Math.min(vw, vh) * (pass === 0 ? 0.7 : 0.4));
        const sw = crop || vw, sh = crop || vh;
        const sx = (vw - sw) / 2, sy = (vh - sh) / 2;
        const scale = Math.min(1, (pass === 0 ? 640 : 1280) / Math.max(sw, sh));
        const width = Math.round(sw * scale), height = Math.round(sh * scale);
        work = work || document.createElement('canvas');
        if (work.width !== width) work.width = width;
        if (work.height !== height) work.height = height;
        const ctx = work.getContext('2d', {willReadFrequently: true});
        ctx.drawImage(source, sx, sy, sw, sh, 0, 0, width, height);
        const hit = await decodePixels(ctx.getImageData(0, 0, width, height), (passes % 6 >= 4 || passes % 6 === 0));
        if (myToken !== token || !hit) return null;
        return {text: hit.text, points: hit.points.map(([x, y]) => [sx + x * sw / width, sy + y * sh / height])};
    }

    async function tick(myToken) {
        if (!running || myToken !== token) return;
        if (Date.now() - lastScanTime >= 66) {
            lastScanTime = Date.now();
            try {
                const hit = await detectFrame(myToken);
                if (myToken !== token || !running) return;
                if (hit) {
                    drawBox(hit.points);
                    finish(hit.text, myToken);
                    return;
                }
                autoZoom(myToken);
            } catch (_) {
                if (myToken === token && $('scanMsg')) $('scanMsg').textContent = 'Hold steady or try Take Photo.';
            }
        }
        schedule(myToken);
    }

    function schedule(myToken) {
        if (!running || !video || myToken !== token) return;
        const callback = () => { void tick(myToken); };
        frameCallbackId = video.requestVideoFrameCallback
            ? video.requestVideoFrameCallback(callback) : requestAnimationFrame(callback);
    }

    async function startLive(myToken, deviceId = '', explicit = false) {
        const constraints = {width: {ideal: 1920}, height: {ideal: 1080}};
        const request = id => navigator.mediaDevices.getUserMedia({video: {
            ...constraints, ...(id ? {deviceId: {exact: id}} : {facingMode: {ideal: 'environment'}}),
        }, audio: false});
        let s;
        try { s = await request(deviceId); }
        catch (error) {
            if (myToken !== token) return;
            // A remembered USB camera may have been unplugged since the last scan.
            if (!deviceId || explicit || !['OverconstrainedError', 'NotFoundError'].includes(error.name)) throw error;
            rememberCamera(''); selectedCamera = ''; deviceId = '';
            s = await request('');
        }
        if (myToken !== token) { s.getTracks().forEach(t => t.stop()); return; }
        stream = s;
        selectedCamera = deviceId;
        if (explicit) rememberCamera(deviceId);
        renderCameras();
        void refreshCameras(myToken);
        video = $('scanVideo'); overlay = $('scanOverlay');
        video.srcObject = stream;
        await video.play();
        if (myToken !== token) return;
        const nativeDetector = await makeDetector();
        if (myToken !== token) return;
        detector = nativeDetector;
        if (!detector) await prepareDecoder();
        if (myToken !== token) return;
        setupTools(s.getVideoTracks()[0], myToken);
        $('scanMsg').textContent = 'Hold steady. Move closer for small QR codes.';
        running = true; passes = 0; lastScanTime = 0; lastZoomTime = Date.now();
        schedule(myToken);
    }

    /* ---------- the window ---------- */
    async function open(title, callback) {
        onResult = callback;
        handled = false;
        token += 1;
        const myToken = token;

        teardown();
        selectedCamera = savedCamera();
        $('scanTitle').textContent = title || 'Scan QR code';
        $('scanErr').textContent = '';
        buildView();
        $('scanMsg').textContent = 'Starting camera…';
        
        if ($('scanMsg') && !$('scanLive').contains($('scanMsg'))) {
            $('scanMsg').style.display = 'none';
        }

        modal = modal || new bootstrap.Modal($('scanModal'));
        modal.show();

        if (!(window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia)) {
            $('scanMsg').textContent = 'Live camera needs HTTPS or localhost. Use Take Photo instead.';
            return;
        }

        try {
            await startLive(myToken, selectedCamera);
        } catch (e) {
            if (myToken !== token) return;
            teardown();
            buildView();
            $('scanMsg').textContent = 'Could not start the camera. Choose another camera, allow access, or use Take Photo.';
            void refreshCameras(myToken);
        }
    }

    $('scanModal').addEventListener('hidden.bs.modal', () => { token += 1; teardown(); });
    navigator.mediaDevices?.addEventListener?.('devicechange', () => {
        if ($('scanCamera')) void refreshCameras(token);
    });

    /* ---------- photo mode ---------- */
    async function loadBitmap(file) {
        try {
            return await createImageBitmap(file);
        } catch (e) {
            return await new Promise((resolve, reject) => {
                const url = URL.createObjectURL(file);
                const img = new Image();
                img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
                img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Could not read image.')); };
                img.src = url;
            });
        }
    }

    async function decodeFile(file) {
        const bmp = await loadBitmap(file);
        try {
            const bw = bmp.width || bmp.naturalWidth, bh = bmp.height || bmp.naturalHeight;

            const det = await makeDetector();
            if (det) {
                try {
                    const r = await det.detect(bmp);
                    if (r.length && r[0].rawValue) return r[0].rawValue;
                } catch (e) { /* try the next way */ }
            }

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

            await loadH5();
            const reader = new Html5Qrcode('scanTmp');
            try { return await reader.scanFile(file, false); }
            finally { reader.clear(); }
        } finally { bmp.close?.(); }
    }

    document.addEventListener('change', async e => {
        if (e.target && e.target.id === 'scanFile') {
            const file = e.target.files[0];
            e.target.value = '';
            if (!file) return;
            const myToken = token;
            const msg = $('scanMsg');
            if (msg) msg.textContent = 'Reading photo...';
            try {
                const text = await decodeFile(file);
                finish(text, myToken);
            } catch (err) {
                if (myToken === token && msg) msg.textContent = 'No QR code found. Try again closer.';
            }
        }
    });

    return { open };
})();