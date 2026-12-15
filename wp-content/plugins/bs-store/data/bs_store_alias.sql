-- Search aliases: a word visitors often misspell and the word searched instead (Preferences → Search aliases).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_alias (
  id_alias int(10) unsigned NOT NULL AUTO_INCREMENT,
  alias varchar(64) NOT NULL,
  search varchar(255) NOT NULL,
  active tinyint(1) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (id_alias),
  UNIQUE KEY alias (alias)
) {charset_collate};
