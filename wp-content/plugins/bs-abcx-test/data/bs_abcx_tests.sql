-- One row per test. slug is the last part of the entry address /abcx/<slug>/
-- that visitors are sent to. status is "running" or "stopped".
-- {prefix} and {charset_collate} are filled in by Database\Migrator.
-- Formatted for dbDelta: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_abcx_tests (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(190) NOT NULL DEFAULT '',
  slug varchar(100) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'stopped',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) {charset_collate};
