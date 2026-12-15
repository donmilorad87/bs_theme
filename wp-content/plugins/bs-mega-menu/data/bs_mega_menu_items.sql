-- The menu tree: categories at the top, groups and links below them.
-- parent_id is NULL for categories. There is no foreign key because dbDelta
-- cannot create one; Service\MenuService removes children with their parent.
-- {prefix} and {charset_collate} are filled in by Database\Migrator.
-- Formatted for dbDelta: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_mega_menu_items (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  parent_id bigint(20) unsigned DEFAULT NULL,
  node_type varchar(20) NOT NULL DEFAULT 'link',
  label varchar(255) NOT NULL DEFAULT '',
  url varchar(500) NOT NULL DEFAULT '',
  icon_key varchar(50) NOT NULL DEFAULT '',
  badge_text varchar(100) NOT NULL DEFAULT '',
  view_all_text varchar(255) NOT NULL DEFAULT '',
  sort_order int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY parent_sort (parent_id,sort_order)
) {charset_collate};
