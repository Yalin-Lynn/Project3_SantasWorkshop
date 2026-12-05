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

        // These features will be connected later.

        elements.hint.disabled = true;
        elements.preview.disabled = true;
        elements.music.disabled = true;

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

        currentSession = session;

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
        }

        updateControls();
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

            focusedIndex = previousBlank;

            applySession(data.session);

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

            const history = await loadHistory();

            if (history === null) {

                setStatus(
                    "Unable to load game history. " +
                    "You can try starting a new game.",
                    "warning"
                );

                return;
            }

            const activeRun = history.find(
                run => run.run_status === "playing"
            );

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

    initialize();
});