-- Store departments customers can write to; replies to their messages are sent from email.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_contact (
  id_contact int(10) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(32) NOT NULL,
  email varchar(128) NOT NULL DEFAULT '',
  customer_service tinyint(1) NOT NULL DEFAULT 0,
  description text,
  PRIMARY KEY  (id_contact)
) {charset_collate};
