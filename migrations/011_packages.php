<?php
return ['up'=>[
    "CREATE TABLE packages (id INTEGER PRIMARY KEY, name TEXT NOT NULL, description TEXT NOT NULL DEFAULT '', active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)))",
    "CREATE UNIQUE INDEX packages_name_unique ON packages(name COLLATE NOCASE)",
    "CREATE TABLE package_items (id INTEGER PRIMARY KEY, package_id INTEGER NOT NULL REFERENCES packages(id) ON DELETE CASCADE, catalog_id INTEGER NOT NULL REFERENCES catalog(id), description TEXT NOT NULL, unit TEXT NOT NULL, quantity INTEGER NOT NULL CHECK(quantity>0), rate INTEGER NOT NULL CHECK(rate>=0), position INTEGER NOT NULL)",
    "CREATE INDEX package_items_package ON package_items(package_id,position)",
], 'down'=>['DROP TABLE package_items','DROP TABLE packages']];
