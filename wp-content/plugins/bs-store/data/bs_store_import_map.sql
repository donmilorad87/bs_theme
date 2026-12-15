-- Rows copied by Advanced Parameters → Import from thirty bees: source row → our row, so a second run updates instead of
-- duplicating and Undo removes exactly what the import created (created = 1) or puts back what it changed (previous, JSON).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_import_map (
  id_import_map bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source varchar(64) NOT NULL,
  entity varchar(64) NOT NULL,
  old_id varchar(191) NOT NULL,
  new_id varchar(191) NOT NULL,
  created tinyint(1) unsigned NOT NULL DEFAULT 0,
  previous longtext,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_import_map),
  UNIQUE KEY source_entity_old (source,entity,old_id)
) {charset_collate};
