-- Values of an attribute group. color is a #RRGGBB code for a colour group.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_attribute (
  id_attribute int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_attribute_group int(10) unsigned NOT NULL,
  name varchar(128) NOT NULL,
  color varchar(32) NOT NULL DEFAULT '',
  position int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_attribute),
  KEY attribute_group (id_attribute_group)
) {charset_collate};
