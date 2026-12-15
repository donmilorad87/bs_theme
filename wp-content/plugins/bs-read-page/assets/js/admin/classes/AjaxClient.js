/**
 * Sends the meta box requests to admin-ajax.php.
 */
export class AjaxClient {
	/**
	 * @param {{url: string, nonce: string, postId: string, fetchFn?: Function}} options
	 */
	constructor({ url, nonce, postId, fetchFn = (...args) => fetch(...args) }) {
		this.url = url;
		this.nonce = nonce;
		this.postId = postId;
		this.fetchFn = fetchFn;
	}

	/**
	 * @param {string} action admin-ajax action name.
	 * @param {Object} fields Extra POST fields.
	 * @return {Promise<Object>} The "data" of a successful response.
	 * @throws {Error} With the server's message when the request is refused or fails.
	 */
	async send(action, fields = {}) {
		const body = new URLSearchParams({ action, nonce: this.nonce, post_id: this.postId, ...fields });
		const response = await this.fetchFn(this.url, { method: 'POST', credentials: 'same-origin', body });
		const json = await response.json();
		if (!json || !json.success) {
			throw new Error(json?.data?.message || '');
		}
		return json.data;
	}
}
