// Our stores page: Google map with one marker per store. Called by the Maps JavaScript API (callback=bsStoreMap);
// the data (centre, marker icon, stores) comes from the data-bs-store-map attribute printed by templates/public/stores.php.
window.bsStoreMap = function bsStoreMap() {
	const box = document.querySelector('[data-bs-store-map]');
	if (!box || !window.google || !window.google.maps) {
		return;
	}
	let data;
	try {
		data = JSON.parse(box.getAttribute('data-bs-store-map'));
	} catch (error) {
		console.error('[bs-store] map data', error);
		return;
	}
	const maps = window.google.maps;
	const markers = Array.isArray(data.markers) ? data.markers : [];
	const centre = data.lat || data.lng ? { lat: data.lat, lng: data.lng } : markers[0];
	const map = new maps.Map(box, { center: centre, zoom: 10 });
	const bounds = new maps.LatLngBounds();
	const info = new maps.InfoWindow();
	markers.forEach((store) => {
		const marker = new maps.Marker({
			position: { lat: store.lat, lng: store.lng },
			map,
			title: store.name,
			icon: data.icon || undefined,
		});
		marker.addListener('click', () => {
			const text = document.createElement('div');
			const name = document.createElement('strong');
			name.textContent = store.name;
			text.append(name, document.createElement('br'), document.createTextNode(store.address));
			info.setContent(text);
			info.open({ map, anchor: marker });
		});
		bounds.extend(marker.getPosition());
	});
	// No centre set in Preferences: show every store.
	if (!data.lat && !data.lng && markers.length > 1) {
		map.fitBounds(bounds);
	}
};
