"use strict";

class GameAudio {

    constructor() {
        this.context = null;
        this.master = null;
        this.enabled = false;
        this.playing = false;
        this.timer = null;
        this.noteIndex = 0;
        this.moves = 0;
        this.voices = new Set();

        // Original winter-themed melody.
        this.melody = [
            72, 76, 79, 76,
            74, 77, 81, 77,
            76, 79, 84, 79,
            77, 74, 71, 74,
            72, 76, 79, 84,
            81, 77, 74, 77,
            79, 76, 74, 71,
            72, 67, 72, null
        ];

        this.chords = [
            [48, 55, 60],
            [50, 57, 62],
            [52, 55, 60],
            [43, 55, 59]
        ];
    }

    async initialize() {

        if (!this.context) {

            const AudioContext =
                window.AudioContext ||
                window.webkitAudioContext;

            if (!AudioContext) {
                throw new Error(
                    "Audio is not supported by this browser."
                );
            }

            this.context = new AudioContext();

            this.master =
                this.context.createGain();

            this.master.gain.value = 0.25;

            this.master.connect(
                this.context.destination
            );
        }

        if (this.context.state === "suspended") {
            await this.context.resume();
        }
    }

    frequency(note) {

        return 440 * Math.pow(
            2,
            (note - 69) / 12
        );
    }

    tone(
        note,
        duration = 0.3,
        volume = 0.15,
        type = "sine",
        delay = 0
    ) {

        if (!this.enabled || !this.context) {
            return;
        }

        const oscillator =
            this.context.createOscillator();

        const gain =
            this.context.createGain();

        const start =
            this.context.currentTime + delay;

        oscillator.type = type;

        oscillator.frequency.value =
            this.frequency(note);

        gain.gain.setValueAtTime(
            0.001,
            start
        );

        gain.gain.exponentialRampToValueAtTime(
            volume,
            start + 0.025
        );

        gain.gain.exponentialRampToValueAtTime(
            0.001,
            start + duration
        );

        oscillator.connect(gain);

        gain.connect(this.master);

        this.voices.add(oscillator);

        oscillator.onended = () => {

            this.voices.delete(oscillator);

            oscillator.disconnect();

            gain.disconnect();
        };

        oscillator.start(start);

        oscillator.stop(
            start + duration + 0.02
        );
    }

    stopVoices() {

        this.voices.forEach(oscillator => {

            try {
                oscillator.stop();
            } catch {
                // Already stopped.
            }
        });

        this.voices.clear();
    }

    async enable() {

        await this.initialize();

        this.enabled = true;

        this.master.gain.setValueAtTime(
            0.25,
            this.context.currentTime
        );

        this.startMusic();

        return true;
    }

    disable() {

        this.enabled = false;

        this.stopMusic();

        this.stopVoices();

        if (this.master && this.context) {

            this.master.gain.setValueAtTime(
                0,
                this.context.currentTime
            );
        }

        return false;
    }

    async toggle() {

        if (this.enabled) {
            return this.disable();
        }

        return await this.enable();
    }

    isEnabled() {
        return this.enabled;
    }

    setPlaying(value) {

        this.playing = Boolean(value);
    }

    setMoves(moves) {

        this.moves = Math.max(
            0,
            Number(moves) || 0
        );
    }

    getTempo() {

        if (!this.playing) {
            return 650;
        }

        return Math.max(
            280,
            500 - Math.min(this.moves, 100) * 2
        );
    }

    playNextNote() {

        if (!this.enabled) {
            return;
        }

        const index =
            this.noteIndex % this.melody.length;

        const note = this.melody[index];

        if (note !== null) {

            // Main bell-like melody.

            this.tone(
                note,
                0.45,
                0.12,
                "sine"
            );

            // Soft harmonic layer.

            this.tone(
                note + 12,
                0.2,
                0.025,
                "sine"
            );
        }

        // Background accompaniment.

        if (index % 4 === 0) {

            const chordIndex =
                Math.floor(index / 4)
                % this.chords.length;

            this.chords[chordIndex]
                .forEach(chordNote => {

                    this.tone(
                        chordNote,
                        0.85,
                        0.035,
                        "triangle"
                    );
                });
        }

        this.noteIndex++;

        this.timer = setTimeout(
            () => this.playNextNote(),
            this.getTempo()
        );
    }

    startMusic() {

        this.stopMusic();

        if (!this.enabled) {
            return;
        }

        this.playNextNote();
    }

    stopMusic() {

        if (this.timer !== null) {

            clearTimeout(this.timer);

            this.timer = null;
        }
    }

    playMove() {

        if (!this.enabled) {
            return;
        }

        this.tone(
            84,
            0.09,
            0.08,
            "sine"
        );
    }

    playInvalid() {

        if (!this.enabled) {
            return;
        }

        this.tone(
            48,
            0.12,
            0.06,
            "triangle"
        );
    }

    playHint() {

        if (!this.enabled) {
            return;
        }

        [76, 79, 84].forEach((note, index) => {

            this.tone(
                note,
                0.3,
                0.12,
                "sine",
                index * 0.1
            );
        });
    }

    playVictory() {

        if (!this.enabled) {
            return;
        }

        this.playing = false;

        this.stopMusic();

        this.stopVoices();

        const celebration = [
            72, 76, 79, 84,
            79, 84, 88, 91
        ];

        celebration.forEach((note, index) => {

            this.tone(
                note,
                0.45,
                0.16,
                "triangle",
                index * 0.15
            );
        });

        [60, 64, 67, 72].forEach(note => {

            this.tone(
                note,
                1.3,
                0.07,
                "sine",
                1.2
            );
        });

        this.timer = setTimeout(() => {

            this.timer = null;

            if (this.enabled) {

                this.noteIndex = 0;

                this.startMusic();
            }

        }, 2700);
    }

    destroy() {

        this.disable();

        if (
            this.context &&
            this.context.state !== "closed"
        ) {

            this.context.close().catch(() => {});
        }
    }
}

window.GameAudio = GameAudio;