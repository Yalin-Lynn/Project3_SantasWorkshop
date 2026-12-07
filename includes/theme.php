<?php
// Santa's Workshop - Shared Theme Settings
// Author: Yalin Zhang

function loadThemeSettings($conn, $userId) {

    $settings = [
        'theme' => 'day',
        'auto_theme' => 0,
        'reduced_motion' => 0
    ];

    try {

        $stmt = $conn->prepare(
            "SELECT theme, auto_theme, reduced_motion
             FROM p3_preferences
             WHERE user_id = ?"
        );

        $stmt->bind_param("i", $userId);
        $stmt->execute();

        $stmt->bind_result(
            $theme,
            $autoTheme,
            $reducedMotion
        );

        if ($stmt->fetch()) {

            $settings['theme'] =
                $theme === 'night' ? 'night' : 'day';

            $settings['auto_theme'] = (int)$autoTheme;

            $settings['reduced_motion'] =
                (int)$reducedMotion;
        }

        $stmt->close();

    } catch (Throwable $e) {

        error_log('Unable to load theme settings.');

        $settings['error'] =
            'Saved theme settings are temporarily unavailable.';
    }

    return $settings;
}