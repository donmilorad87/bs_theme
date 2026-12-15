-- One row per post that has (or had) the read-page feature switched on.
-- {prefix} and {charset_collate} are filled in by Database\Migrator.
-- Formatted for dbDelta: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_read_page (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  state tinyint(1) NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'idle',
  audio_file varchar(255) NOT NULL DEFAULT '',
  duration_seconds int(10) unsigned NOT NULL DEFAULT 0,
  error_message varchar(500) NOT NULL DEFAULT '',
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY post_id (post_id)
) {charset_collate};
