-- Project 3: Santa's Workshop
-- Developer: Yunxue Wu
-- CSC 6370 - Fall 2026
-- Gameplay, Leaderboard, G3, G5 and G6
-- Integrated Database Schema
-- Includes Magic, Social and Story Integration

SET NAMES utf8mb4;


-- =========================================
-- 1. Game Sessions
-- =========================================

CREATE TABLE IF NOT EXISTS game_sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    run_id VARCHAR(64) NOT NULL UNIQUE,

    size TINYINT NOT NULL,

    difficulty VARCHAR(16) NOT NULL,

    image_mode VARCHAR(30)
        NOT NULL DEFAULT 'santa',

    initial_board TEXT NOT NULL,

    current_board TEXT NOT NULL,

    state_version INT UNSIGNED
        NOT NULL DEFAULT 0,

    moves INT NOT NULL DEFAULT 0,

    elapsed_seconds INT NOT NULL DEFAULT 0,

    assistance_used TINYINT(1)
        NOT NULL DEFAULT 0,

    run_status ENUM(
        'playing',
        'completed',
        'abandoned'
    ) NOT NULL DEFAULT 'playing',

    story_chapter_id INT UNSIGNED DEFAULT NULL,

    story_state_version INT UNSIGNED DEFAULT NULL,

    created_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_user_created (
        user_id,
        created_at
    ),

    KEY idx_user_status (
        user_id,
        run_status
    ),

    FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CHECK (size IN (3, 4, 6, 8, 10)),

    CHECK (
        difficulty IN (
            'easy',
            'normal',
            'hard'
        )
    ),

    CHECK (
        image_mode IN (
            'santa',
            'snowman',
            'tree'
        )
    ),

    CHECK (moves >= 0),

    CHECK (elapsed_seconds >= 0),

    CHECK (assistance_used IN (0, 1))

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =========================================
-- 2. Leaderboard Scores
-- =========================================

CREATE TABLE IF NOT EXISTS scores (
    id INT AUTO_INCREMENT PRIMARY KEY,

    session_id INT NOT NULL UNIQUE,

    user_id INT UNSIGNED NOT NULL,

    size TINYINT NOT NULL,

    difficulty VARCHAR(16) NOT NULL,

    moves INT NOT NULL,

    elapsed_seconds INT NOT NULL,

    assistance_used TINYINT(1)
        NOT NULL DEFAULT 0,

    created_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP,

    KEY idx_rank (
        size,
        difficulty,
        assistance_used,
        moves,
        elapsed_seconds,
        created_at
    ),

    FOREIGN KEY (session_id)
        REFERENCES game_sessions(id)
        ON DELETE CASCADE,

    FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CHECK (size IN (3, 4, 6, 8, 10)),

    CHECK (moves >= 0),

    CHECK (elapsed_seconds >= 0),

    CHECK (assistance_used IN (0, 1))

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =========================================
-- 3. Magic Balances
-- =========================================

CREATE TABLE IF NOT EXISTS magic_balances (
    user_id INT UNSIGNED PRIMARY KEY,

    balance INT NOT NULL DEFAULT 0,

    updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CHECK (balance >= 0)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =========================================
-- 4. Magic Transaction Ledger
-- =========================================

CREATE TABLE IF NOT EXISTS magic_ledger (
    id INT AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    session_id INT DEFAULT NULL,

    delta INT NOT NULL,

    reason VARCHAR(64) NOT NULL,

    request_id VARCHAR(64) NOT NULL,

    created_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_magic_request (
        user_id,
        request_id
    ),

    KEY idx_user (
        user_id,
        created_at
    ),

    KEY idx_magic_session (
        user_id,
        session_id,
        reason
    ),

    FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CONSTRAINT fk_magic_game_session
        FOREIGN KEY (session_id)
        REFERENCES game_sessions(id)
        ON DELETE SET NULL,

    CHECK (delta <> 0)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =========================================
-- 5. Friendships
-- =========================================

CREATE TABLE IF NOT EXISTS friendships (
    id INT AUTO_INCREMENT PRIMARY KEY,

    requester_id INT UNSIGNED NOT NULL,

    addressee_id INT UNSIGNED NOT NULL,

    status ENUM(
        'pending',
        'accepted',
        'declined'
    ) NOT NULL DEFAULT 'pending',

    created_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP,

    pair_low INT UNSIGNED
        GENERATED ALWAYS AS (
            LEAST(requester_id, addressee_id)
        ) PERSISTENT,

    pair_high INT UNSIGNED
        GENERATED ALWAYS AS (
            GREATEST(requester_id, addressee_id)
        ) PERSISTENT,

    UNIQUE KEY uq_pair (
        requester_id,
        addressee_id
    ),

    UNIQUE KEY uq_friendship_canonical (
        pair_low,
        pair_high
    ),

    KEY idx_addressee (
        addressee_id,
        status
    ),

    FOREIGN KEY (requester_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    FOREIGN KEY (addressee_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CHECK (requester_id <> addressee_id)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =========================================
-- 6. Collaborative Challenges
-- =========================================

CREATE TABLE IF NOT EXISTS challenges (
    id INT AUTO_INCREMENT PRIMARY KEY,

    owner_id INT UNSIGNED NOT NULL,

    size TINYINT NOT NULL,

    image_mode VARCHAR(30)
        NOT NULL DEFAULT 'santa',

    seed_board TEXT NOT NULL,

    current_board TEXT NOT NULL,

    total_moves INT NOT NULL DEFAULT 0,

    state_version INT UNSIGNED
        NOT NULL DEFAULT 0,

    status ENUM(
        'open',
        'active',
        'done'
    ) NOT NULL DEFAULT 'open',

    created_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP,

    updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_challenge_owner_status (
        owner_id,
        status
    ),

    FOREIGN KEY (owner_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CHECK (size IN (3, 4, 6, 8, 10)),

    CHECK (total_moves >= 0),

    CONSTRAINT chk_challenge_image_mode
        CHECK (
            image_mode IN (
                'santa',
                'snowman',
                'tree'
            )
        )

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =========================================
-- 7. Challenge Participants
-- =========================================

CREATE TABLE IF NOT EXISTS challenge_participants (
    challenge_id INT NOT NULL,

    user_id INT UNSIGNED NOT NULL,

    invitation_status ENUM(
        'pending',
        'accepted',
        'declined'
    ) NOT NULL DEFAULT 'pending',

    last_board TEXT DEFAULT NULL,

    last_moves INT NOT NULL DEFAULT 0,

    updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (
        challenge_id,
        user_id
    ),

    KEY idx_participant_invitation (
        user_id,
        invitation_status
    ),

    FOREIGN KEY (challenge_id)
        REFERENCES challenges(id)
        ON DELETE CASCADE,

    FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CHECK (last_moves >= 0)

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =========================================
-- 8. Analytics Events
-- =========================================

CREATE TABLE IF NOT EXISTS analytics_events (
    id INT AUTO_INCREMENT PRIMARY KEY,

    user_id INT UNSIGNED NOT NULL,

    event_type VARCHAR(32) NOT NULL,

    payload JSON NOT NULL,

    created_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP,

    KEY idx_user_type (
        user_id,
        event_type,
        created_at
    ),

    FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CHECK (JSON_VALID(payload))

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;