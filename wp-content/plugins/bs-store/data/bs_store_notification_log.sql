-- Every message the store sent or tried to send (Notify\NotificationService): channel, masked recipient, outcome, retries.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_notification_log (
  id_notification_log int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_shop int(10) unsigned NOT NULL DEFAULT 1,
  channel varchar(32) NOT NULL DEFAULT '',
  kind varchar(16) NOT NULL DEFAULT '',
  status varchar(16) NOT NULL DEFAULT '',
  provider_id varchar(191) NOT NULL DEFAULT '',
  error varchar(500) NOT NULL DEFAULT '',
  recipient varchar(191) NOT NULL DEFAULT '',
  id_customer int(10) unsigned NOT NULL DEFAULT 0,
  template varchar(64) NOT NULL DEFAULT '',
  object_type varchar(32) NOT NULL DEFAULT '',
  object_id int(10) unsigned NOT NULL DEFAULT 0,
  attempts tinyint(3) unsigned NOT NULL DEFAULT 1,
  retry_at datetime DEFAULT NULL,
  payload longtext,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_notification_log),
  KEY channel (channel,status),
  KEY retry_at (status,retry_at),
  KEY object (object_type,object_id),
  KEY id_customer (id_customer),
  KEY date_add (date_add)
) {charset_collate};
