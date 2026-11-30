<?php
return ['foreign_keys'=>false,'up'=>[
    "CREATE TABLE users_new (id INTEGER PRIMARY KEY, name TEXT NOT NULL, username TEXT NOT NULL UNIQUE COLLATE NOCASE, password TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('superadmin','technician','office_staff')), active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
    "INSERT INTO users_new SELECT id,name,username,password,CASE role WHEN 'office' THEN 'superadmin' WHEN 'staff' THEN 'technician' ELSE role END,active,created_at FROM users",
    'DROP TABLE users',
    'ALTER TABLE users_new RENAME TO users',
]];
