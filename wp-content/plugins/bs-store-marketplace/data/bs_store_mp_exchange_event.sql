-- History of an exchange (Exchange\ExchangeEvent): every offer, answer and step. actor: a | b | admin | system.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_mp_exchange_event (
  id_exchange_event int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_exchange int(10) unsigned NOT NULL,
  actor varchar(8) NOT NULL DEFAULT '',
  id_user bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(16) NOT NULL DEFAULT '',
  payer varchar(8) NOT NULL DEFAULT 'none',
  amount decimal(20,6) NOT NULL DEFAULT 0.000000,
  message text NOT NULL,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_exchange_event),
  KEY id_exchange (id_exchange)
) {charset_collate};
