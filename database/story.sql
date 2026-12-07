-- Project 3: Santa's Workshop
-- G4: Branching Christmas Story
-- Author: Yalin Zhang

CREATE TABLE IF NOT EXISTS p3_story_chapters (
    chapter_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    chapter_code VARCHAR(50) NOT NULL UNIQUE,
    title VARCHAR(150) NOT NULL,
    narrative TEXT NOT NULL,
    icon VARCHAR(20) NOT NULL,
    required_board_size INT DEFAULT NULL,
    required_image_mode VARCHAR(30) DEFAULT NULL,
    is_ending TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE IF NOT EXISTS p3_story_choices (
    choice_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    choice_code VARCHAR(50) NOT NULL UNIQUE,
    chapter_id INT UNSIGNED NOT NULL,
    next_chapter_id INT UNSIGNED NOT NULL,
    choice_text VARCHAR(255) NOT NULL,
    requires_completion TINYINT(1) NOT NULL DEFAULT 0,

    CONSTRAINT fk_p3_choice_chapter
        FOREIGN KEY (chapter_id)
        REFERENCES p3_story_chapters(chapter_id)
        ON DELETE RESTRICT,

    CONSTRAINT fk_p3_choice_next
        FOREIGN KEY (next_chapter_id)
        REFERENCES p3_story_chapters(chapter_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE IF NOT EXISTS p3_story_progress (
    user_id INT UNSIGNED PRIMARY KEY,
    current_chapter_id INT UNSIGNED NOT NULL,
    selected_branch VARCHAR(50) DEFAULT NULL,
    puzzle_completed TINYINT(1) NOT NULL DEFAULT 0,
    story_completed TINYINT(1) NOT NULL DEFAULT 0,
    state_version INT UNSIGNED NOT NULL DEFAULT 0,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_p3_story_user
        FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_p3_story_current
        FOREIGN KEY (current_chapter_id)
        REFERENCES p3_story_chapters(chapter_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Insert story chapters

INSERT INTO p3_story_chapters (
    chapter_code,
    title,
    narrative,
    icon,
    required_board_size,
    required_image_mode,
    is_ending
)
VALUES
(
    'intro',
    'The Missing Christmas Star',
    'On Christmas Eve, Santa discovers that the magical Christmas Star has disappeared. Without its light, Christmas may be lost forever. Two mysterious paths appear before you. Which adventure will you choose?',
    '🎅',
    NULL,
    NULL,
    0
),
(
    'forest',
    'The Enchanted Forest',
    'You enter a magical forest filled with sparkling Christmas trees. A friendly reindeer offers to help you find the missing star, but first you must solve an enchanted puzzle.',
    '🌲',
    3,
    'tree',
    0
),
(
    'castle',
    'The Frozen Castle',
    'You arrive at a magnificent castle covered in ice and snow. The Ice Guardian protects a magical crystal that can reveal the location of the Christmas Star. Solve the frozen puzzle to earn the crystal.',
    '🏰',
    4,
    'snowman',
    0
),
(
    'forest_ending',
    'The Reindeer Rescue',
    'Congratulations! You solved the enchanted forest puzzle. The magical reindeer guides you through the snowy mountains and helps you recover the missing Christmas Star. Christmas is saved!',
    '🦌',
    NULL,
    NULL,
    1
),
(
    'castle_ending',
    'The Magic Ice Crystal',
    'Congratulations! You solved the frozen castle puzzle. The Ice Guardian rewards you with a magical crystal that reveals the missing Christmas Star. You return the star to Santa and save Christmas!',
    '💎',
    NULL,
    NULL,
    1
)
ON DUPLICATE KEY UPDATE
    title = VALUES(title),
    narrative = VALUES(narrative),
    icon = VALUES(icon),
    required_board_size = VALUES(required_board_size),
    required_image_mode = VALUES(required_image_mode),
    is_ending = VALUES(is_ending);


-- Insert branching choices

INSERT INTO p3_story_choices (
    choice_code,
    chapter_id,
    next_chapter_id,
    choice_text,
    requires_completion
)
SELECT
    'choose_forest',
    a.chapter_id,
    b.chapter_id,
    'Enter the Enchanted Forest',
    0
FROM p3_story_chapters a
CROSS JOIN p3_story_chapters b
WHERE a.chapter_code = 'intro'
AND b.chapter_code = 'forest'
ON DUPLICATE KEY UPDATE
    choice_text = VALUES(choice_text),
    requires_completion = VALUES(requires_completion);


INSERT INTO p3_story_choices (
    choice_code,
    chapter_id,
    next_chapter_id,
    choice_text,
    requires_completion
)
SELECT
    'choose_castle',
    a.chapter_id,
    b.chapter_id,
    'Visit the Frozen Castle',
    0
FROM p3_story_chapters a
CROSS JOIN p3_story_chapters b
WHERE a.chapter_code = 'intro'
AND b.chapter_code = 'castle'
ON DUPLICATE KEY UPDATE
    choice_text = VALUES(choice_text),
    requires_completion = VALUES(requires_completion);


INSERT INTO p3_story_choices (
    choice_code,
    chapter_id,
    next_chapter_id,
    choice_text,
    requires_completion
)
SELECT
    'finish_forest',
    a.chapter_id,
    b.chapter_id,
    'Follow the Magical Reindeer',
    1
FROM p3_story_chapters a
CROSS JOIN p3_story_chapters b
WHERE a.chapter_code = 'forest'
AND b.chapter_code = 'forest_ending'
ON DUPLICATE KEY UPDATE
    choice_text = VALUES(choice_text),
    requires_completion = VALUES(requires_completion);


INSERT INTO p3_story_choices (
    choice_code,
    chapter_id,
    next_chapter_id,
    choice_text,
    requires_completion
)
SELECT
    'finish_castle',
    a.chapter_id,
    b.chapter_id,
    'Receive the Magic Ice Crystal',
    1
FROM p3_story_chapters a
CROSS JOIN p3_story_chapters b
WHERE a.chapter_code = 'castle'
AND b.chapter_code = 'castle_ending'
ON DUPLICATE KEY UPDATE
    choice_text = VALUES(choice_text),
    requires_completion = VALUES(requires_completion);