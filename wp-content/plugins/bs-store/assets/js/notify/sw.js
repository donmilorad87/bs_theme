// BS Store service worker: shows the shop's push notifications and opens their link. Served from /?bs_store_push_sw=1
// so its scope is the whole site. Payloads arrive encrypted (RFC 8291); the browser decrypts them before "push".

/* global self, clients */

const sameSite = (url) => {
	try {
		const target = new URL(url || '/', self.location.origin);
		return target.origin === self.location.origin ? target.href : self.location.origin + '/';
	} catch (error) {
		return self.location.origin + '/';
	}
};

self.addEventListener('push', (event) => {
	let data = {};
	try {
		data = event.data ? event.data.json() : {};
	} catch (error) {
		data = { body: event.data ? event.data.text() : '' };
	}
	const options = {
		body: data.body || '',
		data: { url: sameSite(data.url) },
	};
	if (data.icon) {
		options.icon = data.icon;
	}
	if (data.tag) {
		options.tag = data.tag;
	}
	event.waitUntil(self.registration.showNotification(data.title || self.location.hostname, options));
});

self.addEventListener('notificationclick', (event) => {
	event.notification.close();
	event.waitUntil(clients.openWindow(sameSite(event.notification.data && event.notification.data.url)));
});
