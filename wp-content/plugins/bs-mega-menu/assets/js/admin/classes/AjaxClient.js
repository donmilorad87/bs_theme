/**
 * Sends the builder's requests to admin-ajax.php.
 */
export class AjaxClient {
	/**
	 * @param {{url: string, nonce: string, fetchFn?: Function}} options
	 */
	constructor({ url, nonce, fetchFn = (...args) => fetch(...args) }) {
		this.url = url;
		this.nonce = nonce;
		this.fetchFn = fetchFn;
	}

	/**
	 * @param {string} action admin-ajax action name.
	 * @param {Object} fields Extra POST fields.
	 * @return {Promise<Object>} The "data" of a successful response.
	 * @throws {Error} With the server's message when it refused; with an empty message when it could not be reached.
	 */
	async send(action, fields = {}) {
		const body = new URLSearchParams({ action, nonce: this.nonce, ...fields });
		let json;
		try {
			const response = await this.fetchFn(this.url, { method: 'POST', credentials: 'same-origin', body });
			json = await response.json();
		} catch (error) {
			console.error('bs-mega-menu:', error);
			throw new Error('', { cause: error });
		}
		if (!json || !json.success) {
			throw new Error(json?.data?.message || '');
		}
		return json.data;
	}
}
