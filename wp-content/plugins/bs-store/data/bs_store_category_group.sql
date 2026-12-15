-- Which customer groups can see a category.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_category_group (
  id_category int(10) unsigned NOT NULL,
  id_group int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_category,id_group),
  KEY id_group (id_group)
) {charset_collate};
