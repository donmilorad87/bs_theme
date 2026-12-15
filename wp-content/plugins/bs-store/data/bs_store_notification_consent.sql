-- Consent answers per channel kind and contact (email address or E.164 phone): yes / no, when and where it was given.
-- The newest row of a contact counts; older rows stay as proof. Notify\ConsentStore.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_notification_consent (
  id_notification_consent int(10) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(16) NOT NULL DEFAULT '',
  contact varchar(191) NOT NULL DEFAULT '',
  granted tinyint(1) NOT NULL DEFAULT 0,
  source varchar(32) NOT NULL DEFAULT '',
  id_customer int(10) unsigned NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_notification_consent),
  KEY contact (kind,contact),
  KEY id_customer (id_customer)
) {charset_collate};
