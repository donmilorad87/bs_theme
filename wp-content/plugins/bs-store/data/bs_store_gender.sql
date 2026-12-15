-- Titles (Mr., Mrs.). type: 0 male, 1 female, 2 neutral.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_gender (
  id_gender int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(20) NOT NULL,
  type tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_gender)
) {charset_collate};
