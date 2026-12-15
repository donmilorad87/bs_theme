-- Payments received for an order (linked by the order reference).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_payment (
  id_order_payment int(10) unsigned NOT NULL AUTO_INCREMENT,
  order_reference varchar(9) NOT NULL DEFAULT '',
  id_currency int(10) unsigned NOT NULL DEFAULT 0,
  amount decimal(20,6) NOT NULL DEFAULT 0.000000,
  payment_method varchar(255) NOT NULL DEFAULT '',
  conversion_rate decimal(20,6) NOT NULL DEFAULT 1.000000,
  transaction_id varchar(254) NOT NULL DEFAULT '',
  card_number varchar(254) NOT NULL DEFAULT '',
  card_brand varchar(254) NOT NULL DEFAULT '',
  card_expiration varchar(7) NOT NULL DEFAULT '',
  card_holder varchar(254) NOT NULL DEFAULT '',
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_order_payment),
  KEY order_reference (order_reference),
  KEY id_currency (id_currency)
) {charset_collate};
