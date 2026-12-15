-- Customer service conversations. status: open, closed, pending1, pending2.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_customer_thread (
  id_customer_thread int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_shop int(10) unsigned NOT NULL DEFAULT 1,
  id_contact int(10) unsigned NOT NULL DEFAULT 0,
  id_customer int(10) unsigned NOT NULL DEFAULT 0,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  status varchar(8) NOT NULL DEFAULT 'open',
  email varchar(128) NOT NULL,
  token varchar(12) NOT NULL DEFAULT '',
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_customer_thread),
  KEY id_shop (id_shop),
  KEY id_contact (id_contact),
  KEY id_customer (id_customer),
  KEY id_order (id_order),
  KEY id_product (id_product)
) {charset_collate};
