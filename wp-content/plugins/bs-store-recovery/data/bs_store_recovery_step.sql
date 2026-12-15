-- Reminder sequence (Model\RecoveryStep): up to three steps per kind (cart, checkout) with delay, channels and voucher.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_recovery_step (
  id_recovery_step int(10) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(16) NOT NULL DEFAULT 'cart',
  position tinyint(3) unsigned NOT NULL DEFAULT 1,
  active tinyint(1) NOT NULL DEFAULT 1,
  delay_minutes int(10) unsigned NOT NULL DEFAULT 60,
  channels varchar(64) NOT NULL DEFAULT 'email',
  voucher tinyint(1) NOT NULL DEFAULT 0,
  voucher_type varchar(8) NOT NULL DEFAULT 'percent',
  voucher_value decimal(20,6) NOT NULL DEFAULT 0.000000,
  voucher_days int(10) unsigned NOT NULL DEFAULT 7,
  voucher_minimum decimal(20,6) NOT NULL DEFAULT 0.000000,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_recovery_step),
  UNIQUE KEY kind_position (kind,position)
) {charset_collate};
