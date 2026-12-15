-- The pages of a test (A, B, C ...). conversion_selector is the "#id" or
-- ".class" of the element whose click counts as a conversion on that page.
-- assigned_count is how many visitors were sent to the page, which is what
-- keeps the split even. A page can be in one test only (unique post_id).
-- There are no foreign keys because dbDelta cannot create them. Rows are
-- removed with their test by Service\TestService.
CREATE TABLE {prefix}bs_abcx_variants (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  test_id bigint(20) unsigned NOT NULL,
  post_id bigint(20) unsigned NOT NULL,
  label varchar(10) NOT NULL DEFAULT '',
  conversion_selector varchar(190) NOT NULL DEFAULT '',
  sort_order int(10) unsigned NOT NULL DEFAULT 0,
  assigned_count bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY post_id (post_id),
  KEY test_sort (test_id,sort_order)
) {charset_collate};
