window.InvenScan = (function () {
    const LIB_JSQR = 'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.js';
    const LIB_H5 = 'https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js';

    let onResult = null, modal = null, handled = false, token = 0;
    let stream = null, video = null, overlay = null, running = false, detector = null, work = null;
    let frameCallbackId = null;
    let lastScanTime = 0; // Used for throttling
    const $ = id => document.getElementById(id);

    /* ---------- helpers ---------- */
    function loadScript(url, isLoaded) {
        return new Promise((resolve, reject) => {
            if (isLoaded()) return resolve();
            const s = document.createElement('script');
            s.src = url;
            s.onload = resolve;
            s.onerror = () => reject(new Error('Could not load the scanner.'));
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
        if (video && frameCallbackId) {
            video.cancelVideoFrameCallback(frameCallbackId);
            frameCallbackId = null;
        }
        if (stream) { stream.getTracks().forEach(t => t.stop()); stream = null; }
        video = null;
        overlay = null;
        $('scanLive').innerHTML = '';
    }

    function finish(text) {
        if (handled) return;
        handled = true;
        beep();
        const cb = onResult;
        // Fast 100ms delay to show the green box, then close
        setTimeout(() => {
            modal.hide();
            setTimeout(() => { if (cb) cb(String(text).trim()); }, 10);
        }, 100);
    }

    /* ---------- the UI ---------- */
    function buildView() {
        $('scanLive').innerHTML = `
            <div style="position:relative;background:#000;border-radius:12px;overflow:hidden; height: 50vh; display: flex; align-items: center; justify-content: center;">
                <video id="scanVideo" playsinline muted autoplay style="width:100%; height:100%; object-fit:contain;"></video>
                <canvas id="scanOverlay" style="position:absolute;left:0;top:0;width:100%;height:100%;pointer-events:none;"></canvas>
                
                <div style="position:absolute; bottom: 10px; left: 0; right: 0; text-align: center; color: white; font-size: 14px; font-weight: 600; text-shadow: 1px 1px 4px black;">
                    Point camera at QR code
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

    function setupTools(track) {
        const caps = track.getCapabilities ? track.getCapabilities() : {};
        
        track.applyConstraints({ advanced: [{ focusMode: 'continuous' }, { focusDistance: 0.1 }] }).catch(() => {});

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
        }
    }

    /* ---------- finding the code ---------- */
    async function detectFrame() {
        const vw = video.videoWidth, vh = video.videoHeight;
        if (!vw) return null;

        if (detector) {
            try {
                const found = await detector.detect(video);
                if (found.length && found[0].rawValue) {
                    return { 
                        text: found[0].rawValue, 
                        points: (found[0].cornerPoints || []).map(p => [p.x, p.y]) 
                    };
                }
                return null;
            } catch (e) {
                detector = null; 
                await loadJsQR();
            }
        }

        // OPTIMIZATION: Reduce crop and scan size for faster processing
        const cropSize = Math.floor(Math.min(vw, vh) * 0.7); 
        const startX = Math.floor((vw - cropSize) / 2);
        const startY = Math.floor((vh - cropSize) / 2);
        
        // 500x500 is 3x faster than 800x800 and still reads small codes
        const scanSize = 500; 
        work = work || document.createElement('canvas');
        work.width = scanSize;
        work.height = scanSize;
        const ctx = work.getContext('2d', { willReadFrequently: true });
        
        ctx.drawImage(video, startX, startY, cropSize, cropSize, 0, 0, scanSize, scanSize);
        const img = ctx.getImageData(0, 0, scanSize, scanSize);
        
        // dontInvert is much faster
        const code = window.jsQR(img.data, scanSize, scanSize, { inversionAttempts: 'dontInvert' });
        if (!code || !code.data) return null;

        const scale = cropSize / scanSize;
        const L = code.location;
        return {
            text: code.data,
            points: [
                [ (L.topLeftCorner.x * scale) + startX, (L.topLeftCorner.y * scale) + startY ],
                [ (L.topRightCorner.x * scale) + startX, (L.topRightCorner.y * scale) + startY ],
                [ (L.bottomRightCorner.x * scale) + startX, (L.bottomRightCorner.y * scale) + startY ],
                [ (L.bottomLeftCorner.x * scale) + startX, (L.bottomLeftCorner.y * scale) + startY ]
            ]
        };
    }

    async function tick(now, metadata) {
        if (!running) return;

        // THROTTLE: Only scan every 66ms (15 FPS). This prevents the tablet from lagging.
        if (Date.now() - lastScanTime > 66) {
            lastScanTime = Date.now();

            try {
                const hit = await detectFrame();
                if (hit && running) {
                    running = false;
                    drawBox(hit.points); 
                    finish(hit.text);    
                    return;
                }
            } catch (e) {
                console.error("Scanner Error:", e);
            }
        }

        if (video && video.requestVideoFrameCallback) {
            frameCallbackId = video.requestVideoFrameCallback(tick);
        } else {
            requestAnimationFrame(tick);
        }
    }

    async function startLive(myToken) {
        detector = await makeDetector();
        if (!detector) await loadJsQR();

        const s = await navigator.mediaDevices.getUserMedia({
            video: { 
                facingMode: { ideal: 'environment' }, 
                width: { ideal: 1920 }, 
                height: { ideal: 1080 },
                focusMode: { ideal: 'continuous' }
            },
            audio: false,
        });
        if (myToken !== token) { s.getTracks().forEach(t => t.stop()); return; }

        stream = s;
        buildView();
        video = $('scanVideo');
        overlay = $('scanOverlay');
        video.srcObject = stream;
        video.muted = true;
        await video.play();

        setupTools(stream.getVideoTracks()[0]);
        $('scanMsg').textContent = 'Scanner is ready...';

        running = true;
        lastScanTime = 0;
        
        if (video.requestVideoFrameCallback) {
            frameCallbackId = video.requestVideoFrameCallback(tick);
        } else {
            requestAnimationFrame(tick);
        }
    }

    /* ---------- the window ---------- */
    async function open(title, callback) {
        onResult = callback;
        handled = false;
        token += 1;
        const myToken = token;

        teardown();
        $('scanTitle').textContent = title || 'Scan QR code';
        $('scanErr').textContent = '';
        
        if ($('scanMsg') && !$('scanLive').contains($('scanMsg'))) {
            $('scanMsg').style.display = 'none';
        }

        modal = modal || new bootstrap.Modal($('scanModal'));
        modal.show();

        if (!(window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia)) {
            $('scanLive').innerHTML = '<div class="alert alert-warning">Live camera unavailable. Please use the "Take Photo" button.</div>';
            return;
        }

        try {
            await startLive(myToken);
        } catch (e) {
            teardown();
            $('scanLive').innerHTML = '<div class="alert alert-danger">Could not start the camera. Allow access, or use "Take Photo".</div>';
        }
    }

    $('scanModal').addEventListener('hidden.bs.modal', () => { token += 1; teardown(); });

    /* ---------- photo mode ---------- */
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
        return await reader.scanFile(file, false);
    }

    document.addEventListener('change', async e => {
        if (e.target && e.target.id === 'scanFile') {
            const file = e.target.files[0];
            e.target.value = '';
            if (!file) return;
            const msg = $('scanMsg');
            if (msg) msg.textContent = 'Reading photo...';
            try {
                const text = await decodeFile(file);
                finish(text);
            } catch (err) {
                if (msg) msg.textContent = 'No QR code found. Try again closer.';
            }
        }
    });

    return { open };
})();