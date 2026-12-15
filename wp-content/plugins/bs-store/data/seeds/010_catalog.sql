-- First-install catalog: the Root category and the shop's Home category below it, visible to the Visitor, Guest and Customer groups (ids 1-3), as in thirty bees.
INSERT IGNORE INTO {prefix}bs_store_category (id_category, id_parent, level_depth, nleft, nright, position, active, is_root_category, name, description, link_rewrite) VALUES (1, 0, 0, 1, 4, 0, 1, 0, 'Root', '', 'root');
INSERT IGNORE INTO {prefix}bs_store_category (id_category, id_parent, level_depth, nleft, nright, position, active, is_root_category, name, description, link_rewrite) VALUES (2, 1, 1, 2, 3, 0, 1, 1, 'Home', '', 'home');
INSERT IGNORE INTO {prefix}bs_store_category_group (id_category, id_group) VALUES (1, 1), (1, 2), (1, 3), (2, 1), (2, 2), (2, 3);
