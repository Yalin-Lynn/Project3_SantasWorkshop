/*
 * Santa's Workshop
 * G5 Collaborative Puzzle
 * Developer: Yunxue Wu
 */

"use strict";

document.addEventListener("DOMContentLoaded", () => {

    const API = "api/challenges.php";

    const POLL_INTERVAL = 2000;

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    ).content;

    const challengeId = Number(
        document.querySelector(
            'meta[name="challenge-id"]'
        ).content
    );

    const $ = id => document.getElementById(id);

    const elements = {
        board: $("challenge-board"),
        participants: $("challenge-participants"),
        connection: $("challenge-connection"),
        refresh: $("challenge-refresh"),
        moves: $("challenge-moves"),
        version: $("challenge-version"),
        state: $("challenge-state"),
        size: $("challenge-size-label"),
        numbers: $("challenge-show-numbers"),
        message: $("challenge-message"),
        invitation: $("challenge-invitation"),
        accept: $("challenge-accept"),
        decline: $("challenge-decline"),
        reference: $("challenge-reference"),
        myMoves: $("challenge-my-moves"),
        partnerMoves: $("challenge-partner-moves"),
        victory: $("challenge-victory"),
        victoryDetails: $("challenge-victory-details")
    };

    const puzzle = new SlidingPuzzle(4);

    let currentState = null;
    let busy = false;
    let uncertain = true;
    let pollTimer = null;
    let stopped = false;
    let terminalError = false;
    let focusedIndex = 0;

    const allowedImages = [
        "santa",
        "snowman",
        "tree"
    ];

    // ========================================
    // 1. Utility Functions
    // ========================================

    function imagePath(mode) {

        const safeMode = allowedImages.includes(mode)
            ? mode
            : "santa";

        return `images/${safeMode}.png`;
    }

    function setMessage(message, type = "info") {

        elements.message.textContent = message;
        elements.message.dataset.type = type;
    }

    function setConnection(state, message) {

        elements.connection.dataset.state = state;

        elements.connection.textContent = message;
    }

    function canPlay() {

        return Boolean(
            currentState &&
            currentState.status === "active" &&
            currentState.my_invitation_status ===
                "accepted" &&
            currentState.can_move === true &&
            !busy &&
            !uncertain &&
            !terminalError
        );
    }

    function updateControls() {

        elements.refresh.disabled =
            busy || terminalError;

        const pending = currentState &&
            currentState.my_invitation_status ===
                "pending";

        elements.accept.disabled =
            busy || uncertain || !pending ||
            terminalError;

        elements.decline.disabled =
            busy || uncertain || !pending ||
            terminalError;

        elements.board
            .querySelectorAll(".puzzle-tile")
            .forEach(tile => {

                const index = Number(
                    tile.dataset.index
                );

                const movable =
                    canPlay() &&
                    puzzle.canMove(index);

                tile.classList.toggle(
                    "movable",
                    movable
                );

                tile.setAttribute(
                    "aria-disabled",
                    String(!movable)
                );

                const value = Number(
                    tile.dataset.value
                );

                tile.setAttribute(
                    "aria-label",
                    `Tile ${value}, row ${
                        Math.floor(index / puzzle.size) + 1
                    }, column ${
                        index % puzzle.size + 1
                    }${movable ? ", movable" : ""}`
                );
            });
    }

    function setBusy(value) {

        busy = value;

        updateControls();
    }

    // ========================================
    // 2. API Communication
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
                Accept: "application/json"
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

            } catch (error) {

                if (error.name === "AbortError") {
                    throw error;
                }

                const invalidResponse = new Error(
                    "Invalid server response."
                );

                invalidResponse.status =
                    response.status;

                throw invalidResponse;
            }

            if (
                !response.ok ||
                result.ok !== true
            ) {

                const error = new Error(
                    result.error ||
                    result.message ||
                    "Challenge request failed."
                );

                error.status = response.status;

                throw error;
            }

            return result.data;

        } catch (error) {

            if (error.name === "AbortError") {

                throw new Error(
                    "Request timed out. " +
                    "The server state must be checked."
                );
            }

            throw error;

        } finally {

            clearTimeout(timeout);
        }
    }

    function getState() {

        return request(
            "GET",
            {
                action: "status",
                challenge_id: challengeId
            }
        );
    }

    function post(action, data = {}) {

        return request(
            "POST",
            {},
            {
                action,
                challenge_id: challengeId,
                ...data
            }
        );
    }

    // ========================================
    // 3. Participant Rendering
    // ========================================

    function renderParticipants(participants) {

        elements.participants.replaceChildren();

        let myMoves = 0;
        let partnerMoves = 0;

        participants.forEach(participant => {

            const card =
                document.createElement("div");

            card.className =
                "challenge-player";

            const name =
                document.createElement("strong");

            name.textContent =
                participant.username +
                (
                    participant.is_current_user
                        ? " (You)"
                        : ""
                );

            const role =
                document.createElement("span");

            role.className =
                "challenge-player-role";

            role.textContent =
                participant.is_owner
                    ? "Host"
                    : "Partner";

            const invitation =
                document.createElement("span");

            invitation.className =
                "challenge-player-status";

            invitation.dataset.status =
                participant.invitation_status;

            invitation.textContent =
                participant.invitation_status;

            const moves =
                document.createElement("p");

            moves.textContent =
                `${participant.moves} moves`;

            card.append(
                name,
                role,
                invitation,
                moves
            );

            elements.participants.append(card);

            if (participant.is_current_user) {

                myMoves += Number(
                    participant.moves
                );

            } else {

                partnerMoves += Number(
                    participant.moves
                );
            }
        });

        elements.myMoves.textContent = myMoves;

        elements.partnerMoves.textContent =
            partnerMoves;
    }

    // ========================================
    // 4. Board Rendering
    // ========================================

    function showPlaceholder(message) {

        const placeholder =
            document.createElement("p");

        placeholder.className =
            "puzzle-placeholder";

        placeholder.textContent = message;

        elements.board.replaceChildren(
            placeholder
        );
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

    function renderBoard() {

        if (
            !currentState ||
            !Array.isArray(currentState.board)
        ) {

            showPlaceholder(
                "Accept the invitation to view the board."
            );

            return;
        }

        const board = puzzle.getBoard();

        const size = puzzle.size;

        const hadFocus =
            elements.board.contains(
                document.activeElement
            );

        elements.board.replaceChildren();

        elements.board.style.setProperty(
            "--board-size",
            size
        );

        elements.board.setAttribute(
            "aria-label",
            `${size} by ${size} shared sliding puzzle`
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

                blank.className =
                    "puzzle-blank";

                blank.setAttribute(
                    "aria-label",
                    "Empty space"
                );

                elements.board.append(blank);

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
                    currentState.image_mode
                )}")`;

            tile.style.backgroundSize =
                `${size * 100}% ${size * 100}%`;

            tile.style.backgroundPosition =
                `${column / (size - 1) * 100}% ` +
                `${row / (size - 1) * 100}%`;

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

            tile.append(number);

            tile.addEventListener(
                "focus",
                () => {

                    focusedIndex = index;

                    elements.board
                        .querySelectorAll(
                            ".puzzle-tile"
                        )
                        .forEach(button => {

                            button.tabIndex =
                                button === tile
                                    ? 0
                                    : -1;
                        });
                }
            );

            tile.addEventListener(
                "click",
                () => moveTile(index)
            );

            elements.board.append(tile);
        });

        updateControls();

        if (hadFocus) {

            focusTile(focusedIndex);
        }
    }

    // ========================================
    // 5. Authoritative Server State
    // ========================================

    function applyState(data) {

        if (
            !data ||
            Number(data.challenge_id) !== challengeId ||
            !Number.isInteger(data.state_version) ||
            data.state_version < 0 ||
            !Array.isArray(data.participants) ||
            ![3, 4, 6, 8, 10].includes(data.size) ||
            !allowedImages.includes(data.image_mode) ||
            !["open", "active", "done"].includes(
                data.status
            ) ||
            !["pending", "accepted", "declined"].includes(
                data.my_invitation_status
            ) ||
            !Number.isInteger(data.total_moves) ||
            data.total_moves < 0
        ) {

            throw new Error(
                "Invalid challenge state received."
            );
        }

        const previousState = currentState;

        /*
         * Never replace a newer state with
         * an older server response.
         */
        if (
            previousState &&
            data.state_version <
                previousState.state_version
        ) {

            throw new Error(
                "An outdated server response was received."
            );
        }

        const changed =
            !previousState ||
            data.state_version !==
                previousState.state_version ||
            data.status !== previousState.status ||
            data.my_invitation_status !==
                previousState.my_invitation_status;

        if (
            data.my_invitation_status === "accepted"
        ) {

            puzzle.setSize(data.size);

            puzzle.loadBoard(
                data.board,
                data.total_moves
            );

        } else if (data.board !== null) {

            throw new Error(
                "Unexpected board data for an invitation."
            );
        }

        currentState = data;

        uncertain = false;

        elements.moves.textContent =
            data.total_moves;

        elements.version.textContent =
            data.state_version;

        elements.size.textContent =
            `Board size: ${data.size} × ${data.size}`;

        elements.reference.hidden =
            data.my_invitation_status !== "accepted";

        if (!elements.reference.hidden) {

            elements.reference.src =
                imagePath(data.image_mode);
        }

        const declined = data.participants.some(
            participant =>
                participant.invitation_status ===
                    "declined"
        );

        elements.invitation.hidden =
            data.my_invitation_status !== "pending";

        if (declined) {

            elements.state.textContent =
                "Declined";

        } else {

            const labels = {
                open: "Waiting",
                active: "Active",
                done: "Completed"
            };

            elements.state.textContent =
                labels[data.status];
        }

        if (changed) {

            renderParticipants(data.participants);

            if (
                data.my_invitation_status ===
                    "accepted"
            ) {

                renderBoard();

            } else if (declined) {

                showPlaceholder(
                    "This invitation was declined."
                );

            } else {

                showPlaceholder(
                    "Accept the invitation to view the board."
                );
            }
        }

        elements.victory.hidden =
            data.status !== "done";

        if (data.status === "done") {

            elements.victoryDetails.textContent =
                `Your team completed the puzzle in ${
                    data.total_moves
                } moves.`;

            setMessage(
                "Challenge completed. " +
                "The result is saved on the server.",
                "success"
            );

        } else if (declined) {

            setMessage(
                "The challenge invitation was declined.",
                "warning"
            );

        } else if (data.status === "open") {

            setMessage(
                data.my_invitation_status === "pending"
                    ? "Accept the invitation to begin."
                    : "Waiting for your friend to accept."
            );

        } else if (changed) {

            setMessage(
                "Shared board synchronized.",
                "success"
            );
        }

        setConnection(
            "connected",
            "Connected · Server synchronized"
        );

        updateControls();
    }

    // ========================================
    // 6. Error Handling
    // ========================================

    function handleReadError(error) {

        uncertain = true;

        if (
            [401, 403, 404].includes(error.status)
        ) {

            terminalError = true;

            currentState = null;

            stopPolling();

            showPlaceholder(
                "Challenge unavailable."
            );

            elements.participants.replaceChildren();

            elements.reference.hidden = true;

            elements.invitation.hidden = true;

            elements.victory.hidden = true;

            elements.moves.textContent = "—";

            elements.version.textContent = "—";

            elements.myMoves.textContent = "—";

            elements.partnerMoves.textContent = "—";

            elements.state.textContent = "Unavailable";

            elements.size.textContent = "Board size: —";

            setConnection(
                "offline",
                "Access unavailable"
            );

        } else {

            setConnection(
                "offline",
                "Disconnected · Moves paused"
            );
        }

        setMessage(
            error.message,
            "error"
        );

        updateControls();
    }

    // ========================================
    // 7. Polling and Synchronization
    // ========================================

    function stopPolling() {

        if (pollTimer !== null) {

            clearTimeout(pollTimer);

            pollTimer = null;
        }
    }

    function shouldPoll() {

        if (
            stopped ||
            terminalError ||
            document.hidden
        ) {

            return false;
        }

        if (!currentState || uncertain) {

            return true;
        }

        if (currentState.status === "done") {

            return false;
        }

        return !currentState.participants.some(
            participant =>
                participant.invitation_status ===
                    "declined"
        );
    }

    function schedulePolling() {

        stopPolling();

        if (!shouldPoll()) {

            return;
        }

        pollTimer = setTimeout(
            async () => {

                pollTimer = null;

                if (!busy) {

                    await refreshState(false);

                } else {

                    schedulePolling();
                }
            },
            POLL_INTERVAL
        );
    }

    async function refreshState(manual = false) {

        if (
            busy ||
            stopped ||
            terminalError
        ) {

            return;
        }

        stopPolling();

        /*
         * Serialize GET and POST operations.
         * A poll cannot overwrite an in-flight move.
         */
        setBusy(true);

        const wasUncertain = uncertain;

        if (manual) {

            setMessage(
                "Refreshing shared puzzle..."
            );
        }

        try {

            const data = await getState();

            applyState(data);

            if (
                (manual || wasUncertain) &&
                data.status === "active"
            ) {

                setMessage(
                    "Shared board synchronized.",
                    "success"
                );
            }

        } catch (error) {

            handleReadError(error);

        } finally {

            setBusy(false);

            schedulePolling();
        }
    }

    // ========================================
    // 8. Move Submission
    // ========================================

    async function moveTile(index) {

        if (!canPlay()) {

            return;
        }

        if (!puzzle.canMove(index)) {

            setMessage(
                "Only tiles next to the empty space can move.",
                "warning"
            );

            return;
        }

        const submittedVersion =
            currentState.state_version;

        const previousBlank =
            puzzle.getBlankIndex();

        stopPolling();

        setBusy(true);

        setMessage("Submitting move...");

        try {

            /*
             * Do not modify the local puzzle
             * before server confirmation.
             */
            const data = await post(
                "move",
                {
                    tile_index: index,
                    state_version: submittedVersion
                }
            );

            focusedIndex = previousBlank;

            applyState(data);

            if (data.status !== "done") {

                setMessage(
                    "Move accepted by the server.",
                    "success"
                );
            }

        } catch (error) {

            /*
             * A failed response does not prove
             * that the database write failed.
             *
             * Recover the authoritative state
             * instead of retrying the same move.
             */
            uncertain = true;

            setConnection(
                "connecting",
                "Recovering server state..."
            );

            try {

                const data = await getState();

                applyState(data);

                if (data.status !== "done") {

                    if (error.status === 409) {

                        setMessage(
                            "Concurrent or outdated move rejected. " +
                            "The latest board has been loaded.",
                            "warning"
                        );

                    } else {

                        setMessage(
                            error.message +
                            " Server state refreshed. " +
                            "The move was not automatically retried.",
                            "warning"
                        );
                    }
                }

            } catch (recoveryError) {

                handleReadError(recoveryError);

                if (!terminalError) {

                    setMessage(
                        "Unable to verify the move. " +
                        "Moves are paused until synchronization succeeds.",
                        "error"
                    );
                }
            }

        } finally {

            setBusy(false);

            schedulePolling();
        }
    }

    // ========================================
    // 9. Invitation Actions
    // ========================================

    async function respondToInvitation(action) {

        if (
            busy ||
            uncertain ||
            terminalError ||
            !currentState ||
            currentState.my_invitation_status !==
                "pending"
        ) {

            return;
        }

        if (
            action === "decline" &&
            !window.confirm(
                "Decline this challenge invitation?"
            )
        ) {

            return;
        }

        stopPolling();

        setBusy(true);

        try {

            const data = await post(action);

            applyState(data);

            setMessage(
                data.message ||
                "Invitation updated.",
                "success"
            );

        } catch (error) {

            uncertain = true;

            try {

                const data = await getState();

                applyState(data);

                setMessage(
                    error.message +
                    " Server state refreshed.",
                    "warning"
                );

            } catch (recoveryError) {

                handleReadError(recoveryError);
            }

        } finally {

            setBusy(false);

            schedulePolling();
        }
    }

    // ========================================
    // 10. Keyboard Navigation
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

            if (
                !Object.hasOwn(
                    directions,
                    event.key
                ) ||
                !currentState ||
                !Array.isArray(currentState.board)
            ) {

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

            let row =
                Math.floor(index / size) + rowStep;

            let column =
                index % size + columnStep;

            while (
                row >= 0 &&
                row < size &&
                column >= 0 &&
                column < size
            ) {

                const nextIndex =
                    row * size + column;

                if (board[nextIndex] !== 0) {

                    focusTile(nextIndex);

                    return;
                }

                row += rowStep;

                column += columnStep;
            }
        }
    );

    // ========================================
    // 11. Page Events
    // ========================================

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

    elements.refresh.addEventListener(
        "click",
        () => refreshState(true)
    );

    elements.accept.addEventListener(
        "click",
        () => respondToInvitation("accept")
    );

    elements.decline.addEventListener(
        "click",
        () => respondToInvitation("decline")
    );

    document.addEventListener(
        "visibilitychange",
        () => {

            if (document.hidden) {

                stopPolling();

            } else if (!busy && !terminalError) {

                refreshState(false);
            }
        }
    );

    window.addEventListener(
        "pagehide",
        () => {

            stopped = true;

            stopPolling();
        }
    );

    window.addEventListener(
        "pageshow",
        event => {

            if (event.persisted) {

                stopped = false;

                refreshState(false);
            }
        }
    );

    // ========================================
    // 12. Initialization
    // ========================================

    refreshState(false);
});