-- Values of a customization: type 0 = uploaded file (media attachment id in value), 1 = text.
-- thirty bees calls id_customization_field "index"; dbDelta reads a column named index as a key, so it is named after what it holds.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_customized_data (
  id_customization int(10) unsigned NOT NULL,
  `type` tinyint(1) NOT NULL,
  id_customization_field int(10) unsigned NOT NULL,
  `value` varchar(255) NOT NULL,
  PRIMARY KEY  (id_customization,type,id_customization_field)
) {charset_collate};
