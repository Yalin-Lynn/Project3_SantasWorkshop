"use strict";

document.addEventListener("DOMContentLoaded", () => {

    const API_URL = "api/analytics.php";
    const REQUEST_TIMEOUT = 10000;

    let activeController = null;
    let requestVersion = 0;

    const $ = id => document.getElementById(id);

    const refreshButton = $("refreshAnalytics");
    const statusBox = $("analyticsStatus");
    const errorBox = $("analyticsError");
    const content = $("analyticsContent");

    // ==========================================
    // 1. FORMATTING HELPERS
    // ==========================================

    function setText(id, value) {
        const element = $(id);

        if (element) {
            element.textContent =
                value === null || value === undefined
                    ? "—"
                    : String(value);
        }
    }

    function formatNumber(value, digits = 2) {
        if (
            value === null ||
            value === undefined ||
            !Number.isFinite(Number(value))
        ) {
            return "N/A";
        }

        return Number(value).toFixed(digits);
    }

    function formatPercent(value) {
        return value === null || value === undefined
            ? "N/A"
            : `${formatNumber(value, 2)}%`;
    }

    function formatTime(value) {
        if (
            value === null ||
            value === undefined ||
            !Number.isFinite(Number(value))
        ) {
            return "N/A";
        }

        return `${formatNumber(value, 2)} s`;
    }

    function capitalize(value) {
        if (typeof value !== "string" || !value) {
            return "—";
        }

        return value.charAt(0).toUpperCase()
            + value.slice(1);
    }

    function formatSigned(value, digits = 2, suffix = "") {
        if (
            value === null ||
            value === undefined ||
            !Number.isFinite(Number(value))
        ) {
            return "N/A";
        }

        const number = Number(value);

        return `${number > 0 ? "+" : ""}`
            + `${number.toFixed(digits)}${suffix}`;
    }

    function formatDate(value) {
        if (!value) {
            return "—";
        }

        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return String(value);
        }

        return date.toLocaleString();
    }

    function setDifficulty(id, value) {
        const element = $(id);

        if (!element) {
            return;
        }

        element.textContent = capitalize(value);

        element.classList.remove(
            "difficulty-easy",
            "difficulty-normal",
            "difficulty-hard"
        );

        if (["easy", "normal", "hard"].includes(value)) {
            element.classList.add(`difficulty-${value}`);
        }
    }

    // ==========================================
    // 2. REQUEST STATUS AND ERROR HANDLING
    // ==========================================

    function setLoading(loading) {
        refreshButton.disabled = loading;

        refreshButton.textContent = loading
            ? "Loading..."
            : "Refresh Data";

        content.setAttribute(
            "aria-busy",
            String(loading)
        );
    }

    function showStatus(message) {
        statusBox.hidden = false;
        statusBox.textContent = message;
    }

    function clearError() {
        errorBox.hidden = true;
        errorBox.textContent = "";
    }

    function showError(message) {
        errorBox.hidden = false;
        errorBox.textContent = message;

        showStatus("Analytics could not be refreshed.");
    }

    // ==========================================
    // 3. SAFE TABLE RENDERING
    // ==========================================

    function createCell(value, className = "") {
        const cell = document.createElement("td");

        cell.textContent =
            value === null || value === undefined
                ? "—"
                : String(value);

        if (className) {
            cell.className = className;
        }

        return cell;
    }

    function createDifficultyCell(value) {
        const cell = createCell(capitalize(value));

        if (["easy", "normal", "hard"].includes(value)) {
            cell.classList.add(`difficulty-${value}`);
        }

        return cell;
    }

    function createErrorCell(value) {
        return createCell(
            value,
            value === 0
                ? "metric-correct"
                : "metric-error"
        );
    }

    function showEmptyTable(body, columns, message) {
        body.replaceChildren();

        const row = document.createElement("tr");
        const cell = document.createElement("td");

        cell.colSpan = columns;
        cell.className = "analytics-empty";
        cell.textContent = message;

        row.appendChild(cell);
        body.appendChild(row);
    }

    function renderGameTable(id, rows) {
        const body = $(id);

        body.replaceChildren();

        if (!Array.isArray(rows) || rows.length === 0) {
            showEmptyTable(
                body,
                6,
                "No completed games yet."
            );

            return;
        }

        const fragment =
            document.createDocumentFragment();

        rows.forEach(item => {
            const row = document.createElement("tr");

            row.append(
                createCell(`#${item.session_id}`),

                createCell(
                    `${item.size} × ${item.size}`
                ),

                createDifficultyCell(
                    item.difficulty
                ),

                createCell(item.moves),

                createCell(
                    `${item.elapsed_seconds} s`
                ),

                createCell(
                    item.assistance_used
                        ? "Yes"
                        : "No"
                )
            );

            fragment.appendChild(row);
        });

        body.appendChild(fragment);
    }

    function renderEvaluationTable(rows) {
        const body = $("evaluationHistoryBody");

        body.replaceChildren();

        if (!Array.isArray(rows) || rows.length === 0) {
            showEmptyTable(
                body,
                11,
                "No completed prediction records are available for evaluation."
            );

            return;
        }

        const fragment =
            document.createDocumentFragment();

        rows.forEach(item => {
            const row = document.createElement("tr");

            row.append(
                createCell(`#${item.session_id}`),

                createCell(item.moves),

                createCell(
                    `${item.elapsed_seconds} s`
                ),

                createCell(item.history_count),

                createDifficultyCell(
                    item.adaptive_prediction
                ),

                createDifficultyCell(
                    item.baseline_prediction
                ),

                createDifficultyCell(
                    item.target_difficulty
                ),

                createErrorCell(
                    item.adaptive_error
                ),

                createErrorCell(
                    item.baseline_error
                ),

                createCell(
                    item.adaptive_absolute_error
                ),

                createCell(
                    item.baseline_absolute_error
                )
            );

            fragment.appendChild(row);
        });

        body.appendChild(fragment);
    }

    // ==========================================
    // 4. SVG CHART HELPERS
    // ==========================================

    const SVG_NS = "http://www.w3.org/2000/svg";

    function svgElement(name, attributes = {}) {
        const element = document.createElementNS(
            SVG_NS,
            name
        );

        Object.entries(attributes).forEach(
            ([key, value]) => {
                element.setAttribute(
                    key,
                    String(value)
                );
            }
        );

        return element;
    }

    function svgText(x, y, value, className = "") {
        const element = svgElement("text", {
            x,
            y,
            class: className
        });

        element.textContent = String(value);

        return element;
    }

    function renderEmptyChart(container, message) {
        container.replaceChildren();

        const empty = document.createElement("p");

        empty.className = "analytics-empty-chart";
        empty.textContent = message;

        container.appendChild(empty);

        if (container.getAttribute("role") === "img") {
            container.setAttribute(
                "aria-label",
                message
            );
        }
    }

    // ==========================================
    // 5. PERFORMANCE LINE CHART
    // ==========================================

    function renderLineChart(
        id,
        rows,
        key,
        label,
        unit
    ) {
        const container = $(id);

        container.replaceChildren();

        const validRows = Array.isArray(rows)
            ? rows.filter(item =>
                item[key] !== null &&
                item[key] !== undefined &&
                Number.isFinite(Number(item[key])) &&
                Number(item[key]) >= 0
            )
            : [];

        if (validRows.length === 0) {
            renderEmptyChart(
                container,
                "Complete a puzzle to view your performance history."
            );

            return;
        }

        const width = 560;
        const height = 260;

        const margin = {
            top: 24,
            right: 24,
            bottom: 45,
            left: 65
        };

        const plotWidth =
            width - margin.left - margin.right;

        const plotHeight =
            height - margin.top - margin.bottom;

        const values = validRows.map(
            item => Number(item[key])
        );

        const maxValue = Math.max(
            1,
            ...values
        );

        const yMax = Math.max(
            4,
            Math.ceil(maxValue / 4) * 4
        );

        const svg = svgElement("svg", {
            viewBox: `0 0 ${width} ${height}`,
            class: "analytics-line-svg",
            "aria-hidden": "true",
            focusable: "false"
        });

        const xAt = index => {
            if (validRows.length === 1) {
                return margin.left + plotWidth / 2;
            }

            return margin.left
                + index * plotWidth
                / (validRows.length - 1);
        };

        const yAt = value =>
            margin.top
            + plotHeight
            - value / yMax * plotHeight;

        // Horizontal grid lines and y-axis labels.

        for (let i = 0; i <= 4; i++) {
            const value = yMax * i / 4;
            const y = yAt(value);

            svg.appendChild(
                svgElement("line", {
                    x1: margin.left,
                    y1: y,
                    x2: width - margin.right,
                    y2: y,
                    class: "chart-grid-line"
                })
            );

            const text = svgText(
                margin.left - 10,
                y + 4,
                Math.round(value).toLocaleString(),
                "chart-axis-label"
            );

            text.setAttribute("text-anchor", "end");

            svg.appendChild(text);
        }

        // Chart axes.

        svg.appendChild(
            svgElement("line", {
                x1: margin.left,
                y1: margin.top,
                x2: margin.left,
                y2: height - margin.bottom,
                class: "chart-axis"
            })
        );

        svg.appendChild(
            svgElement("line", {
                x1: margin.left,
                y1: height - margin.bottom,
                x2: width - margin.right,
                y2: height - margin.bottom,
                class: "chart-axis"
            })
        );

        const points = validRows.map(
            (item, index) => ({
                x: xAt(index),
                y: yAt(Number(item[key])),
                value: Number(item[key]),
                sessionId: item.session_id
            })
        );

        // Connect chronological observations.

        if (points.length > 1) {
            const path = points.map(
                (point, index) =>
                    `${index === 0 ? "M" : "L"}`
                    + `${point.x},${point.y}`
            ).join(" ");

            svg.appendChild(
                svgElement("path", {
                    d: path,
                    class: "chart-data-line",
                    fill: "none"
                })
            );
        }

        // Data points and native SVG tooltips.

        points.forEach((point, index) => {
            const circle = svgElement("circle", {
                cx: point.x,
                cy: point.y,
                r: 4.5,
                class: "chart-data-point"
            });

            const tooltip = svgElement("title");

            tooltip.textContent =
                `Session #${point.sessionId}: `
                + `${point.value} ${unit}`;

            circle.appendChild(tooltip);
            svg.appendChild(circle);

            const labelInterval = Math.max(
                1,
                Math.ceil(points.length / 5)
            );

            if (
                index % labelInterval === 0 ||
                index === points.length - 1
            ) {
                const xLabel = svgText(
                    point.x,
                    height - margin.bottom + 20,
                    `#${point.sessionId}`,
                    "chart-axis-label"
                );

                xLabel.setAttribute(
                    "text-anchor",
                    "middle"
                );

                svg.appendChild(xLabel);
            }
        });

        const axisTitle = svgText(
            margin.left + plotWidth / 2,
            height - 5,
            "Completed Game Session",
            "chart-axis-label"
        );

        axisTitle.setAttribute(
            "text-anchor",
            "middle"
        );

        svg.appendChild(axisTitle);

        container.appendChild(svg);

        container.setAttribute(
            "aria-label",
            `${label} for ${validRows.length} completed games. `
            + "Exact values are available in the performance data table."
        );
    }

    // ==========================================
    // 6. MODEL COMPARISON BAR CHARTS
    // ==========================================

    function renderComparisonChart(
        id,
        adaptiveValue,
        baselineValue,
        maxValue,
        formatter
    ) {
        const container = $(id);

        container.replaceChildren();

        if (
            adaptiveValue === null ||
            baselineValue === null ||
            adaptiveValue === undefined ||
            baselineValue === undefined ||
            !Number.isFinite(Number(adaptiveValue)) ||
            !Number.isFinite(Number(baselineValue))
        ) {
            renderEmptyChart(
                container,
                "Not enough completed games for evaluation."
            );

            return;
        }

        const models = [
            {
                name: "Adaptive",
                value: Number(adaptiveValue),
                className: "adaptive-bar"
            },
            {
                name: "Baseline",
                value: Number(baselineValue),
                className: "baseline-bar"
            }
        ];

        models.forEach(model => {
            const row = document.createElement("div");

            row.className = "comparison-bar-row";

            const heading =
                document.createElement("div");

            heading.className =
                "comparison-bar-heading";

            const name =
                document.createElement("span");

            name.textContent = model.name;

            const value =
                document.createElement("strong");

            value.textContent = formatter(model.value);

            heading.append(name, value);

            const track =
                document.createElement("div");

            track.className = "comparison-bar-track";

            track.setAttribute(
                "aria-hidden",
                "true"
            );

            const fill =
                document.createElement("div");

            fill.className =
                `comparison-bar-fill ${model.className}`;

            const percentage = Math.max(
                0,
                Math.min(
                    100,
                    model.value / maxValue * 100
                )
            );

            fill.style.width = `${percentage}%`;

            track.appendChild(fill);

            row.append(heading, track);

            container.appendChild(row);
        });

        const scale = document.createElement("div");

        scale.className = "comparison-bar-scale";

        const minimum =
            document.createElement("span");

        minimum.textContent = formatter(0);

        const maximum =
            document.createElement("span");

        maximum.textContent = formatter(maxValue);

        scale.append(minimum, maximum);

        container.appendChild(scale);
    }

    // ==========================================
    // 7. PERFORMANCE SUMMARY
    // ==========================================

    function renderSummary(summary, prediction, evaluation) {
        setText(
            "completedGames",
            summary.completed_games
        );

        setDifficulty(
            "nextDifficulty",
            prediction.predicted_difficulty
        );

        setText(
            "averageMoves",
            formatNumber(summary.average_moves)
        );

        setText(
            "averageTime",
            formatTime(summary.average_seconds)
        );

        setText(
            "totalSessions",
            summary.total_sessions
        );

        setText(
            "abandonedGames",
            summary.abandoned_games
        );

        setText(
            "assistedGames",
            summary.assisted_games
        );

        setText(
            "evaluatedRuns",
            evaluation.evaluated_runs
        );
    }

    // ==========================================
    // 8. CURRENT ADAPTIVE PREDICTION
    // ==========================================

    function renderPrediction(prediction) {
        setText(
            "modelName",
            prediction.model
        );

        setText(
            "historyCount",
            `${prediction.history_count} / ${prediction.window_size}`
        );

        setText(
            "coldStart",
            prediction.cold_start
                ? "Yes"
                : "No"
        );

        setDifficulty(
            "baselineDifficulty",
            prediction.baseline_difficulty
        );

        setText(
            "recentAverageMoves",
            formatNumber(
                prediction.average_moves
            )
        );

        setText(
            "recentAverageTime",
            formatTime(
                prediction.average_seconds
            )
        );

        setText(
            "predictionReason",
            prediction.reason
        );

        renderGameTable(
            "recentHistoryBody",
            prediction.history
        );

        document.querySelectorAll(
            ".difficulty-rule"
        ).forEach(element => {
            const selected = element.classList.contains(
                prediction.predicted_difficulty
            );

            element.classList.toggle(
                "selected-rule",
                selected
            );

            if (selected) {
                element.setAttribute(
                    "aria-current",
                    "true"
                );
            } else {
                element.removeAttribute(
                    "aria-current"
                );
            }
        });
    }

    // ==========================================
    // 9. PERFORMANCE HISTORY
    // ==========================================

    function renderPerformance(rows) {
        renderLineChart(
            "movesChart",
            rows,
            "moves",
            "Moves per game",
            "moves"
        );

        renderLineChart(
            "timeChart",
            rows,
            "elapsed_seconds",
            "Completion time",
            "seconds"
        );

        renderGameTable(
            "performanceHistoryBody",
            rows
        );
    }

    // ==========================================
    // 10. MODEL EVALUATION
    // ==========================================

    function renderEvaluation(evaluation) {
        const adaptive = evaluation.adaptive;
        const baseline = evaluation.baseline;

        setText(
            "adaptiveModelName",
            evaluation.adaptive_model
        );

        setText(
            "baselineModelName",
            evaluation.baseline_model
        );

        setText(
            "adaptiveAccuracy",
            formatPercent(adaptive.accuracy_pct)
        );

        setText(
            "adaptiveErrorRate",
            formatPercent(adaptive.error_rate_pct)
        );

        setText(
            "adaptiveMAE",
            formatNumber(adaptive.mae, 4)
        );

        setText(
            "baselineAccuracy",
            formatPercent(baseline.accuracy_pct)
        );

        setText(
            "baselineErrorRate",
            formatPercent(baseline.error_rate_pct)
        );

        setText(
            "baselineMAE",
            formatNumber(baseline.mae, 4)
        );

        setText(
            "accuracyDifference",
            formatSigned(
                evaluation.accuracy_difference_pp,
                2,
                " pp"
            )
        );

        setText(
            "maeDifference",
            formatSigned(
                evaluation.mae_difference,
                4
            )
        );

        setText(
            "maeReduction",
            formatPercent(
                evaluation.mae_reduction_pct
            )
        );

        renderComparisonChart(
            "accuracyChart",
            adaptive.accuracy_pct,
            baseline.accuracy_pct,
            100,
            formatPercent
        );

        renderComparisonChart(
            "maeChart",
            adaptive.mae,
            baseline.mae,
            2,
            value => formatNumber(value, 4)
        );

        renderEvaluationConclusion(evaluation);

        renderEvaluationAccounting(evaluation);

        renderEvaluationTable(evaluation.rows);
    }

    function renderEvaluationConclusion(evaluation) {
        const count = evaluation.evaluated_runs;

        if (count === 0) {
            setText(
                "comparisonConclusion",
                "No completed prediction records are available. "
                + "Complete more puzzles to generate evaluation data."
            );

            return;
        }

        const difference =
            evaluation.accuracy_difference_pp;

        let conclusion;

        if (difference > 0) {
            conclusion =
                "The adaptive model has higher observed "
                + "accuracy than the fixed Normal baseline.";
        } else if (difference < 0) {
            conclusion =
                "The fixed Normal baseline has higher observed "
                + "accuracy than the adaptive model.";
        } else {
            conclusion =
                "Both models have the same observed accuracy.";
        }

        if (evaluation.mae_difference > 0) {
            conclusion +=
                " The adaptive model also has lower ordinal MAE.";
        } else if (evaluation.mae_difference < 0) {
            conclusion +=
                " The baseline has lower ordinal MAE.";
        } else {
            conclusion +=
                " Both models have the same ordinal MAE.";
        }

        conclusion +=
            ` Based on ${count} evaluated `
            + `${count === 1 ? "game" : "games"}. `
            + "These results use performance proxy labels "
            + "and do not establish causal improvement.";

        if (count < 10) {
            conclusion +=
                " The sample is small, so conclusions "
                + "should be interpreted cautiously.";
        }

        setText(
            "comparisonConclusion",
            conclusion
        );
    }

    // ==========================================
    // 11. EVALUATION DATA ACCOUNTING
    // ==========================================

    function renderEvaluationAccounting(evaluation) {
        setText(
            "predictionEvents",
            evaluation.prediction_events
        );

        setText(
            "accountingEvaluatedRuns",
            evaluation.evaluated_runs
        );

        setText(
            "excludedAbandoned",
            evaluation.excluded_abandoned
        );

        setText(
            "excludedPlaying",
            evaluation.excluded_playing
        );

        setText(
            "excludedInvalid",
            evaluation.excluded_invalid
        );

        setText(
            "excludedDuplicate",
            evaluation.excluded_duplicate
        );
    }

    // ==========================================
    // 12. LATEST PREDICTION SNAPSHOT
    // ==========================================

    function renderLatestPrediction(event) {
        if (!event || !event.prediction) {
            setText("latestEventId", "—");
            setText("latestSessionId", "—");

            setDifficulty(
                "latestPredictedDifficulty",
                null
            );

            setText(
                "latestPredictionTime",
                "—"
            );

            setText(
                "latestPredictionSnapshot",
                "No prediction events have been recorded yet."
            );

            return;
        }

        const prediction = event.prediction;

        setText(
            "latestEventId",
            `#${event.event_id}`
        );

        setText(
            "latestSessionId",
            `#${prediction.session_id}`
        );

        setDifficulty(
            "latestPredictedDifficulty",
            prediction.predicted_difficulty
        );

        // Preserve the database timestamp as returned.
        // Do not assume its timezone.

        setText(
            "latestPredictionTime",
            event.created_at
        );

        setText(
            "latestPredictionSnapshot",
            JSON.stringify(
                prediction,
                null,
                2
            )
        );
    }

    // ==========================================
    // 13. MODEL LIMITATIONS
    // ==========================================

    function renderLimitations(limitations) {
        const list = $("modelLimitations");

        list.replaceChildren();

        if (!Array.isArray(limitations)) {
            return;
        }

        limitations.forEach(message => {
            const item =
                document.createElement("li");

            item.textContent = String(message);

            list.appendChild(item);
        });
    }

    // ==========================================
    // 14. RESPONSE VALIDATION
    // ==========================================

    function validateResponse(result) {
        if (
            !result ||
            result.ok !== true ||
            result.success !== true ||
            !result.data
        ) {
            throw new Error(
                "Invalid analytics response."
            );
        }

        const data = result.data;

        if (
            !data.summary ||
            !data.current_prediction ||
            !data.evaluation ||
            !data.evaluation.adaptive ||
            !data.evaluation.baseline ||
            !Array.isArray(data.performance_history) ||
            !Array.isArray(data.current_prediction.history) ||
            !Array.isArray(data.evaluation.rows) ||
            !Array.isArray(data.limitations)
        ) {
            throw new Error(
                "Analytics response is incomplete."
            );
        }

        return data;
    }

    // ==========================================
    // 15. RENDER COMPLETE DASHBOARD
    // ==========================================

    function renderDashboard(data) {
        renderSummary(
            data.summary,
            data.current_prediction,
            data.evaluation
        );

        renderPrediction(
            data.current_prediction
        );

        renderPerformance(
            data.performance_history
        );

        renderEvaluation(
            data.evaluation
        );

        renderLatestPrediction(
            data.latest_prediction_event
        );

        renderLimitations(
            data.limitations
        );

        setText(
            "generatedAt",
            formatDate(data.generated_at)
        );

        content.hidden = false;

        showStatus(
            "Analytics loaded successfully."
        );
    }

    // ==========================================
    // 16. ASYNCHRONOUS DATA LOADING
    // ==========================================

    async function loadAnalytics() {
        const version = ++requestVersion;

        if (activeController) {
            activeController.abort();
        }

        const controller = new AbortController();

        activeController = controller;

        let timedOut = false;

        const timeout = window.setTimeout(() => {
            timedOut = true;
            controller.abort();
        }, REQUEST_TIMEOUT);

        clearError();

        setLoading(true);

        showStatus(
            "Loading your analytics..."
        );

        try {
            const response = await fetch(
                API_URL,
                {
                    method: "GET",

                    credentials: "same-origin",

                    cache: "no-store",

                    headers: {
                        Accept: "application/json"
                    },

                    signal: controller.signal
                }
            );

            if (version !== requestVersion) {
                return;
            }

            if (response.status === 401) {
                content.hidden = true;

                throw new Error(
                    "Your session has expired. "
                    + "Please sign in again."
                );
            }

            if (response.status === 403) {
                content.hidden = true;

                throw new Error(
                    "You do not have permission "
                    + "to view these analytics."
                );
            }

            if (response.status === 503) {
                throw new Error(
                    "The analytics service is temporarily "
                    + "unavailable. Please try again."
                );
            }

            if (!response.ok) {
                throw new Error(
                    `Analytics request failed `
                    + `(HTTP ${response.status}).`
                );
            }

            const result = await response.json();

            if (version !== requestVersion) {
                return;
            }

            const data = validateResponse(result);

            renderDashboard(data);

        } catch (error) {
            if (version !== requestVersion) {
                return;
            }

            if (timedOut) {
                showError(
                    "The analytics request timed out. "
                    + "Please refresh and try again."
                );

            } else if (error.name === "AbortError") {
                return;

            } else {
                showError(
                    error.message
                    || "Unable to load analytics."
                );
            }

            if (!content.hidden) {
                showStatus(
                    "Refresh failed. Previously loaded data "
                    + "may be out of date."
                );
            }

        } finally {
            window.clearTimeout(timeout);

            if (version === requestVersion) {
                activeController = null;
                setLoading(false);
            }
        }
    }

    // ==========================================
    // 17. EVENT LISTENERS
    // ==========================================

    refreshButton.addEventListener(
        "click",
        loadAnalytics
    );

    window.addEventListener(
        "pagehide",
        () => {
            requestVersion++;

            if (activeController) {
                activeController.abort();
            }
        }
    );

    window.addEventListener(
        "pageshow",
        event => {
            if (event.persisted) {
                loadAnalytics();
            }
        }
    );

    // Initial dashboard load.

    loadAnalytics();

});
