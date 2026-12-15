-- First-install data of the Customers section: customer groups and which one is used for whom, titles, contacts.
INSERT IGNORE INTO {prefix}bs_store_group (id_group, name, reduction, price_display_method, show_prices) VALUES (1, 'Visitor', 0, 0, 1);
INSERT IGNORE INTO {prefix}bs_store_group (id_group, name, reduction, price_display_method, show_prices) VALUES (2, 'Guest', 0, 0, 1);
INSERT IGNORE INTO {prefix}bs_store_group (id_group, name, reduction, price_display_method, show_prices) VALUES (3, 'Customer', 0, 0, 1);
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_UNIDENTIFIED_GROUP', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_GUEST_GROUP', '2');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CUSTOMER_GROUP', '3');
INSERT IGNORE INTO {prefix}bs_store_gender (id_gender, name, type) VALUES (1, 'Mr.', 0);
INSERT IGNORE INTO {prefix}bs_store_gender (id_gender, name, type) VALUES (2, 'Mrs.', 1);
INSERT IGNORE INTO {prefix}bs_store_contact (id_contact, name, email, customer_service, description) VALUES (1, 'Webmaster', '', 1, 'If a technical problem occurs on this website');
INSERT IGNORE INTO {prefix}bs_store_contact (id_contact, name, email, customer_service, description) VALUES (2, 'Customer service', '', 1, 'For any question about a product, an order');
