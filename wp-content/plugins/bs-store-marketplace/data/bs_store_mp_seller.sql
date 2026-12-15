-- A marketplace seller (Model\Seller): a store customer who runs a shop on the site. One row per customer.
-- status: pending | active | suspended | rejected. commission: '' = the default rate, else a percentage.
-- id_logo / id_banner are media-library attachment ids. payout_details is shown to the seller and shop admins only.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_mp_seller (
  id_seller int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_customer int(10) unsigned NOT NULL,
  id_user bigint(20) unsigned NOT NULL,
  shop_name varchar(128) NOT NULL DEFAULT '',
  slug varchar(128) NOT NULL DEFAULT '',
  description text NOT NULL,
  id_logo bigint(20) unsigned NOT NULL DEFAULT 0,
  id_banner bigint(20) unsigned NOT NULL DEFAULT 0,
  email varchar(255) NOT NULL DEFAULT '',
  phone varchar(32) NOT NULL DEFAULT '',
  address varchar(255) NOT NULL DEFAULT '',
  city varchar(64) NOT NULL DEFAULT '',
  postcode varchar(12) NOT NULL DEFAULT '',
  id_country int(10) unsigned NOT NULL DEFAULT 0,
  payout_method varchar(16) NOT NULL DEFAULT 'bank',
  payout_details text NOT NULL,
  status varchar(16) NOT NULL DEFAULT 'pending',
  status_reason text NOT NULL,
  commission varchar(12) NOT NULL DEFAULT '',
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_seller),
  UNIQUE KEY id_customer (id_customer),
  UNIQUE KEY slug (slug),
  KEY status (status)
) {charset_collate};
