-- Product categories, a nested set: level_depth, nleft, nright and position are kept by Service\CategoryTree. id_image is a media-library id.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_category (
  id_category int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_parent int(10) unsigned NOT NULL DEFAULT 0,
  id_shop_default int(10) unsigned NOT NULL DEFAULT 1,
  level_depth tinyint(3) unsigned NOT NULL DEFAULT 0,
  nleft int(10) unsigned NOT NULL DEFAULT 0,
  nright int(10) unsigned NOT NULL DEFAULT 0,
  position int(10) unsigned NOT NULL DEFAULT 0,
  active tinyint(1) unsigned NOT NULL DEFAULT 0,
  is_root_category tinyint(1) NOT NULL DEFAULT 0,
  id_image bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(128) NOT NULL,
  description text NOT NULL,
  link_rewrite varchar(128) NOT NULL DEFAULT '',
  meta_title varchar(128) NOT NULL DEFAULT '',
  meta_keywords varchar(255) NOT NULL DEFAULT '',
  meta_description varchar(255) NOT NULL DEFAULT '',
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_category),
  KEY category_parent (id_parent),
  KEY nleftrightactive (nleft,nright,active),
  KEY level_depth (level_depth)
) {charset_collate};
