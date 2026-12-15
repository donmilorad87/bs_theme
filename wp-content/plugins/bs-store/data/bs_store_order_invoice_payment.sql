-- Which payment pays which invoice.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_invoice_payment (
  id_order_invoice int(10) unsigned NOT NULL,
  id_order_payment int(10) unsigned NOT NULL,
  id_order int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_order_invoice,id_order_payment),
  KEY id_order_payment (id_order_payment),
  KEY id_order (id_order)
) {charset_collate};
