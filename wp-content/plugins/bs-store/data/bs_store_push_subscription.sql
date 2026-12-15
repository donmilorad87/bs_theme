-- Browser (Web Push) subscriptions and app (FCM) device tokens, per visitor cart and/or customer. Notify\PushSubscriptions.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_push_subscription (
  id_push_subscription int(10) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(16) NOT NULL DEFAULT 'webpush',
  endpoint text,
  endpoint_hash char(64) NOT NULL DEFAULT '',
  p256dh varchar(255) NOT NULL DEFAULT '',
  auth varchar(64) NOT NULL DEFAULT '',
  id_customer int(10) unsigned NOT NULL DEFAULT 0,
  id_cart int(10) unsigned NOT NULL DEFAULT 0,
  user_agent varchar(255) NOT NULL DEFAULT '',
  active tinyint(1) NOT NULL DEFAULT 1,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_push_subscription),
  UNIQUE KEY endpoint_hash (endpoint_hash),
  KEY id_customer (id_customer,active),
  KEY id_cart (id_cart,active)
) {charset_collate};
