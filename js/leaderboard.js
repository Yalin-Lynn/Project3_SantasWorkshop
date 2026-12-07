"use strict";

document.addEventListener("DOMContentLoaded", () => {

    const API = "api/scores.php";

    const $ = id => document.getElementById(id);

    const elements = {
        size: $("filter-size"),
        difficulty: $("filter-difficulty"),
        assistance: $("filter-assistance"),
        refresh: $("refresh-leaderboard"),
        body: $("leaderboard-body"),
        status: $("leaderboard-status"),
        count: $("ranking-count"),
        category: $("ranking-category"),
        bestMoves: $("best-moves"),
        bestTime: $("best-time"),
        personalRank: $("personal-rank"),
        bestMessage: $("personal-best-message")
    };

    let activeController = null;
    let requestVersion = 0;

    // ========================================
    // Utility functions
    // ========================================

    function capitalize(value) {

        const text = String(value);

        return text.charAt(0).toUpperCase()
            + text.slice(1);
    }

    function formatTime(seconds) {

        seconds = Math.max(
            0,
            Math.floor(Number(seconds) || 0)
        );

        const minutes = Math.floor(seconds / 60);

        const remaining = seconds % 60;

        return String(minutes).padStart(2, "0")
            + ":"
            + String(remaining).padStart(2, "0");
    }

    function formatDate(value) {

        if (!value) {
            return "—";
        }

        return String(value).slice(0, 10);
    }

    function setStatus(message, type = "info") {

        elements.status.textContent = message;

        elements.status.dataset.type = type;
    }

    function getFilters() {

        return {
            size: elements.size.value,
            difficulty: elements.difficulty.value,
            assistance: elements.assistance.value
        };
    }

    function updateCategory(filters) {

        elements.category.textContent =
            `${filters.size} × ${filters.size} · ` +
            `${capitalize(filters.difficulty)} · ` +
            capitalize(filters.assistance);
    }

    // ========================================
    // API communication
    // ========================================

    async function fetchScores(filters, signal) {

        const url = new URL(
            API,
            window.location.href
        );

        Object.entries(filters)
            .forEach(([key, value]) => {

                url.searchParams.set(key, value);
            });

        const response = await fetch(
            url.toString(),
            {
                method: "GET",
                credentials: "same-origin",
                cache: "no-store",
                signal,
                headers: {
                    "Accept": "application/json"
                }
            }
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

            throw new Error(
                result.error ||
                result.message ||
                "Unable to load rankings."
            );
        }

        if (
            !result.data ||
            !Array.isArray(result.data.scores)
        ) {

            throw new Error(
                "Invalid leaderboard data."
            );
        }

        return result.data;
    }

    // ========================================
    // Table rendering
    // ========================================

    function createCell(value, className = "") {

        const cell = document.createElement("td");

        cell.textContent = String(value);

        if (className) {

            cell.className = className;
        }

        return cell;
    }

    function showTableMessage(message) {

        elements.body.replaceChildren();

        const row = document.createElement("tr");

        const cell = document.createElement("td");

        cell.colSpan = 5;

        cell.className = "leaderboard-empty";

        cell.textContent = message;

        row.appendChild(cell);

        elements.body.appendChild(row);
    }

    function rankLabel(rank) {

        switch (Number(rank)) {

            case 1:
                return "🥇 1";

            case 2:
                return "🥈 2";

            case 3:
                return "🥉 3";

            default:
                return String(rank);
        }
    }

    function renderScores(scores) {

        elements.body.replaceChildren();

        elements.count.textContent =
            `${scores.length} ${
                scores.length === 1
                    ? "result"
                    : "results"
            }`;

        if (scores.length === 0) {

            showTableMessage(
                "No completed games in this category yet."
            );

            return;
        }

        const fragment =
            document.createDocumentFragment();

        scores.forEach(score => {

            const row =
                document.createElement("tr");

            if (score.is_current_user === true) {

                row.classList.add("current-player");
            }

            if (Number(score.rank) <= 3) {

                row.classList.add("top-player");
            }

            const rank = createCell(
                rankLabel(score.rank),
                "rank-cell"
            );

            const player =
                document.createElement("td");

            const username =
                document.createElement("span");

            username.textContent =
                score.username;

            player.appendChild(username);

            if (score.is_current_user === true) {

                const you =
                    document.createElement("span");

                you.className = "you-label";

                you.textContent = "You";

                player.appendChild(you);
            }

            const moves = createCell(
                score.moves,
                "numeric-cell"
            );

            const time = createCell(
                formatTime(score.elapsed_seconds),
                "numeric-cell"
            );

            const date = createCell(
                formatDate(score.created_at)
            );

            row.append(
                rank,
                player,
                moves,
                time,
                date
            );

            fragment.appendChild(row);
        });

        elements.body.appendChild(fragment);
    }

    // ========================================
    // Personal best
    // ========================================

    function clearPersonalBest(message) {

        elements.bestMoves.textContent = "—";

        elements.bestTime.textContent = "—";

        elements.personalRank.textContent = "—";

        elements.bestMessage.textContent = message;
    }

    function renderPersonalBest(best, scores) {

        if (!best) {

            clearPersonalBest(
                "Complete a puzzle in this category " +
                "to establish your personal best."
            );

            return;
        }

        elements.bestMoves.textContent =
            best.moves;

        elements.bestTime.textContent =
            formatTime(best.elapsed_seconds);

        const currentPlayer = scores.find(
            score => score.is_current_user === true
        );

        if (currentPlayer) {

            elements.personalRank.textContent =
                `#${currentPlayer.rank}`;

        } else {

            elements.personalRank.textContent =
                "Outside Top 50";
        }

        elements.bestMessage.textContent =
            `Personal best recorded on ${
                formatDate(best.created_at)
            }. Time refers to your best-ranked game.`;
    }

    // ========================================
    // Load leaderboard
    // ========================================

    async function loadLeaderboard() {

        // Cancel an older request when filters change.

        if (activeController) {

            activeController.abort();
        }

        const version = ++requestVersion;

        const controller = new AbortController();

        activeController = controller;

        const filters = getFilters();

        let timedOut = false;

        const timeout = setTimeout(() => {

            timedOut = true;

            controller.abort();

        }, 10000);

        elements.refresh.disabled = true;

        elements.refresh.textContent =
            "Loading...";

        elements.body.setAttribute(
            "aria-busy",
            "true"
        );

        elements.count.textContent = "—";

        updateCategory(filters);

        clearPersonalBest(
            "Loading personal best..."
        );

        showTableMessage(
            "Loading rankings..."
        );

        setStatus(
            "Retrieving leaderboard..."
        );

        try {

            const data = await fetchScores(
                filters,
                controller.signal
            );

            // Ignore responses from older requests.

            if (version !== requestVersion) {

                return;
            }

            renderScores(data.scores);

            renderPersonalBest(
                data.personal_best,
                data.scores
            );

            if (data.scores.length === 0) {

                setStatus(
                    "No completed games found. " +
                    "Be the first to set a record!"
                );

            } else {

                setStatus(
                    "Leaderboard updated successfully.",
                    "success"
                );
            }

        } catch (error) {

            if (version !== requestVersion) {

                return;
            }

            const message = timedOut
                ? "Request timed out. Please try again."
                : error.message;

            elements.count.textContent =
                "Unavailable";

            showTableMessage(
                "Unable to load leaderboard."
            );

            clearPersonalBest(
                "Personal best is temporarily unavailable."
            );

            setStatus(
                message,
                "error"
            );

        } finally {

            clearTimeout(timeout);

            if (version === requestVersion) {

                activeController = null;

                elements.refresh.disabled = false;

                elements.refresh.textContent =
                    "Refresh Rankings";

                elements.body.setAttribute(
                    "aria-busy",
                    "false"
                );
            }
        }
    }

    // ========================================
    // Event listeners
    // ========================================

    elements.size.addEventListener(
        "change",
        loadLeaderboard
    );

    elements.difficulty.addEventListener(
        "change",
        loadLeaderboard
    );

    elements.assistance.addEventListener(
        "change",
        loadLeaderboard
    );

    elements.refresh.addEventListener(
        "click",
        loadLeaderboard
    );

    // ========================================
    // Initialization
    // ========================================

    loadLeaderboard();
});