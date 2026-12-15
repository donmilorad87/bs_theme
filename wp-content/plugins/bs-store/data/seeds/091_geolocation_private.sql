-- BS_GEOLOCATION_PRIVATE (Blazing Sun addition, Preferences → Geolocation): visitors on a private network get the "country cannot be found" behaviour, as in thirty bees. Other values: skip (not limited), public (country of the network's public address). Run once (see Migrator::migrate).
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_GEOLOCATION_PRIVATE', 'unknown');
