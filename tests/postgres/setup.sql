CREATE SCHEMA bench;
CREATE TABLE bench.authors (id int PRIMARY KEY, username text NOT NULL, created_at timestamp NOT NULL, updated_at timestamp NOT NULL);
CREATE TABLE bench.chirps (id int PRIMARY KEY, text text NOT NULL, author_id int NOT NULL REFERENCES bench.authors, created_at timestamp NOT NULL, updated_at timestamp NOT NULL);
INSERT INTO bench.authors SELECT i,'author'||i,timestamp '2026-01-01',timestamp '2026-01-01' FROM generate_series(1,10) i;
INSERT INTO bench.chirps SELECT i,'Chirp '||i,1+(i-1)%10,timestamp '2026-01-01',timestamp '2026-01-01' FROM generate_series(1,200) i;
CREATE VIEW bench.joined AS SELECT c.id,c.text,c.author_id,replace(c.created_at::text,' ','T')||'Z' AS created,
 replace(c.updated_at::text,' ','T')||'Z' AS updated,a.username,replace(a.created_at::text,' ','T')||'Z' AS author_created,
 replace(a.updated_at::text,' ','T')||'Z' AS author_updated FROM bench.chirps c JOIN bench.authors a ON a.id=c.author_id;
CREATE FUNCTION bench.iibin(boolean, integer) RETURNS bytea AS :'encoder', 'bench_iibin' LANGUAGE C STRICT STABLE;
CREATE ROLE bench_reader LOGIN;
GRANT USAGE ON SCHEMA bench TO bench_reader;
GRANT SELECT ON ALL TABLES IN SCHEMA bench TO bench_reader;
ANALYZE;
