-- Table of the CustomizationField model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_customization_field (
  id_customization_field int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  `type` tinyint(1) NOT NULL DEFAULT 0,
  `required` tinyint(1) NOT NULL DEFAULT 0,
  name varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_customization_field),
  KEY id_product (id_product)
) {charset_collate};
