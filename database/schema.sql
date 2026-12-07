
-- Project 3: Santa's Workshop
-- CSC 6370 - Fall 2026
-- Author: Yalin Zhang
-- Module: User Accounts, Profiles and Preferences

SET NAMES utf8mb4;

-- 1. User Accounts

CREATE TABLE IF NOT EXISTS p3_users (
    user_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    username VARCHAR(50) NOT NULL UNIQUE,

    email VARCHAR(255) NOT NULL UNIQUE,

    password_hash VARCHAR(255) NOT NULL,

    created_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- 2. User Profiles

CREATE TABLE IF NOT EXISTS p3_profiles (
    user_id INT UNSIGNED PRIMARY KEY,

    display_name VARCHAR(100) NOT NULL,

    bio VARCHAR(500) DEFAULT '',

    avatar VARCHAR(255) DEFAULT 'default.png',

    updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- 3. User Preferences

CREATE TABLE IF NOT EXISTS p3_preferences (
    user_id INT UNSIGNED PRIMARY KEY,

    theme VARCHAR(30) NOT NULL DEFAULT 'day',

    image_mode VARCHAR(30) NOT NULL DEFAULT 'santa',

    board_size INT NOT NULL DEFAULT 4,

    music_enabled TINYINT(1) NOT NULL DEFAULT 0,

    reduced_motion TINYINT(1) NOT NULL DEFAULT 0,

    auto_theme TINYINT(1) NOT NULL DEFAULT 0,

    updated_at TIMESTAMP
        DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)
        REFERENCES p3_users(user_id)
        ON DELETE CASCADE,

    CHECK (board_size IN (3, 4, 6, 8, 10))

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;