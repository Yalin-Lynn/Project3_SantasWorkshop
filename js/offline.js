"use strict";

// Santa's Workshop - Visit-only Fallback
// Developer: Yunxue Wu
// CSC 6370 - Project 3

document.addEventListener("DOMContentLoaded", () => {

    const $ = id => document.getElementById(id);

    const elements = {
        board: $("offline-board"),
        size: $("offline-size"),
        image: $("offline-image"),
        start: $("offline-start"),
        reset: $("offline-reset"),
        abandon: $("offline-abandon"),
        numbers: $("offline-numbers"),
        moves: $("offline-moves"),
        timer: $("offline-timer"),
        status: $("offline-status"),
        victory: $("offline-victory"),
        victoryDetails: $("offline-victory-details"),
        reference: $("offline-reference"),
        completed: $("offline-completed"),
        abandoned: $("offline-abandoned"),
        averageMoves: $("offline-average-moves"),
        averageTime: $("offline-average-time"),
        theme: $("offline-theme"),
        motion: $("offline-motion")
    };

    const allowedSizes = [3, 4, 6, 8, 10];

    const allowedImages = [
        "santa",
        "snowman",
        "tree"
    ];

    const puzzle = new SlidingPuzzle(4);

    // ========================================
    // 1. Temporary state
    // ========================================

    // All data remains in JavaScript memory.
    // No database, cookies, localStorage,
    // sessionStorage or synchronization.

    let gameStatus = "idle";

    let imageMode = "santa";

    let timerInterval = null;

    let startedAt = 0;

    let elapsedSeconds = 0;

    let focusedIndex = 0;

    const statistics = {
        completed: 0,
        abandoned: 0,
        totalMoves: 0,
        totalSeconds: 0
    };

    // ========================================
    // 2. Utility functions
    // ========================================

    function isPlaying() {

        return gameStatus === "playing";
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

    function imagePath(mode) {

        const safeMode = allowedImages.includes(mode)
            ? mode
            : "santa";

        return `images/${safeMode}.png`;
    }

    function updateReference() {

        elements.reference.src = imagePath(imageMode);

        const names = {
            santa: "Santa Claus",
            snowman: "Snowman",
            tree: "Christmas Tree"
        };

        elements.reference.alt =
            `Completed ${names[imageMode]} puzzle`;
    }

    // ========================================
    // 3. Timer
    // ========================================

    function getElapsedSeconds() {

        if (!isPlaying()) {

            return elapsedSeconds;
        }

        return Math.max(
            0,
            Math.floor(
                (performance.now() - startedAt) / 1000
            )
        );
    }

    function updateTimer() {

        elements.timer.textContent =
            formatTime(getElapsedSeconds());
    }

    function stopTimer() {

        if (timerInterval !== null) {

            clearInterval(timerInterval);

            timerInterval = null;
        }
    }

    function startTimer() {

        stopTimer();

        elapsedSeconds = 0;

        startedAt = performance.now();

        updateTimer();

        timerInterval = setInterval(
            updateTimer,
            250
        );
    }

    // ========================================
    // 4. Game controls
    // ========================================

    function updateControls() {

        const playing = isPlaying();

        elements.size.disabled = playing;

        elements.image.disabled = playing;

        elements.reset.disabled = !playing;

        elements.abandon.disabled = !playing;

        elements.start.textContent = playing
            ? "Start New Temporary Game"
            : "Start Temporary Game";

        elements.moves.textContent =
            String(puzzle.getMoves());

        elements.board
            .querySelectorAll(".puzzle-tile")
            .forEach(tile => {

                const index = Number(
                    tile.dataset.index
                );

                const movable =
                    playing && puzzle.canMove(index);

                tile.classList.toggle(
                    "movable",
                    movable
                );

                tile.setAttribute(
                    "aria-disabled",
                    String(!movable)
                );
            });
    }

    // ========================================
    // 5. Visit-only statistics
    // ========================================

    function updateStatistics() {

        elements.completed.textContent =
            String(statistics.completed);

        elements.abandoned.textContent =
            String(statistics.abandoned);

        if (statistics.completed === 0) {

            elements.averageMoves.textContent = "—";

            elements.averageTime.textContent = "—";

            return;
        }

        elements.averageMoves.textContent =
            (
                statistics.totalMoves /
                statistics.completed
            ).toFixed(1);

        elements.averageTime.textContent =
            formatTime(
                statistics.totalSeconds /
                statistics.completed
            );
    }

    // ========================================
    // 6. Keyboard focus
    // ========================================

    function focusTile(index) {

        const tile = elements.board.querySelector(
            `[data-index="${index}"]`
        );

        if (!tile) {

            return;
        }

        focusedIndex = index;

        elements.board
            .querySelectorAll(".puzzle-tile")
            .forEach(button => {

                button.tabIndex =
                    button === tile ? 0 : -1;
            });

        tile.focus({
            preventScroll: true
        });
    }

    // ========================================
    // 7. Puzzle rendering
    // ========================================

    function renderBoard() {

        const board = puzzle.getBoard();

        const size = puzzle.size;

        const hadFocus = elements.board.contains(
            document.activeElement
        );

        elements.board.replaceChildren();

        elements.board.style.setProperty(
            "--board-size",
            size
        );

        elements.board.setAttribute(
            "aria-label",
            `${size} by ${size} temporary sliding puzzle`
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

            const originalRow = Math.floor(
                originalIndex / size
            );

            const originalColumn =
                originalIndex % size;

            tile.style.backgroundImage =
                `url("${imagePath(imageMode)}")`;

            tile.style.backgroundSize =
                `${size * 100}% ${size * 100}%`;

            tile.style.backgroundPosition =
                `${originalColumn / (size - 1) * 100}% ` +
                `${originalRow / (size - 1) * 100}%`;

            const movable =
                isPlaying() && puzzle.canMove(index);

            tile.classList.toggle(
                "movable",
                movable
            );

            tile.setAttribute(
                "aria-disabled",
                String(!movable)
            );

            tile.setAttribute(
                "aria-label",
                `Tile ${value}, row ${
                    Math.floor(index / size) + 1
                }, column ${
                    index % size + 1
                }${movable ? ", movable" : ""}`
            );

            const number =
                document.createElement("span");

            number.className = "tile-number";

            number.textContent = String(value);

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

        updateControls();
    }

    // ========================================
    // 8. Start temporary game
    // ========================================

    function startGame(reset = false) {

        if (
            isPlaying() &&
            !window.confirm(
                reset
                    ? "Reset this temporary puzzle?"
                    : "Abandon the current puzzle and start a new one?"
            )
        ) {

            return;
        }

        const selectedSize = reset
            ? puzzle.size
            : Number(elements.size.value);

        const selectedImage = reset
            ? imageMode
            : elements.image.value;

        if (
            !allowedSizes.includes(selectedSize) ||
            !allowedImages.includes(selectedImage)
        ) {

            setStatus(
                "Invalid puzzle settings.",
                "error"
            );

            return;
        }

        if (isPlaying()) {

            statistics.abandoned++;
        }

        stopTimer();

        imageMode = selectedImage;

        puzzle.setSize(selectedSize);

        // Normal difficulty is the fallback.
        // No saved history is accessed.

        puzzle.shuffle("normal");

        gameStatus = "playing";

        focusedIndex = 0;

        elapsedSeconds = 0;

        elements.victory.hidden = true;

        elements.size.value =
            String(selectedSize);

        elements.image.value =
            selectedImage;

        updateReference();

        renderBoard();

        startTimer();

        updateStatistics();

        setStatus(
            "Temporary game started! Slide a highlighted tile. " +
            "Your result will not be saved.",
            "success"
        );
    }

    // ========================================
    // 9. Move a tile
    // ========================================

    function moveTile(index) {

        if (!isPlaying()) {

            return;
        }

        if (
            !Number.isInteger(index) ||
            !puzzle.canMove(index)
        ) {

            setStatus(
                "Only tiles next to the empty space can move.",
                "warning"
            );

            return;
        }

        const previousBlank =
            puzzle.getBlankIndex();

        const moved = puzzle.move(index);

        if (!moved) {

            return;
        }

        focusedIndex = previousBlank;

        elements.moves.textContent =
            String(puzzle.getMoves());

        if (puzzle.isSolved()) {

            completeGame();

        } else {

            renderBoard();

            setStatus(
                `Tile moved. ${puzzle.getMoves()} moves.`
            );
        }
    }

    // ========================================
    // 10. Complete temporary game
    // ========================================

    function completeGame() {

        // Prevent duplicate completion.

        if (
            !isPlaying() ||
            !puzzle.isSolved()
        ) {

            return;
        }

        elapsedSeconds = getElapsedSeconds();

        gameStatus = "completed";

        stopTimer();

        updateTimer();

        statistics.completed++;

        statistics.totalMoves +=
            puzzle.getMoves();

        statistics.totalSeconds +=
            elapsedSeconds;

        elements.victoryDetails.textContent =
            `Completed in ${puzzle.getMoves()} moves ` +
            `and ${formatTime(elapsedSeconds)}.`;

        elements.victory.hidden = false;

        renderBoard();

        updateStatistics();

        setStatus(
            "Puzzle completed! This temporary result " +
            "has not been saved to the database.",
            "success"
        );
    }

    // ========================================
    // 11. Abandon temporary game
    // ========================================

    function abandonGame() {

        if (!isPlaying()) {

            return;
        }

        if (!window.confirm(
            "Abandon this temporary game?"
        )) {

            return;
        }

        elapsedSeconds = getElapsedSeconds();

        gameStatus = "abandoned";

        statistics.abandoned++;

        stopTimer();

        updateTimer();

        elements.victory.hidden = true;

        renderBoard();

        updateStatistics();

        setStatus(
            "Temporary game abandoned. " +
            "No permanent records were created.",
            "warning"
        );
    }

    // ========================================
    // 12. Keyboard navigation
    // ========================================

    elements.board.addEventListener(
        "keydown",
        event => {

            const directions = {
                ArrowUp: [-1, 0],
                ArrowDown: [1, 0],
                ArrowLeft: [0, -1],
                ArrowRight: [0, 1]
            };

            if (!Object.hasOwn(
                directions,
                event.key
            )) {

                return;
            }

            const tile = event.target.closest(
                ".puzzle-tile"
            );

            if (!tile) {

                return;
            }

            event.preventDefault();

            const index = Number(
                tile.dataset.index
            );

            const size = puzzle.size;

            const board = puzzle.getBoard();

            const [rowStep, columnStep] =
                directions[event.key];

            let row = Math.floor(index / size);

            let column = index % size;

            while (true) {

                row += rowStep;

                column += columnStep;

                if (
                    row < 0 ||
                    row >= size ||
                    column < 0 ||
                    column >= size
                ) {

                    return;
                }

                const nextIndex =
                    row * size + column;

                if (board[nextIndex] !== 0) {

                    focusTile(nextIndex);

                    return;
                }
            }
        }
    );

    // Enter and Space use the native
    // button click behavior.

    // ========================================
    // 13. Temporary theme
    // ========================================

    function updateThemeButton() {

        const night =
            document.documentElement.dataset.theme
            === "night";

        elements.theme.textContent = night
            ? "☀️ Day Mode"
            : "🌙 Night Mode";

        elements.theme.setAttribute(
            "aria-pressed",
            String(night)
        );
    }

    function toggleTheme() {

        const root = document.documentElement;

        root.dataset.theme =
            root.dataset.theme === "night"
                ? "day"
                : "night";

        updateThemeButton();
    }

    // ========================================
    // 14. Reduced motion
    // ========================================

    const motionPreference = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    );

    function updateMotion() {

        const systemReduced =
            motionPreference.matches;

        const reduced =
            systemReduced ||
            elements.motion.checked;

        document.documentElement.dataset
            .reducedMotion = String(reduced);
    }

    function handleMotionPreference() {

        updateMotion();
    }

    motionPreference.addEventListener(
        "change",
        handleMotionPreference
    );

    // ========================================
    // 15. Event listeners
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

    elements.image.addEventListener(
        "change",
        () => {

            if (
                !isPlaying() &&
                allowedImages.includes(
                    elements.image.value
                )
            ) {

                imageMode = elements.image.value;

                updateReference();
            }
        }
    );

    elements.theme.addEventListener(
        "click",
        toggleTheme
    );

    elements.motion.addEventListener(
        "change",
        updateMotion
    );

    // ========================================
    // 16. Page lifecycle
    // ========================================

    window.addEventListener(
        "pagehide",
        () => {

            stopTimer();

            // Discard temporary progress,
            // including back-forward cache visits.

            gameStatus = "idle";

            elapsedSeconds = 0;

            startedAt = 0;

            focusedIndex = 0;

            statistics.completed = 0;

            statistics.abandoned = 0;

            statistics.totalMoves = 0;

            statistics.totalSeconds = 0;

            puzzle.setSize(4);
        }
    );

    window.addEventListener(
        "pageshow",
        event => {

            if (event.persisted) {

                window.location.reload();
            }
        }
    );

    // ========================================
    // 17. Initialization
    // ========================================

    updateReference();

    updateControls();

    updateStatistics();

    updateThemeButton();

    updateMotion();

    setStatus(
        "Ready to play. All game data is temporary."
    );

});
