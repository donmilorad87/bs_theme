-- Texts of the messages per event (Notify\Templates): email subject and HTML, SMS text, push title and text. An event
-- without a row uses the default texts its plugin registers.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_notification_template (
  id_notification_template int(10) unsigned NOT NULL AUTO_INCREMENT,
  template varchar(64) NOT NULL DEFAULT '',
  subject varchar(255) NOT NULL DEFAULT '',
  html longtext,
  sms text,
  push_title varchar(128) NOT NULL DEFAULT '',
  push_body varchar(255) NOT NULL DEFAULT '',
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_notification_template),
  UNIQUE KEY template (template)
) {charset_collate};
