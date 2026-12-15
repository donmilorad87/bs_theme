-- One row per landing or conversion. visitor_id is the anonymous id from the
-- visitor's cookie. Totals are row counts and unique numbers are distinct
-- visitor ids, both per variant and event type (that is what the index serves).
CREATE TABLE {prefix}bs_abcx_events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  test_id bigint(20) unsigned NOT NULL,
  variant_id bigint(20) unsigned NOT NULL,
  visitor_id char(32) NOT NULL DEFAULT '',
  event_type varchar(20) NOT NULL DEFAULT 'landing',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY report (test_id,variant_id,event_type,visitor_id)
) {charset_collate};
