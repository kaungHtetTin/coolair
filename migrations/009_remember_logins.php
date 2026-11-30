<?php
return ['up'=>[
    'CREATE TABLE remember_logins (selector TEXT PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, token_hash TEXT NOT NULL, password_fingerprint TEXT NOT NULL, expires_at INTEGER NOT NULL)',
    'CREATE INDEX idx_remember_logins_user ON remember_logins(user_id)',
    'CREATE INDEX idx_remember_logins_expiry ON remember_logins(expires_at)',
]];
