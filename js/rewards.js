// Santa's Workshop - Graduate G2 Gift System
// Author: Yalin Zhang

(function () {

    "use strict";

    const API = "api/rewards.php";

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    ).content;

    const giftGrid =
        document.getElementById("gift-grid");

    const giftMessage =
        document.getElementById("gift-message");

    const giftFilter =
        document.getElementById("gift-filter");

    const refreshButton =
        document.getElementById("refresh-gifts");

    const playerSelect =
        document.getElementById("player-select");

    const compareButton =
        document.getElementById("compare-button");

    const comparisonForm =
        document.getElementById("comparison-form");

    const comparisonResult =
        document.getElementById("comparison-result");

    const comparisonMessage =
        document.getElementById("comparison-message");

    let gifts = [];

    let busy = false;

    let collectionLoaded = false;

    let comparing = false;

    // ================================
    // 1. API Request Helper
    // ================================

    async function request(action, options = {}) {

        const params = new URLSearchParams({
            action: action
        });

        if (options.playerId !== undefined) {

            params.set(
                "player_id",
                String(options.playerId)
            );
        }

        const controller = new AbortController();

        const timeout = setTimeout(function () {
            controller.abort();
        }, 10000);

        const config = {

            method: options.method || "GET",

            credentials: "same-origin",

            cache: "no-store",

            signal: controller.signal,

            headers: {
                "Accept": "application/json"
            }
        };

        if (config.method === "POST") {

            config.headers["Content-Type"] =
                "application/json";

            config.body = JSON.stringify({

                ...options.data,

                csrf_token: csrfToken
            });
        }

        try {

            const response = await fetch(
                API + "?" + params.toString(),
                config
            );

            let result;

            try {

                result = await response.json();

            } catch (error) {

                throw new Error(
                    "Invalid response from the server."
                );
            }

            if (!response.ok || !result.success) {

                throw new Error(
                    result.message || "Request failed."
                );
            }

            return result.data;

        } catch (error) {

            if (error.name === "AbortError") {

                throw new Error(
                    "Request timed out. Refresh to check the current state."
                );
            }

            throw error;

        } finally {

            clearTimeout(timeout);
        }
    }

    // ================================
    // 2. Safe DOM Element Creation
    // ================================

    function createElement(tag, className, text) {

        const element =
            document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== undefined) {
            element.textContent = text;
        }

        return element;
    }

    function showMessage(message, type = "") {

        giftMessage.textContent = message;

        giftMessage.className = "gift-message";

        if (type === "error") {

            giftMessage.classList.add(
                "error-message"
            );

        } else if (type === "success") {

            giftMessage.classList.add(
                "success-message"
            );
        }
    }

    // ================================
    // 3. Update Collection Statistics
    // ================================

    function updateStatistics(data) {

        document.getElementById(
            "total-gifts"
        ).textContent = data.total;

        document.getElementById(
            "unlocked-gifts"
        ).textContent = data.unlocked;

        document.getElementById(
            "locked-gifts"
        ).textContent = data.locked;

        document.getElementById(
            "shared-gifts"
        ).textContent = data.shared;

        const progress =
            document.getElementById("gift-progress");

        progress.value = data.progress;

        progress.textContent =
            data.progress + "%";

        document.getElementById(
            "progress-text"
        ).textContent =
            data.progress + "% of gifts collected";
    }

    // ================================
    // 4. Create Gift Cards
    // ================================

    function createGiftCard(gift) {

        const card = createElement(
            "article",
            "gift-card"
        );

        card.classList.add(
            gift.unlocked
                ? "gift-unlocked"
                : "gift-locked"
        );

        const icon = createElement(
            "div",
            "gift-icon",
            gift.unlocked ? gift.icon : "🔒"
        );

        icon.setAttribute("aria-hidden", "true");

        const title = createElement(
            "h3",
            "",
            gift.gift_name
        );

        const description = createElement(
            "p",
            "gift-description",
            gift.description
        );

        const status = createElement(
            "p",
            gift.unlocked
                ? "gift-status unlocked-status"
                : "gift-status locked-status",
            gift.unlocked
                ? "✓ Unlocked"
                : "🔒 Locked"
        );

        card.append(
            icon,
            title,
            description,
            status
        );

        if (gift.unlocked) {

            const earnedDate = createElement(
                "p",
                "gift-date",
                "Earned: " + gift.earned_at
            );

            const sharingStatus = createElement(
                "p",
                "gift-sharing-status",
                gift.shared
                    ? "🌟 Publicly Shared"
                    : "Private Collection"
            );

            const button = createElement(
                "button",
                gift.shared
                    ? "button-secondary"
                    : "",
                gift.shared
                    ? "Unshare Gift"
                    : "Share Gift"
            );

            button.type = "button";

            button.disabled = busy;

            button.setAttribute(
                "aria-label",
                (gift.shared ? "Unshare " : "Share ") +
                gift.gift_name
            );

            button.dataset.giftId =
                String(gift.user_gift_id);

            button.addEventListener(
                "click",
                function () {
                    changeSharing(gift);
                }
            );

            card.append(
                earnedDate,
                sharingStatus,
                button
            );

        } else {

            const lockedLabel = createElement(
                "span",
                "coming-soon",
                "Not Yet Earned"
            );

            card.appendChild(lockedLabel);
        }

        return card;
    }

    // ================================
    // 5. Render and Filter Gifts
    // ================================

    function renderGifts() {

        giftGrid.replaceChildren();

        if (!collectionLoaded) {

            giftGrid.appendChild(
                createElement(
                    "p",
                    "empty-state",
                    "Collection unavailable. Please refresh."
                )
            );

            return;
        }

        const filter = giftFilter.value;

        const filteredGifts = gifts.filter(
            function (gift) {

                if (filter === "unlocked") {
                    return gift.unlocked;
                }

                if (filter === "locked") {
                    return !gift.unlocked;
                }

                if (filter === "shared") {
                    return gift.shared;
                }

                return true;
            }
        );

        if (filteredGifts.length === 0) {

            giftGrid.appendChild(
                createElement(
                    "p",
                    "empty-state",
                    "No gifts match this filter."
                )
            );

            return;
        }

        const fragment =
            document.createDocumentFragment();

        filteredGifts.forEach(function (gift) {

            fragment.appendChild(
                createGiftCard(gift)
            );
        });

        giftGrid.appendChild(fragment);
    }

    // ================================
    // 6. Load Gift Collection
    // ================================

    async function loadCollection() {

        const data = await request("list");

        gifts = data.gifts;

        collectionLoaded = true;

        updateStatistics(data);

        renderGifts();
    }

    function setBusy(value) {

        busy = value;

        refreshButton.disabled = value;

        giftFilter.disabled = value;

        giftGrid.setAttribute(
            "aria-busy",
            value ? "true" : "false"
        );

        giftGrid.querySelectorAll("button")
            .forEach(function (button) {
                button.disabled = value;
            });
    }

    async function refreshCollection() {

        if (busy) {
            return;
        }

        setBusy(true);

        showMessage("Loading gift collection...");

        try {

            await loadCollection();

            showMessage(
                "Your gift collection is up to date.",
                "success"
            );

        } catch (error) {

            collectionLoaded = false;

            renderGifts();

            showMessage(error.message, "error");

        } finally {

            setBusy(false);
        }
    }

    // ================================
    // 7. Share or Unshare Gifts
    // ================================

    async function changeSharing(gift) {

        if (busy || !gift.unlocked) {
            return;
        }

        setBusy(true);

        const action =
            gift.shared ? "unshare" : "share";

        try {

            await request(action, {

                method: "POST",

                data: {
                    user_gift_id: gift.user_gift_id
                }
            });

            // Read authoritative state from MySQL
            await loadCollection();

            showMessage(

                action === "share"
                    ? "Gift shared successfully!"
                    : "Gift sharing removed successfully!",

                "success"
            );

        } catch (error) {

            const message = error.message;

            // Reconcile state after a failed or timed-out request
            try {

                await loadCollection();

            } catch (refreshError) {

                collectionLoaded = false;

                renderGifts();
            }

            showMessage(message, "error");

        } finally {

            setBusy(false);

            // Restore keyboard focus after re-rendering
            const replacement = giftGrid.querySelector(
                '[data-gift-id="' +
                gift.user_gift_id +
                '"]'
            );

            if (replacement) {

                replacement.focus();

            } else {

                giftFilter.focus();
            }
        }
    }

    // ================================
    // 8. Load Other Players
    // ================================

    async function loadPlayers() {

        playerSelect.disabled = true;

        compareButton.disabled = true;

        try {

            const data = await request("players");

            playerSelect.replaceChildren();

            const placeholder = createElement(
                "option",
                "",
                "Choose another player"
            );

            placeholder.value = "";

            playerSelect.appendChild(placeholder);

            data.players.forEach(function (player) {

                const option = createElement(

                    "option",

                    "",

                    player.display_name +
                    " (@" + player.username + ")"
                );

                option.value =
                    String(player.user_id);

                playerSelect.appendChild(option);
            });

            if (data.players.length === 0) {

                placeholder.textContent =
                    "No other players available";

                comparisonMessage.textContent =
                    "Register another account to test gift comparison.";

                return;
            }

            playerSelect.disabled = false;

        } catch (error) {

            playerSelect.replaceChildren();

            const option = createElement(
                "option",
                "",
                "Players unavailable"
            );

            option.value = "";

            playerSelect.appendChild(option);

            comparisonMessage.textContent =
                error.message;
        }
    }

    // ================================
    // 9. Render Gift Comparison
    // ================================

    function createComparisonColumn(
        title,
        count,
        items
    ) {

        const column = createElement(
            "div",
            "comparison-column"
        );

        column.appendChild(
            createElement("h3", "", title)
        );

        column.appendChild(
            createElement(
                "p",
                "comparison-count",
                String(count)
            )
        );

        if (items.length === 0) {

            column.appendChild(
                createElement(
                    "p",
                    "empty-state",
                    "No gifts to display."
                )
            );

            return column;
        }

        const list = createElement(
            "ul",
            "comparison-gift-list"
        );

        items.forEach(function (gift) {

            const item = createElement(

                "li",

                "",

                gift.icon + " " + gift.gift_name
            );

            list.appendChild(item);
        });

        column.appendChild(list);

        return column;
    }

    function renderComparison(data) {

        comparisonResult.replaceChildren();

        const myUnlockedGifts =
            data.my_gifts.filter(function (gift) {

                return gift.unlocked;
            });

        const myColumn = createComparisonColumn(

            "My Unlocked Gifts",

            data.my_unlocked_count,

            myUnlockedGifts
        );

        const otherColumn = createComparisonColumn(

            data.player_name + "'s Shared Gifts",

            data.player_shared_count,

            data.player_gifts
        );

        comparisonResult.append(
            myColumn,
            otherColumn
        );

        const note = createElement(

            "p",

            "comparison-note",

            "Only publicly shared gifts from the other player are displayed. Their private collection is not included."
        );

        comparisonResult.appendChild(note);
    }

    // ================================
    // 10. Compare Players
    // ================================

    async function comparePlayers(event) {

        event.preventDefault();

        if (comparing || !playerSelect.value) {
            return;
        }

        comparing = true;

        compareButton.disabled = true;

        playerSelect.disabled = true;

        comparisonResult.replaceChildren();

        comparisonMessage.textContent =
            "Loading comparison...";

        try {

            const data = await request(
                "compare",
                {
                    playerId: playerSelect.value
                }
            );

            renderComparison(data);

            comparisonMessage.textContent =
                "Comparison loaded successfully.";

        } catch (error) {

            comparisonMessage.textContent =
                error.message;

        } finally {

            comparing = false;

            playerSelect.disabled = false;

            compareButton.disabled =
                !playerSelect.value;
        }
    }

    // ================================
    // 11. Event Listeners
    // ================================

    giftFilter.addEventListener(
        "change",
        renderGifts
    );

    refreshButton.addEventListener(
        "click",
        refreshCollection
    );

    playerSelect.addEventListener(
        "change",
        function () {

            compareButton.disabled =
                !playerSelect.value;

            comparisonResult.replaceChildren();

            comparisonMessage.textContent = "";
        }
    );

    comparisonForm.addEventListener(
        "submit",
        comparePlayers
    );

    // ================================
    // 12. Initialize Page
    // ================================

    refreshCollection();

    loadPlayers();

})();