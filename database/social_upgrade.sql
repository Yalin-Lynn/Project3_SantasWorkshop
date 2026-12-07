-- Project 3: Santa's Workshop
-- G5 Social & Collaborative Challenges
-- Developer: Yunxue Wu

-- 1. Prevent duplicate friendships in both directions.

ALTER TABLE friendships
ADD COLUMN pair_low INT UNSIGNED
GENERATED ALWAYS AS (
    LEAST(requester_id, addressee_id)
) PERSISTENT,
ADD COLUMN pair_high INT UNSIGNED
GENERATED ALWAYS AS (
    GREATEST(requester_id, addressee_id)
) PERSISTENT,
ADD UNIQUE KEY uq_friendship_canonical (
    pair_low, pair_high
);

-- 2. Store the image mode for shared puzzles.

ALTER TABLE challenges
ADD COLUMN image_mode VARCHAR(30)
NOT NULL DEFAULT 'santa'
AFTER size,
ADD CONSTRAINT chk_challenge_image_mode
CHECK (
    image_mode IN ('santa', 'snowman', 'tree')
);

-- 3. Store participant invitation status.

ALTER TABLE challenge_participants
ADD COLUMN invitation_status
ENUM('pending', 'accepted', 'declined')
NOT NULL DEFAULT 'pending'
AFTER user_id,
ADD INDEX idx_participant_invitation (
    user_id, invitation_status
);

-- 4. Improve challenge lookup performance.

ALTER TABLE challenges
ADD INDEX idx_challenge_owner_status (
    owner_id, status
);