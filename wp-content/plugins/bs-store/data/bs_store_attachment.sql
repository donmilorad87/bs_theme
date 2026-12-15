-- Downloadable product files. file is the media-library id; mime and file_size are copied from it.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_attachment (
  id_attachment int(10) unsigned NOT NULL AUTO_INCREMENT,
  file bigint(20) unsigned NOT NULL,
  name varchar(128) NOT NULL,
  description text NOT NULL,
  mime varchar(128) NOT NULL DEFAULT '',
  file_size bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_attachment)
) {charset_collate};
