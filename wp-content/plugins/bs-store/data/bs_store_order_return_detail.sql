-- Lines of a merchandise return request.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_order_return_detail (
  id_order_return int(10) unsigned NOT NULL,
  id_order_detail int(10) unsigned NOT NULL,
  id_customization int(10) unsigned NOT NULL DEFAULT 0,
  product_quantity int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id_order_return,id_order_detail,id_customization)
) {charset_collate};
