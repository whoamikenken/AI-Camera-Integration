import { describe, it, expect, beforeEach, afterEach } from 'vitest';
import { useLiveTelemetryStream } from '../../resources/js/composables/useLiveTelemetryStream.js';

describe('useLiveTelemetryStream', () => {
    let originalAudioContext;

    beforeEach(() => {
        originalAudioContext = window.AudioContext;
        window.AudioContext = class MockAudioContext {
            constructor() {
                this.currentTime = 0;
                this.state = 'running';
                this.destination = {};
            }
            createGain() {
                return {
                    connect: () => {},
                    gain: {
                        setValueAtTime: () => {},
                        exponentialRampToValueAtTime: () => {},
                        linearRampToValueAtTime: () => {},
                    },
                };
            }
            createOscillator() {
                return {
                    type: 'sine',
                    frequency: {
                        setValueAtTime: () => {},
                        exponentialRampToValueAtTime: () => {},
                    },
                    connect: () => {},
                    start: () => {},
                    stop: () => {},
                };
            }
            resume() {
                return Promise.resolve();
            }
        };
    });

    afterEach(() => {
        window.AudioContext = originalAudioContext;
    });

    it('ingests events, deduplicates IDs, enforces ring buffer cap, and cleans up on unsubscribe', () => {
        const echoListeners = {};
        const leftChannels = [];

        const mockEcho = {
            private: (channelName) => ({
                listen: (eventName, cb) => {
                    echoListeners[`${channelName}:${eventName}`] = cb;
                    return mockEcho.private(channelName);
                },
            }),
            channel: (channelName) => mockEcho.private(channelName),
            leave: (channelName) => {
                leftChannels.push(channelName);
            },
        };

        const stream = useLiveTelemetryStream('access-logs', {
            isPrivate: true,
            soundEnabled: false,
            maxBufferSize: 5,
            autoConnect: false,
            echo: mockEcho,
        });

        expect(stream.soundEnabled.value).toBe(false);
        expect(stream.stream.value).toHaveLength(0);

        stream.subscribe();
        const listenerKey = Object.keys(echoListeners).find((k) => k.includes('AccessLogReceived'));
        expect(listenerKey).toBeDefined();

        const listener = echoListeners[listenerKey];

        // Event 1: Allowed
        listener({
            id: 101,
            device_id: 'DEV-001',
            person_name: 'Alice',
            verify_status: 1,
            captured_at: '2026-10-09 10:00:00',
        });
        expect(stream.stream.value).toHaveLength(1);
        expect(stream.latestEvent.value.id).toBe(101);

        // Enable sound and emit Event 2: Rejected
        stream.soundEnabled.value = true;
        expect(stream.soundEnabled.value).toBe(true);

        listener({
            id: 102,
            device_id: 'DEV-001',
            person_name: 'Unknown',
            verify_status: 2,
            captured_at: '2026-10-09 10:01:00',
        });
        expect(stream.stream.value).toHaveLength(2);
        expect(stream.stream.value[0].id).toBe(102);

        // Deduplication updates existing entry in place
        listener({
            id: 102,
            device_id: 'DEV-001',
            person_name: 'Unknown',
            verify_status: 2,
            similarity: 45.5,
            captured_at: '2026-10-09 10:01:00',
        });
        expect(stream.stream.value).toHaveLength(2);
        expect(stream.stream.value[0].similarity).toBe(45.5);

        // Ring buffer cap at 5
        listener({ id: 103, verify_status: 1 });
        listener({ id: 104, verify_status: 1 });
        listener({ id: 105, verify_status: 1 });
        expect(stream.stream.value).toHaveLength(5);

        listener({ id: 106, verify_status: 1 });
        expect(stream.stream.value).toHaveLength(5);
        expect(stream.stream.value[0].id).toBe(106);

        listener({ id: 107, verify_status: 1 });
        expect(stream.stream.value).toHaveLength(5);
        expect(stream.stream.value[0].id).toBe(107);
        expect(stream.stream.value.some((e) => e.id === 101)).toBe(false);

        // Unsubscribe & clearBuffer
        expect(stream.isConnected.value).toBe(true);
        stream.unsubscribe();
        expect(stream.isConnected.value).toBe(false);

        stream.clearBuffer();
        expect(stream.stream.value).toHaveLength(0);
        expect(stream.latestEvent.value).toBeNull();
    });
});
