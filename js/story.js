(function () {
    "use strict";

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    ).content;

    const $ = id => document.getElementById(id);

    let storyData = null;
    let busy = false;

    const chapterIcons = {
        intro: "🎅",
        forest: "🌲",
        castle: "🏰",
        forest_ending: "🦌",
        castle_ending: "💎"
    };

    const branchNames = {
        forest: "Enchanted Forest",
        castle: "Frozen Castle"
    };

    const imageNames = {
        santa: "Santa Claus",
        snowman: "Snowman",
        tree: "Christmas Tree"
    };

    const choiceDetails = {
        choose_forest: {
            icon: "🌲",
            description: "Explore the magical forest.",
            challenge: "3 × 3 Puzzle · Christmas Tree"
        },
        choose_castle: {
            icon: "🏰",
            description: "Discover the mysterious frozen castle.",
            challenge: "4 × 4 Puzzle · Snowman"
        },
        finish_forest: {
            icon: "🦌",
            description: "Follow the reindeer to find the star.",
            challenge: "Unlock the forest ending"
        },
        finish_castle: {
            icon: "💎",
            description: "Discover the power of the ice crystal.",
            challenge: "Unlock the castle ending"
        }
    };


    // Display status messages

    function showMessage(message, type = "info") {
        const element = $("story-message");

        element.textContent = message;
        element.className = "story-message " + type;
    }


    // Send requests to PHP API

    async function request(action, method = "GET", data = {}) {

        const controller = new AbortController();

        const timeout = setTimeout(
            () => controller.abort(),
            10000
        );

        const options = {
            method: method,
            credentials: "same-origin",
            cache: "no-store",
            signal: controller.signal
        };

        if (method === "POST") {
            options.headers = {
                "Content-Type": "application/json"
            };

            options.body = JSON.stringify({
                ...data,
                csrf_token: csrfToken
            });
        }

        try {

            const response = await fetch(
                "api/story.php?action=" +
                encodeURIComponent(action),
                options
            );

            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(
                    result.message || "Story request failed."
                );
            }

            return result.data;

        } catch (error) {

            if (error.name === "AbortError") {
                throw new Error(
                    "Request timed out. Please try again."
                );
            }

            throw error;

        } finally {
            clearTimeout(timeout);
        }
    }


    // Prevent duplicate requests

    function setBusy(value) {

        busy = value;

        $("start-story").disabled = value;
        $("restart-story").disabled = value;
        $("refresh-story").disabled = value;

        $("story-choices").setAttribute(
            "aria-busy",
            String(value)
        );

        document.querySelectorAll(
            "#story-choices button"
        ).forEach(button => {

            button.disabled =
                value ||
                button.dataset.available !== "true";
        });
    }


    // Show or hide sections

    function showPanel(id, visible) {
        $(id).hidden = !visible;
    }


    // Calculate story progress

    function calculateProgress(progress) {

        if (progress.story_completed) {
            return 100;
        }

        if (progress.chapter_code === "intro") {
            return 33;
        }

        if (progress.puzzle_completed) {
            return 85;
        }

        return 66;
    }


    // Create safe DOM elements

    function createElement(tag, className, text) {

        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== undefined) {
            element.textContent = text;
        }

        return element;
    }


    // Render available story choices

    function renderChoices(choices) {

        const container = $("story-choices");

        container.replaceChildren();

        showPanel(
            "story-choices-panel",
            choices.length > 0
        );

        choices.forEach(choice => {

            const details =
                choiceDetails[choice.choice_code] || {
                    icon: "⭐",
                    description: "",
                    challenge: ""
                };

            const card = createElement(
                "article",
                "story-choice-card"
            );

            if (!choice.available) {
                card.classList.add("locked");
            }

            const icon = createElement(
                "div",
                "story-choice-icon",
                details.icon
            );

            icon.setAttribute("aria-hidden", "true");

            const title = createElement(
                "h3",
                "",
                choice.choice_text
            );

            const description = createElement(
                "p",
                "",
                details.description
            );

            const challenge = createElement(
                "p",
                "story-challenge-label",
                details.challenge
            );

            const button = createElement(
                "button",
                "story-button",
                choice.available
                    ? "Choose This Path"
                    : "🔒 Locked"
            );

            button.type = "button";

            button.dataset.available =
                String(choice.available);

            button.disabled =
                busy || !choice.available;

            button.addEventListener("click", () => {
                chooseStory(choice.choice_code);
            });

            card.append(
                icon,
                title,
                description,
                challenge,
                button
            );

            if (!choice.available) {

                const reason = createElement(
                    "p",
                    "story-note",
                    choice.locked_reason ||
                    "This choice is unavailable."
                );

                card.appendChild(reason);
            }

            container.appendChild(card);
        });
    }


    // Render story progress and current chapter

    function renderStory(data) {

        storyData = data;

        showPanel(
            "story-start-panel",
            !data.started
        );

        showPanel(
            "story-progress-panel",
            data.started
        );

        showPanel(
            "story-chapter-panel",
            data.started
        );

        showPanel(
            "story-controls",
            data.started
        );

        if (!data.started || !data.progress) {

            showPanel("story-puzzle-panel", false);
            showPanel("story-choices-panel", false);
            showPanel("story-ending-panel", false);

            return;
        }

        const progress = data.progress;

        $("current-chapter").textContent =
            progress.title;

        $("selected-branch").textContent =
            branchNames[progress.selected_branch] ||
            "Not selected";

        $("story-status").textContent =
            progress.story_completed
                ? "Completed"
                : "In Progress";

        const percentage =
            calculateProgress(progress);

        $("story-progress").value = percentage;

        $("story-progress").textContent =
            percentage + "%";

        $("story-progress-text").textContent =
            percentage + "%";

        $("chapter-icon").textContent =
            chapterIcons[progress.chapter_code] ||
            "⭐";

        $("chapter-title").textContent =
            progress.title;

        $("chapter-narrative").textContent =
            progress.narrative;


        // Puzzle challenge

        const hasPuzzle =
            progress.required_board_size !== null &&
            !progress.story_completed;

        showPanel("story-puzzle-panel", hasPuzzle);

        if (hasPuzzle) {

            $("required-board-size").textContent =
                progress.required_board_size +
                " × " +
                progress.required_board_size;

            $("required-image-mode").textContent =
                imageNames[
                    progress.required_image_mode
                ] || progress.required_image_mode;

            $("puzzle-status").textContent =
                progress.puzzle_completed
                    ? "Completed"
                    : "Not completed";

            $("play-story-puzzle").disabled = true;

            $("puzzle-integration-note").textContent =
                progress.puzzle_completed
                    ? "Your next chapter is unlocked."
                    : "Story puzzle integration is coming soon.";
        }


        // Ending and choices

        showPanel(
            "story-ending-panel",
            progress.story_completed
        );

        renderChoices(data.choices || []);
    }


    // Read current story state

    async function loadStory() {

        if (busy) {
            return;
        }

        setBusy(true);

        showMessage(
            "Loading your Christmas adventure..."
        );

        try {

            const data = await request("status");

            renderStory(data);

            showMessage(
                data.started
                    ? "Your saved adventure has been loaded."
                    : "Ready to begin your Christmas adventure?",
                "success"
            );

        } catch (error) {

            showMessage(error.message, "error");

        } finally {

            setBusy(false);
        }
    }


    // Handle story changes

    async function changeStory(
        action,
        payload,
        successMessage
    ) {

        if (busy) {
            return;
        }

        setBusy(true);

        showMessage("Saving your adventure...");

        try {

            const data = await request(
                action,
                "POST",
                payload
            );

            renderStory(data);

            showMessage(
                successMessage,
                "success"
            );

            if (data.started) {
                $("chapter-title").focus();
            }

        } catch (error) {

            const message = error.message;

            // Read authoritative state after failure

            try {

                const latest = await request("status");

                renderStory(latest);

            } catch (refreshError) {

                storyData = null;

                showPanel("story-start-panel", false);
                showPanel("story-progress-panel", false);
                showPanel("story-chapter-panel", false);
                showPanel("story-puzzle-panel", false);
                showPanel("story-choices-panel", false);
                showPanel("story-ending-panel", false);
                showPanel("story-controls", false);

                showMessage(
                    message +
                    " Unable to refresh progress. Reload the page.",
                    "error"
                );

                return;
            }

            showMessage(message, "error");

        } finally {

            setBusy(false);
        }
    }


    // Start adventure

    function startStory() {

        changeStory(
            "start",
            {},
            "Your Christmas adventure has begun!"
        );
    }


    // Select a story branch

    function chooseStory(choiceCode) {

        if (!storyData || !storyData.progress) {
            return;
        }

        changeStory(
            "choose",
            {
                choice_code: choiceCode,
                state_version:
                    storyData.progress.state_version
            },
            "Your story choice has been saved."
        );
    }


    // Restart adventure

    function restartStory() {

        if (!storyData || !storyData.progress || busy) {
            return;
        }

        const confirmed = window.confirm(
            "Restart your Christmas adventure? " +
            "Your current story progress will be reset."
        );

        if (!confirmed) {
            return;
        }

        changeStory(
            "restart",
            {
                state_version:
                    storyData.progress.state_version
            },
            "Your adventure has been restarted."
        );
    }


    // Register event listeners

    $("start-story").addEventListener(
        "click",
        startStory
    );

    $("restart-story").addEventListener(
        "click",
        restartStory
    );

    $("refresh-story").addEventListener(
        "click",
        loadStory
    );


    // Initialize story page

    loadStory();

})();