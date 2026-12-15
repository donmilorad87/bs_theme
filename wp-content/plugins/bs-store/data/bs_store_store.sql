-- Physical stores (shop fronts). id_image = WordPress media attachment id; hours = one line per day, Monday first.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_store (
  id_store int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_country int(10) unsigned NOT NULL,
  id_state int(10) unsigned NOT NULL DEFAULT 0,
  id_image bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(128) NOT NULL,
  address1 varchar(128) NOT NULL,
  address2 varchar(128) NOT NULL DEFAULT '',
  city varchar(64) NOT NULL,
  postcode varchar(12) NOT NULL DEFAULT '',
  latitude decimal(13,8) NOT NULL DEFAULT 0,
  longitude decimal(13,8) NOT NULL DEFAULT 0,
  hours varchar(254) NOT NULL DEFAULT '',
  phone varchar(16) NOT NULL DEFAULT '',
  fax varchar(16) NOT NULL DEFAULT '',
  email varchar(128) NOT NULL DEFAULT '',
  note text,
  active tinyint(1) unsigned NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_store),
  KEY id_country (id_country)
) {charset_collate};
