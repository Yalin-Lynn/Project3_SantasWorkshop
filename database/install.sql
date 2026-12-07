-- Project 3: Santa's Workshop
-- CSC 6370 - Fall 2026
-- Authors: Yalin Zhang and Yunxue Wu
-- Complete Database Installation
-- Target: MariaDB / CODD
--
-- For fresh installation only.
-- Select your assigned database before running.
-- Run from the project root directory.

SET NAMES utf8mb4;

-- 1. User Accounts, Profiles and Preferences
SOURCE database/schema.sql;

-- 2. Gameplay, Leaderboard, Magic,
--    Social Challenges and Analytics
SOURCE database/schema_yunxue.sql;

-- 3. G2 Christmas Gift Collection
SOURCE database/rewards.sql;

-- 4. G4 Branching Christmas Story
SOURCE database/story.sql;

-- Display installed tables
SHOW TABLES;
