/* jsQR 1.4.0, Apache-2.0; see ../vendor/jsqr/LICENSE. */
importScripts('../vendor/jsqr/jsQR.js');
self.onmessage = ({data}) => {
    try {
        const code = self.jsQR(new Uint8ClampedArray(data.buffer), data.width, data.height,
            {inversionAttempts: data.inverted ? 'attemptBoth' : 'dontInvert'});
        self.postMessage(code && code.data ? {text: code.data, points: [
            code.location.topLeftCorner, code.location.topRightCorner,
            code.location.bottomRightCorner, code.location.bottomLeftCorner,
        ].map(p => [p.x, p.y])} : null);
    } catch (_) { self.postMessage(null); }
};
