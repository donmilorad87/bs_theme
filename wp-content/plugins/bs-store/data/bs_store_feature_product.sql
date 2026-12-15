-- Link: product → feature → chosen value.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_feature_product (
  id_feature int(10) unsigned NOT NULL,
  id_product int(10) unsigned NOT NULL,
  id_feature_value int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_feature,id_product,id_feature_value),
  KEY id_product (id_product),
  KEY id_feature_value (id_feature_value)
) {charset_collate};
