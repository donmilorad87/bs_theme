-- Manufacturers. id_image is the media-library id of the logo.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_manufacturer (
  id_manufacturer int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(64) NOT NULL,
  short_description text NOT NULL,
  description text NOT NULL,
  id_image bigint(20) unsigned NOT NULL DEFAULT 0,
  meta_title varchar(128) NOT NULL DEFAULT '',
  meta_keywords varchar(255) NOT NULL DEFAULT '',
  meta_description varchar(255) NOT NULL DEFAULT '',
  active tinyint(1) NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_manufacturer)
) {charset_collate};
