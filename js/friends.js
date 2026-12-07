/*
 * Santa's Workshop
 * G5 Social & Collaborative Challenges
 * Developer: Yunxue Wu
 */

document.addEventListener("DOMContentLoaded", () => {
    "use strict";

    const FRIENDS_API = "api/friends.php";
    const CHALLENGES_API = "api/challenges.php";

    const csrfToken = document.querySelector(
        'meta[name="csrf-token"]'
    )?.content || "";

    const elements = {
        status: document.getElementById("social-status"),

        searchForm: document.getElementById(
            "friend-search-form"
        ),

        searchInput: document.getElementById(
            "friend-search"
        ),

        searchResults: document.getElementById(
            "search-results"
        ),

        refresh: document.getElementById(
            "refresh-social"
        ),

        acceptedFriends: document.getElementById(
            "accepted-friends"
        ),

        incomingFriends: document.getElementById(
            "incoming-friends"
        ),

        outgoingFriends: document.getElementById(
            "outgoing-friends"
        ),

        declinedFriends: document.getElementById(
            "declined-friends"
        ),

        friendCount: document.getElementById(
            "friend-count"
        ),

        incomingCount: document.getElementById(
            "incoming-count"
        ),

        activeCount: document.getElementById(
            "active-count"
        ),

        completedCount: document.getElementById(
            "completed-count"
        ),

        createSection: document.getElementById(
            "create-challenge-section"
        ),

        createForm: document.getElementById(
            "create-challenge-form"
        ),

        selectedFriendName: document.getElementById(
            "selected-friend-name"
        ),

        challengeSize: document.getElementById(
            "challenge-size"
        ),

        challengeImage: document.getElementById(
            "challenge-image"
        ),

        cancelChallenge: document.getElementById(
            "cancel-challenge"
        ),

        incomingChallenges: document.getElementById(
            "incoming-challenges"
        ),

        waitingChallenges: document.getElementById(
            "waiting-challenges"
        ),

        activeChallenges: document.getElementById(
            "active-challenges"
        ),

        completedChallenges: document.getElementById(
            "completed-challenges"
        ),

        declinedChallenges: document.getElementById(
            "declined-challenges"
        )
    };

    let busy = false;
    let selectedFriend = null;
    let lastSearch = "";

    /*
     * Display accessible status messages.
     */
    function setStatus(message, type = "info") {
        elements.status.textContent = message;

        elements.status.className =
            `social-status ${type}`;
    }

    /*
     * Prevent duplicate UI submissions.
     */
    function setBusy(value) {
        busy = value;

        document.querySelectorAll(
            ".social-page button"
        ).forEach(button => {
            button.disabled = value;
        });

        document.querySelectorAll(
            ".social-page input, .social-page select"
        ).forEach(input => {
            input.disabled = value;
        });
    }

    /*
     * API request with timeout and CSRF protection.
     */
    async function request(
        endpoint,
        method = "GET",
        body = null
    ) {
        const controller = new AbortController();

        const timeout = setTimeout(() => {
            controller.abort();
        }, 10000);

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
                endpoint,
                options
            );

            let result;

            try {
                result = await response.json();
            } catch (error) {
                if (error.name === "AbortError") {
                    throw error;
                }

                throw new Error(
                    "The server returned an invalid response."
                );
            }

            if (
                !response.ok ||
                result.ok !== true
            ) {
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
                    "Request timed out. Refresh to check the latest server state."
                );
            }

            throw error;

        } finally {
            clearTimeout(timeout);
        }
    }

    /*
     * Create DOM elements safely.
     * User-controlled text is never inserted as HTML.
     */
    function createElement(
        tag,
        className = "",
        text = ""
    ) {
        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== "") {
            element.textContent = text;
        }

        return element;
    }

    function createButton(
        label,
        handler,
        secondary = false
    ) {
        const button = createElement(
            "button",
            secondary
                ? "social-button secondary"
                : "social-button",
            label
        );

        button.type = "button";
        button.disabled = busy;

        button.addEventListener("click", handler);

        return button;
    }

    function createLink(label, href) {
        const link = createElement(
            "a",
            "social-button",
            label
        );

        link.href = href;

        return link;
    }

    function showEmpty(container, message) {
        container.replaceChildren(
            createElement(
                "p",
                "social-empty",
                message
            )
        );
    }

    /*
     * Reusable friend/challenge card.
     */
    function createCard(
        title,
        subtitle,
        icon = "👤"
    ) {
        const card = createElement(
            "div",
            "social-card"
        );

        const avatar = createElement(
            "div",
            "social-avatar",
            icon
        );

        avatar.setAttribute("aria-hidden", "true");

        const details = createElement(
            "div",
            "social-card-details"
        );

        const name = createElement(
            "strong",
            "",
            title
        );

        const description = createElement(
            "p",
            "",
            subtitle
        );

        details.append(name, description);

        const actions = createElement(
            "div",
            "social-card-actions"
        );

        card.append(
            avatar,
            details,
            actions
        );

        return {
            card,
            actions
        };
    }

    /*
     * Render accepted friends.
     */
    function renderAcceptedFriends(friends) {
        elements.acceptedFriends.replaceChildren();

        elements.friendCount.textContent =
            friends.length;

        if (friends.length === 0) {
            showEmpty(
                elements.acceptedFriends,
                "You do not have any friends yet."
            );

            return;
        }

        friends.forEach(friend => {
            const { card, actions } = createCard(
                friend.username,
                "Accepted friend",
                "🤝"
            );

            actions.append(
                createButton(
                    "Invite to Challenge",
                    () => selectFriend(friend)
                )
            );

            elements.acceptedFriends.append(card);
        });
    }

    /*
     * Render incoming friend requests.
     */
    function renderIncomingFriends(friends) {
        elements.incomingFriends.replaceChildren();

        elements.incomingCount.textContent =
            friends.length;

        if (friends.length === 0) {
            showEmpty(
                elements.incomingFriends,
                "No incoming friend requests."
            );

            return;
        }

        friends.forEach(friend => {
            const { card, actions } = createCard(
                friend.username,
                "Pending friend request",
                "📩"
            );

            actions.append(
                createButton(
                    "Accept",
                    () => respondToFriend(
                        friend.friendship_id,
                        "accept"
                    )
                ),

                createButton(
                    "Decline",
                    () => respondToFriend(
                        friend.friendship_id,
                        "decline"
                    ),
                    true
                )
            );

            elements.incomingFriends.append(card);
        });
    }

    /*
     * Render outgoing and declined requests.
     */
    function renderSimpleFriends(
        container,
        friends,
        description,
        emptyMessage
    ) {
        container.replaceChildren();

        if (friends.length === 0) {
            showEmpty(container, emptyMessage);
            return;
        }

        friends.forEach(friend => {
            const { card } = createCard(
                friend.username,
                description
            );

            container.append(card);
        });
    }

    /*
     * Load authoritative friendship state.
     */
    async function loadFriends() {
        const data = await request(
            `${FRIENDS_API}?action=list`
        );

        renderAcceptedFriends(data.friends);

        renderIncomingFriends(data.incoming);

        renderSimpleFriends(
            elements.outgoingFriends,
            data.outgoing,
            "Waiting for acceptance",
            "No outgoing friend requests."
        );

        renderSimpleFriends(
            elements.declinedFriends,
            data.declined,
            "Request declined",
            "No declined friend requests."
        );
    }

    /*
     * Search players.
     */
    async function searchFriends(query) {
        const data = await request(
            `${FRIENDS_API}?action=search&q=${
                encodeURIComponent(query)
            }`
        );

        lastSearch = query;

        elements.searchResults.replaceChildren();

        if (data.users.length === 0) {
            showEmpty(
                elements.searchResults,
                "No matching players found."
            );

            return;
        }

        const descriptions = {
            none: "Available to add",
            accepted: "Already your friend",
            incoming: "Sent you a friend request",
            outgoing: "Friend request pending",
            declined: "Friend request declined"
        };

        data.users.forEach(user => {
            const { card, actions } = createCard(
                user.username,
                descriptions[user.relationship] ||
                "Unknown relationship"
            );

            if (user.relationship === "none") {
                actions.append(
                    createButton(
                        "Add Friend",
                        () => sendFriendRequest(
                            user.user_id
                        )
                    )
                );

            } else if (
                user.relationship === "incoming"
            ) {
                actions.append(
                    createButton(
                        "Accept",
                        () => respondToFriend(
                            user.friendship_id,
                            "accept"
                        )
                    ),

                    createButton(
                        "Decline",
                        () => respondToFriend(
                            user.friendship_id,
                            "decline"
                        ),
                        true
                    )
                );

            } else if (
                user.relationship === "accepted"
            ) {
                actions.append(
                    createButton(
                        "Invite",
                        () => selectFriend(user)
                    )
                );
            }

            elements.searchResults.append(card);
        });
    }

    /*
     * Execute a mutation and read back server state.
     * Never automatically retry a POST request.
     */
    async function performAction(
        endpoint,
        body,
        fallbackMessage
    ) {
        if (busy) {
            return false;
        }

        setBusy(true);
        setStatus("Processing request...");

        let succeeded = false;

        try {
            const data = await request(
                endpoint,
                "POST",
                body
            );

            succeeded = true;

            try {
                await refreshAll();

                if (lastSearch) {
                    await searchFriends(lastSearch);
                }

                setStatus(
                    data.message || fallbackMessage,
                    "success"
                );

            } catch (refreshError) {
                setStatus(
                    "Request succeeded, but the latest state could not be loaded. Please refresh.",
                    "error"
                );
            }

        } catch (error) {
            setStatus(
                error.message,
                "error"
            );

            /*
             * A timeout may happen after a successful
             * database commit. Read back the state.
             */
            try {
                await refreshAll();

                if (lastSearch) {
                    await searchFriends(lastSearch);
                }
            } catch (refreshError) {
                // Preserve the original error message.
            }

        } finally {
            setBusy(false);
        }

        return succeeded;
    }

    function sendFriendRequest(targetId) {
        return performAction(
            FRIENDS_API,
            {
                action: "request",
                user_id: Number(targetId)
            },
            "Friend request sent."
        );
    }

    function respondToFriend(
        friendshipId,
        action
    ) {
        return performAction(
            FRIENDS_API,
            {
                action,
                friendship_id: Number(friendshipId)
            },
            "Friend request updated."
        );
    }

    /*
     * Select a friend for a new challenge.
     */
    function selectFriend(friend) {
        if (busy) {
            return;
        }

        selectedFriend = {
            user_id: Number(friend.user_id),
            username: friend.username
        };

        elements.selectedFriendName.textContent =
            selectedFriend.username;

        elements.createSection.hidden = false;

        elements.createSection.scrollIntoView({
            behavior: "auto",
            block: "start"
        });

        elements.challengeSize.focus();
    }

    function closeChallengeForm() {
        selectedFriend = null;

        elements.selectedFriendName.textContent = "";

        elements.createSection.hidden = true;
    }

    /*
     * Challenge creation.
     */
    async function createChallenge() {
        if (!selectedFriend || busy) {
            return;
        }

        const succeeded = await performAction(
            CHALLENGES_API,
            {
                action: "create",

                friend_id:
                    selectedFriend.user_id,

                size: Number(
                    elements.challengeSize.value
                ),

                image_mode:
                    elements.challengeImage.value
            },
            "Challenge invitation sent."
        );

        if (succeeded) {
            closeChallengeForm();

            elements.refresh.focus();
        }
    }

    /*
     * Challenge invitation response.
     */
    function respondToChallenge(
        challengeId,
        action
    ) {
        return performAction(
            CHALLENGES_API,
            {
                action,
                challenge_id: Number(challengeId)
            },
            "Challenge invitation updated."
        );
    }

    /*
     * Format a challenge card.
     */
    function challengeCard(challenge, category) {
        const title =
            `Challenge #${challenge.challenge_id}`;

        const description = [
            `Host: ${challenge.owner_username}`,
            `${challenge.size} × ${challenge.size}`,
            challenge.image_mode,
            `${challenge.total_moves} moves`
        ].join(" · ");

        const { card, actions } = createCard(
            title,
            description,
            category === "completed"
                ? "🏆"
                : "🧩"
        );

        if (category === "incoming") {
            actions.append(
                createButton(
                    "Accept",
                    () => respondToChallenge(
                        challenge.challenge_id,
                        "accept"
                    )
                ),

                createButton(
                    "Decline",
                    () => respondToChallenge(
                        challenge.challenge_id,
                        "decline"
                    ),
                    true
                )
            );

        } else if (
            category === "active" ||
            category === "completed"
        ) {
            actions.append(
                createLink(
                    category === "active"
                        ? "Join Challenge"
                        : "View Result",

                    `challenge.php?id=${
                        Number(challenge.challenge_id)
                    }`
                )
            );

        } else if (category === "waiting") {
            actions.append(
                createElement(
                    "span",
                    "social-tag",
                    "Waiting for friend"
                )
            );

        } else {
            actions.append(
                createElement(
                    "span",
                    "social-tag",
                    "Declined"
                )
            );
        }

        return card;
    }

    function renderChallenges(
        container,
        challenges,
        category,
        emptyMessage
    ) {
        container.replaceChildren();

        if (challenges.length === 0) {
            showEmpty(
                container,
                emptyMessage
            );

            return;
        }

        challenges.forEach(challenge => {
            container.append(
                challengeCard(
                    challenge,
                    category
                )
            );
        });
    }

    /*
     * Read challenge invitation status.
     * The API keeps declined challenges as open,
     * so inspect participants for the owner view.
     */
    async function normalizeWaitingChallenges(data) {
        const results = await Promise.all(
            data.waiting.map(async challenge => {
                try {
                    const detail = await request(
                        `${CHALLENGES_API}?action=status&challenge_id=${
                            challenge.challenge_id
                        }`
                    );

                    const declined =
                        detail.participants.some(
                            participant =>
                                participant.invitation_status
                                === "declined"
                        );

                    return {
                        challenge,
                        declined
                    };

                } catch (error) {
                    return {
                        challenge,
                        declined: false
                    };
                }
            })
        );

        data.waiting = [];

        results.forEach(result => {
            if (result.declined) {
                data.declined.push(
                    result.challenge
                );
            } else {
                data.waiting.push(
                    result.challenge
                );
            }
        });

        return data;
    }

    /*
     * Load authoritative challenge lists.
     */
    async function loadChallenges() {
        let data = await request(
            `${CHALLENGES_API}?action=list`
        );

        data = await normalizeWaitingChallenges(
            data
        );

        elements.activeCount.textContent =
            data.active.length;

        elements.completedCount.textContent =
            data.completed.length;

        renderChallenges(
            elements.incomingChallenges,
            data.incoming,
            "incoming",
            "No incoming challenge invitations."
        );

        renderChallenges(
            elements.waitingChallenges,
            data.waiting,
            "waiting",
            "No challenges waiting for acceptance."
        );

        renderChallenges(
            elements.activeChallenges,
            data.active,
            "active",
            "No active challenges."
        );

        renderChallenges(
            elements.completedChallenges,
            data.completed,
            "completed",
            "No completed challenges."
        );

        renderChallenges(
            elements.declinedChallenges,
            data.declined,
            "declined",
            "No declined challenges."
        );
    }

    /*
     * Refresh both services.
     */
    async function refreshAll() {
        const results = await Promise.allSettled([
            loadFriends(),
            loadChallenges()
        ]);

        const failed = results.find(
            result => result.status === "rejected"
        );

        if (failed) {
            throw failed.reason;
        }
    }

    /*
     * Event handlers.
     */
    elements.searchForm.addEventListener(
        "submit",
        async event => {
            event.preventDefault();

            if (busy) {
                return;
            }

            const query =
                elements.searchInput.value.trim();

            if (!query) {
                setStatus(
                    "Enter a username to search.",
                    "error"
                );

                return;
            }

            setBusy(true);

            try {
                await searchFriends(query);

                setStatus(
                    "Search completed.",
                    "success"
                );

            } catch (error) {
                setStatus(
                    error.message,
                    "error"
                );

            } finally {
                setBusy(false);
            }
        }
    );

    elements.refresh.addEventListener(
        "click",
        async () => {
            if (busy) {
                return;
            }

            setBusy(true);
            setStatus("Refreshing server state...");

            try {
                await refreshAll();

                if (lastSearch) {
                    await searchFriends(lastSearch);
                }

                setStatus(
                    "Friends and challenges are up to date.",
                    "success"
                );

            } catch (error) {
                setStatus(
                    error.message,
                    "error"
                );

            } finally {
                setBusy(false);
            }
        }
    );

    elements.createForm.addEventListener(
        "submit",
        event => {
            event.preventDefault();
            createChallenge();
        }
    );

    elements.cancelChallenge.addEventListener(
        "click",
        () => {
            closeChallengeForm();
            elements.refresh.focus();
        }
    );

    /*
     * Initial page load.
     */
    async function initialize() {
        setBusy(true);

        try {
            await refreshAll();

            setStatus(
                "Friends and challenges loaded.",
                "success"
            );

        } catch (error) {
            setStatus(
                error.message,
                "error"
            );

        } finally {
            setBusy(false);
        }
    }

    initialize();
});