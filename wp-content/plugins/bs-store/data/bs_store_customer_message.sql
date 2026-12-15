-- Messages of a customer service conversation. id_employee is the WordPress user who replied, 0 for the customer.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_customer_message (
  id_customer_message int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_customer_thread int(10) unsigned NOT NULL DEFAULT 0,
  id_employee bigint(20) unsigned NOT NULL DEFAULT 0,
  message mediumtext NOT NULL,
  file_name varchar(18) NOT NULL DEFAULT '',
  ip_address varchar(16) NOT NULL DEFAULT '',
  user_agent varchar(250) NOT NULL DEFAULT '',
  private tinyint(4) NOT NULL DEFAULT 0,
  `read` tinyint(1) NOT NULL DEFAULT 0,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_customer_message),
  KEY id_customer_thread (id_customer_thread),
  KEY id_employee (id_employee)
) {charset_collate};
