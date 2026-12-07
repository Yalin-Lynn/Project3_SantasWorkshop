"use strict";

document.addEventListener("DOMContentLoaded", () => {

    const API = "api/game_sessions.php";

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    ).content;

    const $ = id => document.getElementById(id);

    const elements = {
        board: $("puzzle-board"),
        size: $("board-size"),
        image: $("image-mode"),
        start: $("start-game"),
        reset: $("reset-game"),
        abandon: $("abandon-game"),
        hint: $("hint-button"),
        preview: $("preview-button"),
        music: $("music-button"),
        numbers: $("show-numbers"),
        moves: $("move-count"),
        timer: $("game-timer"),
        difficulty: $("current-difficulty"),
        prediction: $("predicted-difficulty"),
        explanation: $("prediction-explanation"),
        status: $("game-status"),
        reference: $("reference-image"),
        previewImage: $("preview-image"),
        previewOverlay: $("preview-overlay"),
        victory: $("victory-message"),
        victoryDetails: $("victory-details"),
        completed: $("completed-games"),
        abandoned: $("abandoned-games"),
        averageMoves: $("average-moves"),
        averageTime: $("average-time"),
        recent: $("recent-games")
    };

    const puzzle = new SlidingPuzzle(4);
    const audio = typeof window.GameAudio === "function"
        ? new window.GameAudio() : null;
    const magic = typeof window.MagicSystem === "function"
        ? new window.MagicSystem(csrfToken) : null;
    let magicLoading = false;
    let audioBusy = false;
    const celebratedRuns = new Set();

    function audioEffect(action) {
        if (!audio) return;
        try { action(audio); }
        catch (error) { console.warn("Audio unavailable", error); }
    }

    function updateMusicButton() {
        const enabled = Boolean(audio && audio.isEnabled());
        elements.music.disabled = !audio || audioBusy;
        elements.music.setAttribute("aria-pressed", String(enabled));
        elements.music.textContent = enabled ? "🔇 Music Off" : "🎵 Music On";
    }

    async function toggleMusic() {
        if (!audio || audioBusy) return;
        audioBusy = true;
        updateMusicButton();
        try {
            await audio.toggle();
        } catch (error) {
            audioEffect(a => a.disable());
            setStatus("Audio unavailable. You can still play.", "warning");
        } finally {
            audioBusy = false;
            updateMusicButton();
        }
    }

    let currentSession = null;
    let busy = false;
    let uncertain = false;
    let pendingStart = null;
    let timerInterval = null;
    let timerBase = 0;
    let timerStartedAt = 0;
    let focusedIndex = 0;

    const allowedImages = [
        "santa",
        "snowman",
        "tree"
    ];

    // ========================================
    // Utility functions
    // ========================================

    function capitalize(value) {

        return value.charAt(0).toUpperCase()
            + value.slice(1);
    }

    function formatTime(seconds) {

        seconds = Math.max(
            0,
            Math.floor(seconds)
        );

        const minutes = Math.floor(seconds / 60);

        const remaining = seconds % 60;

        return String(minutes).padStart(2, "0")
            + ":"
            + String(remaining).padStart(2, "0");
    }

    function setStatus(message, type = "info") {

        elements.status.textContent = message;

        elements.status.dataset.type = type;
    }

    function createRunId() {

        if (window.crypto &&
            typeof window.crypto.randomUUID === "function") {

            return window.crypto.randomUUID();
        }

        const bytes = new Uint8Array(16);

        window.crypto.getRandomValues(bytes);

        return Array.from(
            bytes,
            byte => byte.toString(16).padStart(2, "0")
        ).join("");
    }

    function isPlaying() {

        return currentSession !== null &&
            currentSession.run_status === "playing";
    }

    function setBusy(value) {

        busy = value;

        updateControls();
    }

    function updateControls() {

        const playing = isPlaying();

        elements.start.disabled = busy;

        elements.reset.disabled =
            busy || uncertain || !playing;

        elements.abandon.disabled =
            busy || uncertain || !playing;

        elements.size.disabled =
            busy || uncertain || playing;

        elements.image.disabled =
            busy || uncertain || playing;

        elements.start.textContent = uncertain
            ? "Recover Game"
            : "Start New Game";

        const synced = magic && magic.status && currentSession &&
            magic.status.run_id === currentSession.run_id &&
            magic.status.state_version === currentSession.state_version;
        const blocked = busy || uncertain || !playing || magicLoading || !synced;
        elements.hint.disabled = blocked || !magic.canUse("hint");
        elements.preview.disabled = blocked || !magic.canUse("preview");
        $("magic-refresh").disabled = busy || magicLoading || uncertain || !magic;
        $("assistance-category").textContent = "Leaderboard: " +
            (currentSession?.assistance_used ? "Assisted" : "Unassisted");
        updateMusicButton();

        elements.board
            .querySelectorAll(".puzzle-tile")
            .forEach(button => {

                const index = Number(
                    button.dataset.index
                );

                button.setAttribute(
                    "aria-disabled",
                    String(
                        busy ||
                        uncertain ||
                        !playing ||
                        !puzzle.canMove(index)
                    )
                );
            });
    }

    // ========================================
    // API communication
    // ========================================

    async function request(
        method = "GET",
        parameters = {},
        body = null
    ) {

        const url = new URL(
            API,
            window.location.href
        );

        Object.entries(parameters)
            .forEach(([key, value]) => {

                url.searchParams.set(key, value);
            });

        const controller = new AbortController();

        const timeout = setTimeout(
            () => controller.abort(),
            10000
        );

        const options = {
            method,
            credentials: "same-origin",
            cache: "no-store",
            signal: controller.signal,
            headers: {
                "Accept": "application/json"
            }
        };

        if (method === "POST") {

            options.headers["Content-Type"] =
                "application/json";

            options.body = JSON.stringify({
                ...body,
                csrf_token: csrfToken
            });
        }

        try {

            const response = await fetch(
                url.toString(),
                options
            );

            let result;

            try {

                result = await response.json();

            } catch {

                throw new Error(
                    "Invalid response from server."
                );
            }

            if (!response.ok || result.ok !== true) {

                const error = new Error(
                    result.error ||
                    result.message ||
                    "Request failed."
                );

                error.status = response.status;

                throw error;
            }

            return result.data;

        } catch (error) {

            if (error.name === "AbortError") {

                throw new Error(
                    "Request timed out. Please recover the game."
                );
            }

            throw error;

        } finally {

            clearTimeout(timeout);
        }
    }

    function post(action, data = {}) {

        return request(
            "POST",
            {},
            {
                action,
                ...data
            }
        );
    }

    // ========================================
    // Timer
    // ========================================

    function stopTimer() {

        if (timerInterval !== null) {

            clearInterval(timerInterval);

            timerInterval = null;
        }
    }

    function startTimer(seconds = 0) {

        stopTimer();

        timerBase = Number(seconds) || 0;

        timerStartedAt = performance.now();

        function updateTimer() {

            const elapsed = timerBase +
                Math.floor(
                    (
                        performance.now() -
                        timerStartedAt
                    ) / 1000
                );

            elements.timer.textContent =
                formatTime(elapsed);
        }

        updateTimer();

        timerInterval = setInterval(
            updateTimer,
            250
        );
    }

    // ========================================
    // Picture rendering
    // ========================================

    function imagePath(mode) {

        const safeMode = allowedImages.includes(mode)
            ? mode
            : "santa";

        return `images/${safeMode}.png`;
    }

    function updateReference(mode) {

        const path = imagePath(mode);

        elements.reference.src = path;

        elements.previewImage.src = path;
    }

    function renderBoard() {

        if (!currentSession) {
            return;
        }

        const board = puzzle.getBoard();

        const size = puzzle.size;

        const activeTile = document.activeElement;

        const hadFocus =
            elements.board.contains(activeTile);

        elements.board.replaceChildren();

        elements.board.style.setProperty(
            "--board-size",
            size
        );

        elements.board.setAttribute(
            "aria-label",
            `${size} by ${size} sliding puzzle`
        );

        if (
            focusedIndex < 0 ||
            focusedIndex >= board.length ||
            board[focusedIndex] === 0
        ) {

            focusedIndex = board.findIndex(
                value => value !== 0
            );
        }

        board.forEach((value, index) => {

            if (value === 0) {

                const blank =
                    document.createElement("div");

                blank.className = "puzzle-blank";

                blank.setAttribute(
                    "aria-label",
                    "Empty space"
                );

                elements.board.appendChild(blank);

                return;
            }

            const tile =
                document.createElement("button");

            tile.type = "button";

            tile.className = "puzzle-tile";

            tile.dataset.index = String(index);

            tile.dataset.value = String(value);

            tile.tabIndex =
                index === focusedIndex ? 0 : -1;

            const originalIndex = value - 1;

            const row = Math.floor(
                originalIndex / size
            );

            const column = originalIndex % size;

            tile.style.backgroundImage =
                `url("${imagePath(
                    currentSession.image_mode
                )}")`;

            tile.style.backgroundSize =
                `${size * 100}% ${size * 100}%`;

            tile.style.backgroundPosition =
                `${column / (size - 1) * 100}% ` +
                `${row / (size - 1) * 100}%`;

            const movable =
                isPlaying() &&
                puzzle.canMove(index);

            if (movable) {

                tile.classList.add("movable");
            }

            tile.setAttribute(
                "aria-label",
                `Tile ${value}, row ${
                    Math.floor(index / size) + 1
                }, column ${
                    index % size + 1
                }${movable ? ", movable" : ""}`
            );

            tile.setAttribute(
                "aria-disabled",
                String(
                    !movable ||
                    busy ||
                    uncertain
                )
            );

            const number =
                document.createElement("span");

            number.className = "tile-number";

            number.textContent = value;

            number.hidden =
                !elements.numbers.checked;

            number.setAttribute(
                "aria-hidden",
                "true"
            );

            tile.appendChild(number);

            tile.addEventListener("focus", () => {

                focusedIndex = index;

                elements.board
                    .querySelectorAll(".puzzle-tile")
                    .forEach(button => {

                        button.tabIndex =
                            button === tile ? 0 : -1;
                    });
            });

            tile.addEventListener("click", () => {

                moveTile(index);
            });

            elements.board.appendChild(tile);
        });

        if (hadFocus) {

            focusTile(focusedIndex);
        }
    }

    function focusTile(index) {

        const tile = elements.board.querySelector(
            `[data-index="${index}"]`
        );

        if (tile) {

            focusedIndex = index;

            tile.focus({
                preventScroll: true
            });
        }
    }

    // ========================================
    // Server-authoritative state
    // ========================================

    function applySession(session) {

        if (!session) {

            throw new Error(
                "Missing game session."
            );
        }

        puzzle.setSize(Number(session.size));

        puzzle.loadBoard(
            session.board,
            Number(session.moves)
        );

        magic?.clearEffects();
        if (magic) magic.status = null;
        const previousSession = currentSession;
        currentSession = session;
        audioEffect(a => {
            a.setPlaying(session.run_status === "playing");
            a.setMoves(session.moves);
            if (previousSession &&
                previousSession.run_id !== session.run_id &&
                a.isEnabled()) {
                a.stopVoices();
                a.startMusic();
            }
        });

        elements.size.value =
            String(session.size);

        elements.image.value =
            session.image_mode;

        elements.moves.textContent =
            session.moves;

        elements.difficulty.textContent =
            capitalize(session.difficulty);

        elements.victory.hidden = true;

        elements.previewOverlay.hidden = true;

        updateReference(session.image_mode);

        renderBoard();

        if (session.run_status === "playing") {

            startTimer(session.elapsed_seconds);

        } else {

            stopTimer();

            elements.timer.textContent =
                formatTime(session.elapsed_seconds);
        }

        if (session.run_status === "completed") {

            showVictory();
            if (previousSession &&
                previousSession.run_id === session.run_id &&
                previousSession.run_status === "playing" &&
                !celebratedRuns.has(session.run_id)) {
                celebratedRuns.add(session.run_id);
                audioEffect(a => a.playVictory());
            }
        }

        updateControls();
    }

    function renderMagic() {
        const status = magic?.status;
        $("magic-balance").textContent = status ? String(status.balance) : "—";
        $("magic-uses").textContent = status?.run_status === "playing"
            ? `Hints: ${status.hint_remaining} left (${status.hint_seconds}s) · Previews: ${status.preview_remaining} left (${status.preview_seconds}s)`
            : "Start a game to see available assistance.";
        updateControls();
    }

    async function refreshMagic() {
        if (!magic) {
            $("magic-status").textContent = "Magic module unavailable.";
            return;
        }
        magicLoading = true;
        updateControls();
        try {
            const status = await magic.loadStatus(currentSession?.run_id);
            $("magic-status").textContent = currentSession &&
                status.state_version !== currentSession.state_version
                ? "Game state changed. Refresh Magic to synchronize."
                : "";
        } catch (error) {
            magic.status = null;
            $("magic-status").textContent = error.message;
        } finally {
            magicLoading = false;
            renderMagic();
        }
    }

    async function useMagic(action) {
        if (busy || uncertain || !isPlaying() || !magic?.canUse(action)) return;
        const runId = currentSession.run_id;
        const version = currentSession.state_version;
        setBusy(true);
        magic.clearEffects();
        try {
            const result = await magic.spend(action, runId, version);
            // Read the board again: another tab may have moved a tile.
            const data = await request("GET", {action: "status", run_id: runId});
            applySession(data.session);
            await refreshMagic();
            if (isPlaying() && currentSession.state_version === result.state_version) {
                if (action === "hint") {
                    magic.showHint(elements.board, result.hint_index, result.duration_seconds);
                    audioEffect(a => a.playHint());
                    const tile = puzzle.getBoard()[result.hint_index];
                    setStatus(`Hint: move tile ${tile}. Cost: ${result.cost} point.`, "success");
                } else {
                    magic.showPreview(elements.previewOverlay, result.duration_seconds);
                    setStatus(`Picture preview: ${result.duration_seconds} seconds. Cost: ${result.cost} points.`, "success");
                }
            } else {
                setStatus("Magic spent, but the game changed before the effect could be shown.", "warning");
            }
        } catch (error) {
            try {
                await recoverSession(runId);
                setStatus(error.message + " Server state refreshed; no automatic retry.", "warning");
            } catch {
                uncertain = true;
                setStatus("Unable to verify magic request. Click Recover Game.", "error");
            }
        } finally {
            setBusy(false);
        }
    }

    async function recoverSession(runId) {

        const data = await request(
            "GET",
            {
                action: "status",
                run_id: runId
            }
        );

        applySession(data.session);
            await refreshMagic();

        uncertain = false;

        updateControls();

        if (isPlaying()) {

            setStatus(
                "Game state synchronized.",
                "success"
            );

        } else if (
            currentSession.run_status === "abandoned"
        ) {

            setStatus(
                "Game abandoned."
            );
        }

        return data.session;
    }

    // ========================================
    // Start and reset
    // ========================================

    async function startGame(reset = false) {

        if (busy) {
            return;
        }

        if (uncertain) {

            setBusy(true);

            try {

                if (pendingStart) {

                    const data = await post(
                        "start",
                        pendingStart
                    );

                    applySession(data.session);
            await refreshMagic();

                    pendingStart = null;

                    uncertain = false;

                    setStatus(
                        "Game recovered.",
                        "success"
                    );

                } else if (currentSession) {

                    await recoverSession(
                        currentSession.run_id
                    );
                }

                await loadHistory();

            } catch (error) {

                setStatus(
                    error.message,
                    "error"
                );

            } finally {

                setBusy(false);
            }

            return;
        }

        if (
            isPlaying() &&
            !window.confirm(
                "Start a new puzzle? " +
                "Your current game will be abandoned."
            )
        ) {
            return;
        }

        const size = reset && currentSession
            ? currentSession.size
            : Number(elements.size.value);

        const mode = reset && currentSession
            ? currentSession.image_mode
            : elements.image.value;

        pendingStart = {
            run_id: createRunId(),
            size,
            image_mode: mode
        };

        setBusy(true);

        setStatus("Creating your puzzle...");

        try {

            const data = await post(
                "start",
                pendingStart
            );

            focusedIndex = 0;

            applySession(data.session);
            await refreshMagic();

            pendingStart = null;

            uncertain = false;

            setStatus(
                "Game started! Slide a highlighted tile.",
                "success"
            );

            await loadHistory();

        } catch (error) {

            uncertain = true;

            setStatus(
                error.message +
                " Click Recover Game to retry safely.",
                "error"
            );

        } finally {

            setBusy(false);
        }
    }

    // ========================================
    // Move a tile
    // ========================================

    async function moveTile(index) {

        if (
            busy ||
            uncertain ||
            !isPlaying()
        ) {
            return;
        }

        if (!puzzle.canMove(index)) {
            audioEffect(a => a.playInvalid());

            setStatus(
                "Only tiles next to the empty space can move.",
                "warning"
            );

            return;
        }

        const runId = currentSession.run_id;

        const previousBlank =
            puzzle.getBlankIndex();

        setBusy(true);

        try {

            const data = await post(
                "move",
                {
                    run_id: runId,
                    tile_index: index,
                    state_version:
                        currentSession.state_version
                }
            );

            if (data.session.run_status !== "completed") {
                audioEffect(a => a.playMove());
            }
            focusedIndex = previousBlank;

            applySession(data.session);
            await refreshMagic();

            if (
                currentSession.run_status === "completed"
            ) {

                await loadHistory();

            } else {

                setStatus(
                    "Tile moved successfully."
                );
            }

        } catch (error) {

            setStatus(
                error.message,
                "error"
            );

            // A timeout may occur after the server
            // has already committed the move.
            // Read the actual state instead of
            // blindly submitting the same move.

            try {

                await recoverSession(runId);

                if (
                    currentSession.run_status ===
                    "completed"
                ) {

                    await loadHistory();
                }

            } catch {

                uncertain = true;

                setStatus(
                    "Unable to verify the move. " +
                    "Click Recover Game before continuing.",
                    "error"
                );
            }

        } finally {

            setBusy(false);
        }
    }

    // ========================================
    // Abandon game
    // ========================================

    async function abandonGame() {

        if (
            busy ||
            uncertain ||
            !isPlaying()
        ) {
            return;
        }

        if (!window.confirm(
            "Are you sure you want to abandon this game?"
        )) {
            return;
        }

        const runId = currentSession.run_id;

        setBusy(true);

        try {

            const data = await post(
                "abandon",
                {
                    run_id: runId,
                    state_version:
                        currentSession.state_version
                }
            );

            applySession(data.session);
            await refreshMagic();

            setStatus(
                "Game abandoned. " +
                "This run will not affect your skill estimate."
            );

            await loadHistory();

        } catch (error) {

            setStatus(
                error.message,
                "error"
            );

            try {

                await recoverSession(runId);

                await loadHistory();

            } catch {

                uncertain = true;

                setStatus(
                    "Game state could not be verified. " +
                    "Click Recover Game.",
                    "error"
                );
            }

        } finally {

            setBusy(false);
        }
    }

    // ========================================
    // Victory
    // ========================================

    function showVictory() {

        stopTimer();

        elements.victory.hidden = false;

        elements.victoryDetails.textContent =
            `Completed in ${currentSession.moves} moves ` +
            `and ${formatTime(
                currentSession.elapsed_seconds
            )}.`;

        setStatus(
            "Puzzle completed! Your score has been saved.",
            "success"
        );
    }

    // ========================================
    // History and basic analytics
    // ========================================

    async function loadHistory() {

        try {

            const data = await request(
                "GET",
                {
                    action: "history"
                }
            );

            const history = Array.isArray(data.history)
                ? data.history
                : [];

            const completed = history.filter(
                run => run.run_status === "completed"
            );

            const abandoned = history.filter(
                run => run.run_status === "abandoned"
            );

            elements.completed.textContent =
                completed.length;

            elements.abandoned.textContent =
                abandoned.length;

            if (completed.length > 0) {

                const totalMoves = completed.reduce(
                    (sum, run) =>
                        sum + Number(run.moves),
                    0
                );

                const totalTime = completed.reduce(
                    (sum, run) =>
                        sum + Number(run.elapsed_seconds),
                    0
                );

                elements.averageMoves.textContent =
                    (
                        totalMoves /
                        completed.length
                    ).toFixed(1);

                elements.averageTime.textContent =
                    formatTime(
                        totalTime / completed.length
                    );

            } else {

                elements.averageMoves.textContent = "—";

                elements.averageTime.textContent = "—";
            }

            elements.prediction.textContent =
                capitalize(
                    data.next_difficulty || "normal"
                );

            elements.explanation.textContent =
                completed.length === 0
                    ? "Cold start: no completed games yet."
                    : "Based on up to three recent completed games.";

            renderHistory(history);

            return history;

        } catch (error) {

            elements.recent.textContent =
                "Game history unavailable.";

            elements.prediction.textContent =
                "Unavailable";

            elements.explanation.textContent =
                error.message;

            return null;
        }
    }

    function renderHistory(history) {

        elements.recent.replaceChildren();

        if (history.length === 0) {

            const message =
                document.createElement("p");

            message.textContent =
                "No game history yet.";

            elements.recent.appendChild(message);

            return;
        }

        history.slice(0, 5).forEach(run => {

            const item =
                document.createElement("div");

            item.className = "history-item";

            const heading =
                document.createElement("strong");

            heading.textContent =
                `${run.size} × ${run.size} · ` +
                capitalize(run.difficulty);

            const status =
                document.createElement("span");

            status.className =
                "history-status";

            status.textContent =
                capitalize(run.run_status);

            const details =
                document.createElement("p");

            details.textContent =
                `${run.moves} moves · ` +
                formatTime(run.elapsed_seconds);

            item.append(
                heading,
                status,
                details
            );

            elements.recent.appendChild(item);
        });
    }

    // ========================================
    // Keyboard accessibility
    // ========================================

    elements.board.addEventListener(
        "keydown",
        event => {

            const tile = event.target.closest(
                ".puzzle-tile"
            );

            if (!tile) {
                return;
            }

            const index = Number(
                tile.dataset.index
            );

            const size = puzzle.size;

            const row = Math.floor(index / size);

            const column = index % size;

            const directions = {
                ArrowUp: [-1, 0],
                ArrowDown: [1, 0],
                ArrowLeft: [0, -1],
                ArrowRight: [0, 1]
            };

            const direction =
                directions[event.key];

            if (!direction) {
                return;
            }

            event.preventDefault();

            let nextRow = row + direction[0];

            let nextColumn =
                column + direction[1];

            while (
                nextRow >= 0 &&
                nextRow < size &&
                nextColumn >= 0 &&
                nextColumn < size
            ) {

                const nextIndex =
                    nextRow * size + nextColumn;

                if (
                    puzzle.board[nextIndex] !== 0
                ) {

                    focusTile(nextIndex);

                    return;
                }

                nextRow += direction[0];

                nextColumn += direction[1];
            }
        }
    );

    // ========================================
    // Event listeners
    // ========================================

    elements.start.addEventListener(
        "click",
        () => startGame(false)
    );

    elements.reset.addEventListener(
        "click",
        () => startGame(true)
    );

    elements.abandon.addEventListener(
        "click",
        abandonGame
    );

    elements.image.addEventListener(
        "change",
        () => {

            updateReference(
                elements.image.value
            );
        }
    );

    elements.numbers.addEventListener(
        "change",
        () => {

            elements.board
                .querySelectorAll(".tile-number")
                .forEach(number => {

                    number.hidden =
                        !elements.numbers.checked;
                });
        }
    );

    // ========================================
    // Initialization
    // ========================================

    async function initialize() {

        setBusy(true);

        updateReference(elements.image.value);

        try {
            await refreshMagic();

            const history = await loadHistory();

            if (history === null) {

                setStatus(
                    "Unable to load game history. " +
                    "You can try starting a new game.",
                    "warning"
                );

                return;
            }

           const storyParams = new URLSearchParams(
    window.location.search
);

const isStoryMode =
    storyParams.get("mode") === "story";

const activeRun = history.find(run => {

    if (run.run_status !== "playing") {
        return false;
    }

    if (!isStoryMode) {

        return (
            run.story_chapter_id == null &&
            run.story_state_version == null
        );
    }

    return (
        run.story_chapter_id != null &&

        run.story_state_version != null &&

        run.story_chapter_id === Number(
            storyParams.get("story_chapter_id")
        ) &&

        run.story_state_version === Number(
            storyParams.get("story_state_version")
        ) &&

        run.size === Number(
            storyParams.get("size")
        ) &&

        run.image_mode ===
            storyParams.get("image_mode")
    );
});

            if (activeRun) {

                currentSession = activeRun;

                try {

                    await recoverSession(
                        activeRun.run_id
                    );

                    if (isPlaying()) {

                        setStatus(
                            "Your previous game has been restored.",
                            "success"
                        );
                    }

                } catch (error) {

                    uncertain = true;

                    setStatus(
                        "Unable to restore your game. " +
                        "Click Recover Game.",
                        "error"
                    );
                }

            } else {

                setStatus("Ready to play!");
            }

        } finally {

            setBusy(false);
        }
    }

    elements.hint.addEventListener("click", () => useMagic("hint"));
    elements.preview.addEventListener("click", () => useMagic("preview"));
    $("magic-refresh").addEventListener("click", async () => {
        if (busy || uncertain) return;
        setBusy(true);
        try {
            if (currentSession) await recoverSession(currentSession.run_id);
            else await refreshMagic();
        } catch (error) {
            uncertain = Boolean(currentSession);
            setStatus(error.message, "error");
        } finally { setBusy(false); }
    });
    elements.music.addEventListener("click", toggleMusic);
    window.addEventListener("pagehide", () => {
        magic?.clearEffects();
        audioEffect(a => a.disable());
        updateMusicButton();
    });
    initialize();
});
// ========================================
// Visit-only Fallback Integration
// Developer: Yunxue Wu
// CSC 6370 - Project 3
// ========================================

document.addEventListener("DOMContentLoaded", () => {

    "use strict";

    const fallbackMessage = document.getElementById(
        "fallback-message"
    );

    const fallbackLink = document.getElementById(
        "visit-only-link"
    );

    const gameStatus = document.getElementById(
        "game-status"
    );

    const magicStatus = document.getElementById(
        "magic-status"
    );

    const prediction = document.getElementById(
        "predicted-difficulty"
    );

    if (!fallbackMessage || !fallbackLink) {
        return;
    }

    const defaultMessage =
        "If the online game is unavailable, " +
        "you can continue playing in temporary mode. " +
        "Temporary scores and progress will not be saved.";

    const unavailableMessage =
        "The online service could not be reached or verified. " +
        "You may recover your online game when service returns, " +
        "or start a separate temporary puzzle. " +
        "Temporary results will never be saved or synchronized.";

    function showFallbackNotice() {

        fallbackMessage.textContent =
            unavailableMessage;

        fallbackLink.textContent =
            "Continue in Visit-only Mode";

        fallbackLink.classList.remove("secondary");

        fallbackLink.classList.add("primary");
    }

    function restoreFallbackNotice() {

        fallbackMessage.textContent =
            defaultMessage;

        fallbackLink.textContent =
            "Play in Visit-only Mode";

        fallbackLink.classList.remove("primary");

        fallbackLink.classList.add("secondary");
    }

    function inspectServiceStatus() {

        const messages = [

            gameStatus?.textContent || "",

            magicStatus?.textContent || "",

            prediction?.textContent || ""

        ].join(" ").toLowerCase();

        const failurePatterns = [

            "database unavailable",

            "database connection",

            "service unavailable",

            "request timed out",

            "failed to fetch",

            "networkerror",

            "network error",

            "invalid response from server",

            "unable to verify",

            "could not be verified",

            "unable to restore",

            "unable to load game history",

            "unable to verify magic request",

            "game history unavailable"

        ];

        const serviceFailure =
            !navigator.onLine ||

            failurePatterns.some(
                pattern => messages.includes(pattern)
            ) ||

            prediction?.textContent.trim() === "Unavailable";

        if (serviceFailure) {

            showFallbackNotice();

        } else {

            restoreFallbackNotice();
        }
    }

    const observer = new MutationObserver(
        inspectServiceStatus
    );

    [
        gameStatus,
        magicStatus,
        prediction
    ].forEach(element => {

        if (!element) {
            return;
        }

        observer.observe(element, {

            childList: true,

            subtree: true,

            characterData: true,

            attributes: true,

            attributeFilter: ["data-type"]

        });
    });

    fallbackLink.addEventListener(
        "click",
        event => {

            const confirmed = window.confirm(

                "Switch to Visit-only Mode?\n\n" +

                "Your online game will not be transferred " +
                "to the temporary puzzle.\n\n" +

                "Temporary progress, scores, magic points " +
                "and achievements will not be saved.\n\n" +

                "You can return to online mode later."

            );

            if (!confirmed) {

                event.preventDefault();
            }
        }
    );

    window.addEventListener(
        "offline",
        showFallbackNotice
    );

    window.addEventListener(
        "online",
        inspectServiceStatus
    );

    window.addEventListener(
        "pageshow",
        inspectServiceStatus
    );

    inspectServiceStatus();

});

// ==============================================
// G2 + G4: Reward and Story Puzzle Integration
// Santa's Workshop
// ==============================================

(function () {
    "use strict";

    const params = new URLSearchParams(
        window.location.search
    );

    const storyMode =
        params.get("mode") === "story";

    const chapterId = Number(
        params.get("story_chapter_id")
    );

    const storyVersion = Number(
        params.get("story_state_version")
    );

    const requiredSize = Number(
        params.get("size")
    );

    const requiredImage =
        params.get("image_mode");

    const validStoryContext =
        params.has("story_chapter_id") &&
        params.has("story_state_version") &&

        Number.isSafeInteger(chapterId) &&
        chapterId > 0 &&
        chapterId <= 4294967295 &&

        Number.isSafeInteger(storyVersion) &&
        storyVersion >= 0 &&
        storyVersion <= 4294967294 &&

        [3, 4, 6, 8, 10].includes(requiredSize) &&

        ["santa", "snowman", "tree"].includes(
            requiredImage
        );

    const originalFetch =
        window.fetch.bind(window);

    const displayedRewards = new Set();

    let storyFinished = false;

    let storyPanel = null;

    let storyStatus = null;

    let rewardPanel = null;

    let rewardList = null;

    // ==========================================
    // Identify game API requests
    // ==========================================

    function isGameRequest(input) {

        try {

            const address =
                input instanceof Request
                    ? input.url
                    : String(input);

            const url = new URL(
                address,
                window.location.href
            );

            const expected = new URL(
                "api/game_sessions.php",
                window.location.href
            );

            return (
                url.origin === expected.origin &&
                url.pathname === expected.pathname
            );

        } catch {

            return false;
        }
    }

    // ==========================================
    // Create safe interface elements
    // ==========================================

    function createElement(
        tag,
        className,
        content
    ) {

        const element =
            document.createElement(tag);

        if (className) {

            element.className = className;
        }

        if (content !== undefined) {

            element.textContent = content;
        }

        return element;
    }

    function createLink(
        href,
        label,
        className
    ) {

        const link = createElement(
            "a",
            className,
            label
        );

        link.href = href;

        return link;
    }

    // ==========================================
    // Create story and reward panels
    // ==========================================

    function initializePanels() {

        const main = document.getElementById(
            "main-content"
        );

        if (!main) return;

        if (!rewardPanel) {

            rewardPanel = createElement(
                "section",
                "game-panel"
            );

            rewardPanel.id =
                "game-reward-notification";

            rewardPanel.hidden = true;

            rewardPanel.style.marginBottom =
                "20px";

            rewardPanel.setAttribute(
                "aria-live",
                "polite"
            );

            const heading = createElement(
                "h2",
                "",
                "🎁 New Christmas Gifts"
            );

            rewardList = createElement(
                "ul",
                "game-reward-list"
            );

            const rewardsLink = createLink(
                "rewards.php",
                "View My Gift Collection",
                "game-button secondary"
            );

            rewardPanel.append(
                heading,
                rewardList,
                rewardsLink
            );

            main.prepend(rewardPanel);
        }

        if (storyMode && !storyPanel) {

            storyPanel = createElement(
                "section",
                "game-panel"
            );

            storyPanel.id =
                "story-game-notification";

            storyPanel.style.marginBottom =
                "20px";

            const heading = createElement(
                "h2",
                "",
                "📖 Christmas Story Puzzle"
            );

            storyStatus = createElement(
                "p",
                "magic-description"
            );

            storyStatus.setAttribute(
                "role",
                "status"
            );

            storyStatus.setAttribute(
                "aria-live",
                "polite"
            );

            const returnLink = createLink(
                "story.php",
                "Return to Story",
                "game-button secondary"
            );

            storyPanel.append(
                heading,
                storyStatus,
                returnLink
            );

            main.prepend(storyPanel);

            if (!validStoryContext) {

                storyStatus.textContent =
                    "Invalid story puzzle context. " +
                    "Return to the story and select " +
                    "your puzzle again.";

            } else {

                const imageNames = {
                    santa: "Santa Claus",
                    snowman: "Snowman",
                    tree: "Christmas Tree"
                };

                storyStatus.textContent =
                    `Required puzzle: ` +
                    `${requiredSize} × ${requiredSize}` +
                    ` · ${imageNames[requiredImage]}. ` +
                    "Complete the puzzle to continue " +
                    "your Christmas adventure.";
            }
        }
    }

    // ==========================================
    // Apply required story settings
    // ==========================================

    function applyStorySettings() {

        if (!storyMode) return;

        const sizeSelect =
            document.getElementById("board-size");

        const imageSelect =
            document.getElementById("image-mode");

        const startButton =
            document.getElementById("start-game");

        const resetButton =
            document.getElementById("reset-game");

        if (
            !sizeSelect ||
            !imageSelect ||
            !startButton ||
            !resetButton
        ) {
            return;
        }

if (!validStoryContext || storyFinished) {

    if (!startButton.disabled) {
        startButton.disabled = true;
    }

    if (!resetButton.disabled) {
        resetButton.disabled = true;
    }

    return;
}

        // Keep the story configuration fixed.

        if (sizeSelect.value !== String(requiredSize)) {
    sizeSelect.value = String(requiredSize);
}

if (!sizeSelect.disabled) {
    sizeSelect.disabled = true;
}

if (imageSelect.value !== requiredImage) {

    imageSelect.value = requiredImage;

    imageSelect.dispatchEvent(
        new Event("change")
    );
}

if (!imageSelect.disabled) {
    imageSelect.disabled = true;
}
    }

    // ==========================================
    // Display newly earned gifts
    // ==========================================

    function showNewGifts(gifts) {

        if (
            !Array.isArray(gifts) ||
            gifts.length === 0
        ) {
            return;
        }

        initializePanels();

        if (!rewardPanel || !rewardList) {

            return;
        }

        gifts.forEach(gift => {

            if (
                !gift ||
                typeof gift.gift_code !== "string"
            ) {
                return;
            }

            const key =
                gift.user_gift_id ||
                gift.gift_code;

            if (displayedRewards.has(key)) {

                return;
            }

            displayedRewards.add(key);

            const item = createElement(
                "li",
                "game-reward-item"
            );

            const name = createElement(
                "strong",
                "",
                `${gift.icon || "🎁"} ` +
                `${gift.gift_name || "Christmas Gift"}`
            );

            const description = createElement(
                "p",
                "",
                gift.description || ""
            );

            item.append(
                name,
                description
            );

            rewardList.appendChild(item);
        });

        rewardPanel.hidden =
            rewardList.children.length === 0;
    }

    // ==========================================
    // Display authoritative story result
    // ==========================================

    function showStoryResult(result) {

        if (
            !result ||
            !result.story_game
        ) {
            return;
        }

        initializePanels();

        if (!storyPanel || !storyStatus) {

            return;
        }

        if (result.updated === true) {

            storyFinished = true;

            storyStatus.textContent =
                "🎉 Story puzzle completed! " +
                "Your progress has been saved. " +
                "Return to the story to unlock " +
                "your Christmas ending.";

            applyStorySettings();

            return;
        }

        if (
            result.reason ===
            "stale_story_context"
        ) {

            storyFinished = true;

            storyStatus.textContent =
                "Your game was completed, but " +
                "the story chapter has changed. " +
                "Return to the story to load " +
                "your latest progress.";

            applyStorySettings();

            return;
        }

        if (
            result.reason ===
            "story_already_unlocked"
        ) {

            storyFinished = true;

            storyStatus.textContent =
                "This story puzzle is already " +
                "unlocked. Return to the story " +
                "to continue.";

            applyStorySettings();

            return;
        }

        storyStatus.textContent =
            "Story progress was not updated. " +
            "Return to the story to check " +
            "your current chapter.";
    }

    // ==========================================
    // Integrate with existing game API requests
    // ==========================================

    window.fetch = async function (
        input,
        options
    ) {

        if (!isGameRequest(input)) {

            return originalFetch(
                input,
                options
            );
        }

        let requestOptions = options;

        if (
            storyMode &&
            options &&
            typeof options.body === "string"
        ) {

            let payload = null;

            try {

                payload = JSON.parse(
                    options.body
                );

            } catch {

                // Preserve the original request.
            }

            if (
                payload &&
                payload.action === "start"
            ) {

                if (
                    !validStoryContext ||
                    storyFinished
                ) {

                    return new Response(
                        JSON.stringify({
                            ok: false,
                            success: false,
                            error:
                                "Story puzzle unavailable.",
                            message:
                                "Return to the story " +
                                "and refresh your progress."
                        }),
                        {
                            status: 409,
                            headers: {
                                "Content-Type":
                                    "application/json"
                            }
                        }
                    );
                }

                // Preserve run ID, CSRF token
                // and existing request fields.

                payload.size =
                    requiredSize;

                payload.image_mode =
                    requiredImage;

                payload.story_chapter_id =
                    chapterId;

                payload.story_state_version =
                    storyVersion;

                requestOptions = {
                    ...options,
                    body: JSON.stringify(payload)
                };
            }
        }

        const response = await originalFetch(
            input,
            requestOptions
        );

        // Read a clone so the original game
        // code can still consume its response.

        if (response.ok) {

            try {

                const result =
                    await response.clone().json();

                if (
                    result.success === true ||
                    result.ok === true
                ) {

                    const data =
                        result.data || result;

                    showNewGifts(
                        data.new_gifts
                    );

                    showStoryResult(
                        data.story_result
                    );
                }

            } catch (error) {

                console.warn(
                    "Story/reward notification unavailable.",
                    error
                );
            }
        }

        return response;
    };

    // ==========================================
    // Initialize integration
    // ==========================================

    function initializeIntegration() {

        initializePanels();

        if (!storyMode) return;

        applyStorySettings();

        const controls = [
            "board-size",
            "image-mode",
            "start-game",
            "reset-game"
        ];

        const observer =
            new MutationObserver(() => {

                applyStorySettings();
            });

        controls.forEach(id => {

            const element =
                document.getElementById(id);

            if (element) {

                observer.observe(
                    element,
                    {
                        attributes: true,
                        attributeFilter: [
                            "disabled"
                        ]
                    }
                );
            }
        });

        window.addEventListener(
            "pagehide",
            () => observer.disconnect(),
            { once: true }
        );
    }

    if (document.readyState === "loading") {

        document.addEventListener(
            "DOMContentLoaded",
            initializeIntegration,
            { once: true }
        );

    } else {

        initializeIntegration();
    }

})();
