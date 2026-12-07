-- Santa's Workshop
-- Graduate G2: Comprehensive Gifts
-- Member: Yalin Zhang

-- =================================
-- 1. Gift Definitions
-- =================================

CREATE TABLE IF NOT EXISTS p3_gifts (

    gift_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    gift_code VARCHAR(50) NOT NULL UNIQUE,

    gift_name VARCHAR(100) NOT NULL,

    description VARCHAR(255) NOT NULL,

    icon VARCHAR(20) NOT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4;


-- =================================
-- 2. User Gift Collection
-- =================================

CREATE TABLE IF NOT EXISTS p3_user_gifts (

    user_gift_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    gift_id INT UNSIGNED NOT NULL,

    earned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT uq_p3_user_gift
        UNIQUE (user_id, gift_id),

    CONSTRAINT fk_p3_ug_user
        FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_p3_ug_gift
        FOREIGN KEY (gift_id)
        REFERENCES p3_gifts(gift_id)
        ON DELETE RESTRICT

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4;


-- =================================
-- 3. Gift Sharing
-- =================================

CREATE TABLE IF NOT EXISTS p3_gift_shares (

    share_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    user_gift_id INT UNSIGNED NOT NULL UNIQUE,

    shared_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_p3_share_user_gift
        FOREIGN KEY (user_gift_id)
        REFERENCES p3_user_gifts(user_gift_id)
        ON DELETE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4;


-- =================================
-- 4. Insert Gift Definitions
-- =================================

INSERT INTO p3_gifts
    (gift_code, gift_name, description, icon)

VALUES

(
    'first_gift',
    'First Christmas Gift',
    'Complete your first puzzle.',
    '🎁'
),

(
    'winter_explorer',
    'Winter Explorer',
    'Complete three puzzles.',
    '🧸'
),

(
    'speed_master',
    'Speed Master',
    'Complete an unassisted 4x4 puzzle within 60 seconds.',
    '🔔'
),

(
    'christmas_champion',
    'Christmas Champion',
    'Complete ten puzzles.',
    '🎄'
),

(
    'legendary_trophy',
    'Santa''s Legendary Trophy',
    'Complete an unassisted 10x10 puzzle.',
    '🏆'
)

ON DUPLICATE KEY UPDATE
    gift_name = VALUES(gift_name),
    description = VALUES(description),
    icon = VALUES(icon);