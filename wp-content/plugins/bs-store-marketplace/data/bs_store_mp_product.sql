-- Which seller owns a store product (Model\SellerProduct). Products without a row belong to the shop itself.
-- status (moderation): pending | approved | rejected. seller_active: the seller's own on/off switch; the store
-- product is active only when that switch is on, the seller is active and the product is approved.
-- exchange_open: the seller accepts offers to exchange this product for a product of another seller (BS Exchange).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_mp_product (
  id_mp_product int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL,
  id_seller int(10) unsigned NOT NULL,
  status varchar(16) NOT NULL DEFAULT 'approved',
  seller_active tinyint(1) unsigned NOT NULL DEFAULT 1,
  exchange_open tinyint(1) unsigned NOT NULL DEFAULT 0,
  status_reason varchar(255) NOT NULL DEFAULT '',
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_mp_product),
  UNIQUE KEY id_product (id_product),
  KEY id_seller (id_seller)
) {charset_collate};
