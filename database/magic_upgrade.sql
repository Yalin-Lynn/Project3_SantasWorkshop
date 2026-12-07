ALTER TABLE magic_ledger
ADD COLUMN session_id INT NULL;

ALTER TABLE magic_ledger
ADD INDEX idx_magic_session (
    user_id,
    session_id,
    reason
);

ALTER TABLE magic_ledger
ADD CONSTRAINT fk_magic_game_session
FOREIGN KEY (session_id)
REFERENCES game_sessions(id)
ON DELETE SET NULL;
