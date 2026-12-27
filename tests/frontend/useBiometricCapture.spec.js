import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { useBiometricCapture } from '../../resources/js/composables/useBiometricCapture.js';

describe('useBiometricCapture', () => {
    let drawCalls;
    let mockCanvas;
    let createElementSpy;

    beforeEach(() => {
        drawCalls = [];
        mockCanvas = {
            width: 0,
            height: 0,
            getContext: () => ({
                drawImage: (...args) => {
                    drawCalls.push(args);
                },
            }),
            toDataURL: (mime, quality) => `data:${mime};base64,MOCK_BASE64_DATA_IMAGE_QUALITY_${quality}`,
        };

        const originalCreateElement = document.createElement.bind(document);
        createElementSpy = vi.spyOn(document, 'createElement').mockImplementation((tag) => {
            if (tag === 'canvas') {
                return mockCanvas;
            }
            return originalCreateElement(tag);
        });
    });

    afterEach(() => {
        createElementSpy?.mockRestore();
    });

    it('performs 1:1 square center crops for landscape, portrait, and square frames', () => {
        const capture = useBiometricCapture({
            targetDimension: 480,
            minDimension: 200,
            quality: 0.85,
        });

        // Landscape 1280x720 -> 720x720 centered at sx=280, sy=0
        const res1 = capture.captureFrame({ videoWidth: 1280, videoHeight: 720 });
        expect(res1).not.toBeNull();
        expect(mockCanvas.width).toBe(480);
        expect(mockCanvas.height).toBe(480);
        expect(drawCalls).toHaveLength(1);
        const [, sx1, sy1, cw1, ch1, , , dw1, dh1] = drawCalls[0];
        expect(sx1).toBe((1280 - 720) / 2);
        expect(sy1).toBe(0);
        expect(cw1).toBe(720);
        expect(ch1).toBe(720);
        expect(dw1).toBe(480);
        expect(dh1).toBe(480);

        // Portrait 720x1280 -> 720x720 centered at sx=0, sy=280
        drawCalls = [];
        const res2 = capture.captureFrame({ videoWidth: 720, videoHeight: 1280 });
        expect(res2).not.toBeNull();
        const [, sx2, sy2, cw2, ch2] = drawCalls[0];
        expect(sx2).toBe(0);
        expect(sy2).toBe((1280 - 720) / 2);
        expect(cw2).toBe(720);
        expect(ch2).toBe(720);

        // Square 600x600 -> 600x600 at sx=0, sy=0
        drawCalls = [];
        const res3 = capture.captureFrame({ videoWidth: 600, videoHeight: 600 });
        expect(res3).not.toBeNull();
        const [, sx3, sy3, cw3] = drawCalls[0];
        expect(sx3).toBe(0);
        expect(sy3).toBe(0);
        expect(cw3).toBe(600);
    });

    it('enforces minimum 200x200px resolution validation', () => {
        const capture = useBiometricCapture({
            targetDimension: 480,
            minDimension: 200,
            quality: 0.85,
        });

        expect(capture.captureFrame({ videoWidth: 199, videoHeight: 500 })).toBeNull();
        expect(capture.error.value).toContain('below minimum required 200x200px');

        expect(capture.captureFrame({ videoWidth: 500, videoHeight: 199 })).toBeNull();
        expect(capture.captureFrame({ videoWidth: 100, videoHeight: 100 })).toBeNull();

        // Exact boundary 200x200 accepted
        expect(capture.captureFrame({ videoWidth: 200, videoHeight: 200 })).not.toBeNull();
    });

    it('exports base64 JPEG data URL, strips MIME header, and resets cleanly', () => {
        const capture = useBiometricCapture({
            targetDimension: 480,
            minDimension: 200,
            quality: 0.85,
        });

        capture.captureFrame({ videoWidth: 480, videoHeight: 480 });
        expect(capture.capturedImage.value).toMatch(/^data:image\/jpeg;base64,/);
        expect(capture.rawBase64.value).toBe('MOCK_BASE64_DATA_IMAGE_QUALITY_0.85');

        capture.clear();
        expect(capture.capturedImage.value).toBe('');
        expect(capture.rawBase64.value).toBe('');
        expect(capture.error.value).toBeNull();

        capture.stopCamera();
        expect(capture.isStreaming.value).toBe(false);
    });
});
