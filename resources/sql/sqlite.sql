-- #!sqlite
-- #{ hcf
-- #{ init
CREATE TABLE IF NOT EXISTS hcf_meta (schema_version INTEGER PRIMARY KEY);
-- #&
INSERT OR IGNORE INTO hcf_meta (schema_version) VALUES (1);
-- #&
CREATE TABLE IF NOT EXISTS hcf_records (
    collection TEXT NOT NULL,
    record_id TEXT NOT NULL,
    payload TEXT NOT NULL,
    PRIMARY KEY (collection, record_id)
);
-- #}
-- #{ version
SELECT schema_version FROM hcf_meta;
-- #}
-- #{ load
SELECT collection, record_id, payload FROM hcf_records;
-- #}
-- #{ rollback
ROLLBACK;
-- #}
-- #}
