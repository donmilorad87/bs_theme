-- Carriers. An edit of a carrier used by orders is a new row with the same id_reference; the old row is kept with deleted = 1.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_carrier (
  id_carrier int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_reference int(10) unsigned NOT NULL DEFAULT 0,
  id_tax_rules_group int(10) unsigned NOT NULL DEFAULT 0,
  name varchar(64) NOT NULL,
  url varchar(255) NOT NULL DEFAULT '',
  delay varchar(128) NOT NULL DEFAULT '',
  active tinyint(1) unsigned NOT NULL DEFAULT 0,
  deleted tinyint(1) unsigned NOT NULL DEFAULT 0,
  shipping_handling tinyint(1) unsigned NOT NULL DEFAULT 1,
  range_behavior tinyint(1) unsigned NOT NULL DEFAULT 0,
  is_free tinyint(1) unsigned NOT NULL DEFAULT 0,
  shipping_external tinyint(1) unsigned NOT NULL DEFAULT 0,
  need_range tinyint(1) unsigned NOT NULL DEFAULT 0,
  shipping_method int(2) NOT NULL DEFAULT 0,
  max_width int(10) NOT NULL DEFAULT 0,
  max_height int(10) NOT NULL DEFAULT 0,
  max_depth int(10) NOT NULL DEFAULT 0,
  max_weight decimal(20,6) NOT NULL DEFAULT 0.000000,
  grade int(10) NOT NULL DEFAULT 0,
  position int(10) unsigned NOT NULL DEFAULT 0,
  logo bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_carrier),
  KEY deleted (deleted,active),
  KEY id_tax_rules_group (id_tax_rules_group),
  KEY reference (id_reference,deleted,active)
) {charset_collate};
