"use strict";

class MagicSystem {

    constructor(csrfToken) {

        this.api = "api/magic.php";
        this.csrfToken = csrfToken;

        this.balance = 0;
        this.status = null;
        this.busy = false;

        this.effectTimer = null;
        this.activeHint = null;
        this.activePreview = null;
    }

    // ========================================
    // Generate unique request ID
    // ========================================

    createRequestId() {

        if (
            window.crypto &&
            typeof window.crypto.randomUUID === "function"
        ) {
            return window.crypto.randomUUID();
        }

        const bytes = new Uint8Array(16);

        window.crypto.getRandomValues(bytes);

        return Array.from(
            bytes,
            byte => byte.toString(16).padStart(2, "0")
        ).join("");
    }

    // ========================================
    // API communication
    // ========================================

    async request(
        method = "GET",
        parameters = {},
        body = null
    ) {

        const url = new URL(
            this.api,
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
                csrf_token: this.csrfToken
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
                    "Invalid response from magic service."
                );
            }

            if (
                !response.ok ||
                result.ok !== true
            ) {

                const error = new Error(
                    result.error ||
                    result.message ||
                    "Magic request failed."
                );

                error.status = response.status;

                throw error;
            }

            return result.data;

        } catch (error) {

            if (error.name === "AbortError") {

                throw new Error(
                    "Magic request timed out. " +
                    "Refresh the game state before retrying."
                );
            }

            throw error;

        } finally {

            clearTimeout(timeout);
        }
    }

    // ========================================
    // Update local display state
    // ========================================

    updateStatus(data) {

        if (
            !data ||
            !Number.isInteger(data.balance) ||
            data.balance < 0
        ) {

            throw new Error(
                "Invalid magic balance response."
            );
        }

        this.balance = data.balance;

        this.status = data;

        return data;
    }

    // ========================================
    // Read balance
    // ========================================

    async loadBalance() {

        const data = await this.request();

        return this.updateStatus(data);
    }

    // ========================================
    // Read current game assistance status
    // ========================================

    async loadStatus(runId) {

        if (!runId) {
            return await this.loadBalance();
        }

        const data = await this.request(
            "GET",
            {
                run_id: runId
            }
        );

        return this.updateStatus(data);
    }

    // ========================================
    // Check whether assistance is available
    // ========================================

    canUse(action) {

        if (
            this.busy ||
            !this.status ||
            this.status.run_status !== "playing"
        ) {
            return false;
        }

        if (action === "hint") {

            return this.balance >= 1 &&
                Number(this.status.hint_remaining) > 0;
        }

        if (action === "preview") {

            return this.balance >= 2 &&
                Number(this.status.preview_remaining) > 0;
        }

        return false;
    }

    // ========================================
    // Spend magic points
    // ========================================

    async spend(
        action,
        runId,
        stateVersion
    ) {

        if (
            !["hint", "preview"].includes(action)
        ) {

            throw new Error(
                "Invalid magic action."
            );
        }

        if (
            typeof runId !== "string" ||
            runId.length === 0
        ) {

            throw new Error(
                "Invalid game session."
            );
        }

        if (
            !Number.isInteger(stateVersion) ||
            stateVersion < 0
        ) {

            throw new Error(
                "Invalid game state version."
            );
        }

        if (this.busy) {

            throw new Error(
                "A magic request is already in progress."
            );
        }

        if (
            !this.status ||
            this.status.run_id !== runId ||
            this.status.state_version !== stateVersion
        ) {

            throw new Error(
                "Magic status is outdated. Refresh first."
            );
        }

        if (!this.canUse(action)) {

            throw new Error(
                "Not enough magic points or " +
                "assistance limit reached."
            );
        }

        this.busy = true;

        const requestId =
            this.createRequestId();

        try {

            const data = await this.request(
                "POST",
                {},
                {
                    action,
                    run_id: runId,
                    request_id: requestId,
                    state_version: stateVersion
                }
            );

            return this.updateStatus(data);

        } catch (error) {

            // Do not automatically repeat a spend.
            // The server may already have committed it.

            this.status = null;

            throw error;

        } finally {

            this.busy = false;
        }
    }

    // ========================================
    // Remove existing assistance effects
    // ========================================

    clearEffects() {

        if (this.effectTimer !== null) {

            clearTimeout(this.effectTimer);

            this.effectTimer = null;
        }

        if (this.activeHint) {

            this.activeHint.classList.remove(
                "magic-hint"
            );

            this.activeHint = null;
        }

        if (this.activePreview) {

            this.activePreview.hidden = true;

            this.activePreview = null;
        }
    }

    // ========================================
    // Display a temporary tile hint
    // ========================================

    showHint(
        boardElement,
        hintIndex,
        durationSeconds
    ) {

        this.clearEffects();

        if (
            !Number.isInteger(hintIndex) ||
            hintIndex < 0
        ) {

            throw new Error(
                "Invalid hint position."
            );
        }

        const tile = boardElement.querySelector(
            `.puzzle-tile[data-index="${hintIndex}"]`
        );

        if (!tile) {

            throw new Error(
                "Hint tile is unavailable."
            );
        }

        const seconds = Math.max(
            1,
            Math.min(
                10,
                Number(durationSeconds) || 3
            )
        );

        tile.classList.add("magic-hint");

        this.activeHint = tile;

        this.effectTimer = setTimeout(() => {

            this.clearEffects();

        }, seconds * 1000);
    }

    // ========================================
    // Display a temporary picture preview
    // ========================================

    showPreview(
        overlayElement,
        durationSeconds
    ) {

        this.clearEffects();

        const seconds = Math.max(
            1,
            Math.min(
                10,
                Number(durationSeconds) || 5
            )
        );

        overlayElement.hidden = false;

        this.activePreview = overlayElement;

        this.effectTimer = setTimeout(() => {

            this.clearEffects();

        }, seconds * 1000);
    }

    // ========================================
    // Display helpers
    // ========================================

    getBalance() {

        return this.balance;
    }

    getHintRemaining() {

        return Number(
            this.status?.hint_remaining ?? 0
        );
    }

    getPreviewRemaining() {

        return Number(
            this.status?.preview_remaining ?? 0
        );
    }

    isAssisted() {

        return Boolean(
            this.status?.assistance_used
        );
    }

    isBusy() {

        return this.busy;
    }

    destroy() {

        this.clearEffects();

        this.status = null;
    }
}

window.MagicSystem = MagicSystem;