-- Money the platform paid a seller (Model\Payout), recorded by hand: no automatic transfers.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_mp_payout (
  id_payout int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_seller int(10) unsigned NOT NULL,
  id_currency int(10) unsigned NOT NULL DEFAULT 0,
  amount decimal(20,6) NOT NULL DEFAULT 0.000000,
  date_payout date NOT NULL,
  reference varchar(64) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  id_user bigint(20) unsigned NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_payout),
  KEY id_seller (id_seller)
) {charset_collate};
