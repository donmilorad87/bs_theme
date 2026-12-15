-- Attribute groups (Size, Colour…) that product combinations are made of. group_type: select, radio or color.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_attribute_group (
  id_attribute_group int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(128) NOT NULL,
  public_name varchar(64) NOT NULL,
  group_type varchar(16) NOT NULL DEFAULT 'select',
  is_color_group tinyint(1) NOT NULL DEFAULT 0,
  position int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_attribute_group)
) {charset_collate};
