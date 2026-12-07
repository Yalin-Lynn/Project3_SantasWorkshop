// Santa's Workshop - Advanced Themes
// Author: Yalin Zhang

(function () {

    "use strict";

    const root = document.documentElement;

    const savedTheme =
        root.dataset.theme === "night" ? "night" : "day";

// Support both PHP boolean attribute formats
function isEnabled(value) {
    return value === "true" || value === "1";
}

const autoTheme =
    isEnabled(root.dataset.autoTheme);

const reducedMotion =
    isEnabled(root.dataset.reducedMotion);

// Normalize attributes for consistent CSS behavior
root.dataset.autoTheme =
    autoTheme ? "true" : "false";

root.dataset.reducedMotion =
    reducedMotion ? "true" : "false";

    const systemMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)"
    );

    let snowContainer = null;

    // Determine the theme using local device time
    function getAutomaticTheme() {

        const hour = new Date().getHours();

        return hour >= 7 && hour < 19
            ? "day"
            : "night";
    }

    // Automatic theme takes priority over manual theme
    function applyTheme() {

        const effectiveTheme = autoTheme
            ? getAutomaticTheme()
            : savedTheme;

        root.dataset.theme = effectiveTheme;

        const themeLabel =
            document.getElementById("active-theme");

        if (themeLabel) {

            const name = effectiveTheme === "night"
                ? "Night"
                : "Day";

            themeLabel.textContent = autoTheme
                ? name + " (Automatic)"
                : name;
        }
    }

    // Remove existing snowflakes
    function removeSnow() {

        if (snowContainer) {
            snowContainer.remove();
            snowContainer = null;
        }
    }

    // Create lightweight decorative snow animation
    function createSnow() {

        if (snowContainer) {
            return;
        }

        snowContainer = document.createElement("div");

        snowContainer.className = "snow-container";

        snowContainer.setAttribute(
            "aria-hidden",
            "true"
        );

        const fragment = document.createDocumentFragment();

        const snowflakeCount = 18;

        for (let i = 0; i < snowflakeCount; i++) {

            const snowflake =
                document.createElement("span");

            snowflake.className = "snowflake";

            snowflake.textContent = "❄";

            snowflake.style.left =
                Math.random() * 100 + "%";

            snowflake.style.fontSize =
                10 + Math.random() * 12 + "px";

            snowflake.style.animationDuration =
                8 + Math.random() * 10 + "s";

            snowflake.style.animationDelay =
                -Math.random() * 15 + "s";

            snowflake.style.opacity =
                0.3 + Math.random() * 0.5;

            fragment.appendChild(snowflake);
        }

        snowContainer.appendChild(fragment);

        document.body.appendChild(snowContainer);
    }

    // User or operating system can disable animations
    function applyMotionSettings() {

        const shouldReduce =
            reducedMotion || systemMotion.matches;

        root.dataset.reducedMotion =
            shouldReduce ? "true" : "false";

        if (shouldReduce) {
            removeSnow();
        } else {
            createSnow();
        }

        const motionLabel =
            document.getElementById("active-motion");

        if (motionLabel) {

            motionLabel.textContent = shouldReduce
                ? "Enabled"
                : "Disabled";
        }
    }

    function initializeThemes() {

        applyTheme();

        applyMotionSettings();

        if (autoTheme) {

            // Recheck the local time every minute
            window.setInterval(applyTheme, 60000);
        }

        if (systemMotion.addEventListener) {

            systemMotion.addEventListener(
                "change",
                applyMotionSettings
            );
        }

        document.addEventListener(
            "visibilitychange",
            function () {

                if (!document.hidden) {
                    applyTheme();
                }
            }
        );
    }

    if (document.readyState === "loading") {

        document.addEventListener(
            "DOMContentLoaded",
            initializeThemes
        );

    } else {

        initializeThemes();
    }

})();