-- First-install image types and image settings (Preferences → Images). Sizes are the thirty bees defaults; output in WebP with a JPEG/PNG copy for older browsers. Run once (see Migrator::migrate).
INSERT IGNORE INTO {prefix}bs_store_image_type (id_image_type, name, width, height, products, categories, manufacturers, suppliers, stores, id_image_type_parent) VALUES (1, 'cart', 80, 80, 1, 0, 0, 0, 0, 0);
INSERT IGNORE INTO {prefix}bs_store_image_type (id_image_type, name, width, height, products, categories, manufacturers, suppliers, stores, id_image_type_parent) VALUES (2, 'small', 98, 98, 1, 0, 1, 1, 0, 0);
INSERT IGNORE INTO {prefix}bs_store_image_type (id_image_type, name, width, height, products, categories, manufacturers, suppliers, stores, id_image_type_parent) VALUES (3, 'medium', 125, 125, 1, 1, 1, 1, 1, 0);
INSERT IGNORE INTO {prefix}bs_store_image_type (id_image_type, name, width, height, products, categories, manufacturers, suppliers, stores, id_image_type_parent) VALUES (4, 'home', 250, 250, 1, 0, 0, 0, 0, 0);
INSERT IGNORE INTO {prefix}bs_store_image_type (id_image_type, name, width, height, products, categories, manufacturers, suppliers, stores, id_image_type_parent) VALUES (5, 'large', 458, 458, 1, 0, 1, 1, 0, 0);
INSERT IGNORE INTO {prefix}bs_store_image_type (id_image_type, name, width, height, products, categories, manufacturers, suppliers, stores, id_image_type_parent) VALUES (6, 'thickbox', 800, 800, 1, 0, 0, 0, 0, 0);
INSERT IGNORE INTO {prefix}bs_store_image_type (id_image_type, name, width, height, products, categories, manufacturers, suppliers, stores, id_image_type_parent) VALUES (7, 'category', 870, 217, 0, 1, 0, 0, 0, 0);
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_IMAGE_EXTENSION', 'webp');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_IMAGE_QUALITY', '90');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_IMAGE_CONVERSION', 'both');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_IMAGE_GENERATION_METHOD', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PRODUCT_PICTURE_MAX_SIZE', '8388608');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PRODUCT_PICTURE_WIDTH', '64');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PRODUCT_PICTURE_HEIGHT', '64');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_HIGHT_DPI', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_LAZY_LOAD', '1');
