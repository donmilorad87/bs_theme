-- Invoices of an order, with the totals they cover. number: invoice number, delivery_number: delivery slip number.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_invoice (
  id_order_invoice int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  number int(11) NOT NULL DEFAULT 0,
  delivery_number int(11) NOT NULL DEFAULT 0,
  delivery_date datetime DEFAULT NULL,
  total_discount_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_discount_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_paid_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_paid_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_products decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_products_wt decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_shipping_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_shipping_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  shipping_tax_computation_method int(11) NOT NULL DEFAULT 0,
  total_wrapping_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_wrapping_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  shop_address text,
  invoice_address text,
  delivery_address text,
  note text,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_order_invoice),
  KEY id_order (id_order),
  KEY number (number)
) {charset_collate};
