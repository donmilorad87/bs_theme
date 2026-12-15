-- Values of a feature. custom = typed on one product rather than picked from the list.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_feature_value (
  id_feature_value int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_feature int(10) unsigned NOT NULL,
  value varchar(255) NOT NULL,
  custom tinyint(3) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_feature_value),
  KEY feature (id_feature)
) {charset_collate};
