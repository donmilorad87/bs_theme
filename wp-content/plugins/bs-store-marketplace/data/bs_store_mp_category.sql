-- Store categories sellers may put products in (Model\SellerCategory), each with an optional commission ('' = default).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_mp_category (
  id_mp_category int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_category int(10) unsigned NOT NULL,
  open tinyint(1) unsigned NOT NULL DEFAULT 1,
  commission varchar(12) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_mp_category),
  UNIQUE KEY id_category (id_category)
) {charset_collate};
