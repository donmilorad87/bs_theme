-- Table of the ProductDownload model.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_product_download (
  id_product_download int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  display_filename varchar(255) NOT NULL DEFAULT '',
  filename varchar(255) NOT NULL DEFAULT '',
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_expiration datetime DEFAULT NULL,
  nb_days_accessible int(11) NOT NULL DEFAULT 0,
  nb_downloadable int(11) NOT NULL DEFAULT 1,
  active tinyint(1) NOT NULL DEFAULT 1,
  is_shareable tinyint(1) NOT NULL DEFAULT 0,
  id_attachment bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_product_download),
  KEY id_product (id_product),
  KEY id_attachment (id_attachment)
) {charset_collate};
