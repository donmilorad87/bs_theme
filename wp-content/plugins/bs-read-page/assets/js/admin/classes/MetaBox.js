/**
 * The "Read Page" meta box: on/off switch, the scanned text, "create audio" button and progress.
 */
export class MetaBox {
	/**
	 * @param {HTMLElement} root   The .bs-read-page-box element.
	 * @param {{send: Function}} client Request sender (AjaxClient).
	 * @param {{pollMs?: number, maxPolls?: number, wait?: Function}} options
	 */
	constructor(root, client, { pollMs = 3000, maxPolls = 200, wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms)) } = {}) {
		this.root = root;
		this.client = client;
		this.pollMs = pollMs;
		this.maxPolls = maxPolls;
		this.wait = wait;
		this.strings = JSON.parse(root.dataset.strings || '{}');
		this.stateInput = root.querySelector('.bs-read-page-box__state');
		this.generateButton = root.querySelector('.bs-read-page-box__generate');
		this.spinner = root.querySelector('.bs-read-page-box__spinner');
		this.message = root.querySelector('.bs-read-page-box__message');
		this.audio = root.querySelector('.bs-read-page-box__audio');
		this.text = root.querySelector('.bs-read-page-box__text');
		this.count = root.querySelector('.bs-read-page-box__count');
		this.scanButton = root.querySelector('.bs-read-page-box__scan');
		this.instructions = root.querySelector('.bs-read-page-box__instructions');
		// Without an API key the server prints the button disabled; it must stay that way.
		this.canGenerate = !this.generateButton.disabled;
	}

	/** Wires the controls; resumes watching a job that was already running when the page loaded. */
	init() {
		this.stateInput.addEventListener('change', () => this.toggle());
		this.generateButton.addEventListener('click', () => this.generate());
		this.scanButton?.addEventListener('click', () => this.scan());
		this.showCount();
		if (this.root.dataset.status === 'processing') {
			this.setBusy(true);
			return this.watch();
		}
		return Promise.resolve();
	}

	async toggle() {
		const wanted = this.stateInput.checked;
		try {
			await this.client.send('bs_read_page_toggle', { state: wanted ? '1' : '0' });
			this.message.textContent = '';
		} catch (error) {
			// The switch must show what is actually saved.
			this.stateInput.checked = !wanted;
			this.message.textContent = error.message || this.strings.network;
		}
	}

	/** Reads the saved page again and shows the text that will be spoken. */
	async scan() {
		this.scanButton.disabled = true;
		try {
			const { text } = await this.client.send('bs_read_page_text');
			this.text.value = text;
			this.showCount();
			this.message.textContent = '';
		} catch (error) {
			this.message.textContent = error.message || this.strings.network;
		}
		this.scanButton.disabled = false;
	}

	showCount() {
		if (this.text && this.count) {
			this.count.textContent = (this.count.dataset.template || '%s').replace('%s', String(this.text.value.length));
		}
	}

	async generate() {
		this.setBusy(true);
		try {
			this.show(await this.client.send('bs_read_page_generate', this.instructions ? { instructions: this.instructions.value } : {}));
		} catch (error) {
			this.setBusy(false);
			this.message.textContent = error.message || this.strings.network;
			return;
		}
		await this.watch();
	}

	/** Asks the server for the status until the job ends or the poll limit is reached. */
	async watch() {
		for (let poll = 0; poll < this.maxPolls && this.busy; poll++) {
			await this.wait(this.pollMs);
			try {
				this.show(await this.client.send('bs_read_page_status'));
			} catch (error) {
				this.setBusy(false);
				this.message.textContent = error.message || this.strings.network;
			}
		}
		if (this.busy) {
			this.setBusy(false);
			this.message.textContent = this.strings.timeout;
		}
	}

	/**
	 * @param {{status: string, audioUrl: string, error: string}} view Server answer.
	 */
	show(view) {
		if (view.status === 'processing') {
			this.message.textContent = this.strings.processing;
			return;
		}
		this.setBusy(false);
		if (view.status === 'failed') {
			this.message.textContent = `${this.strings.failed} ${view.error}`;
			return;
		}
		this.message.textContent = view.status === 'done' ? this.strings.done : '';
		if (view.audioUrl) {
			this.audio.src = view.audioUrl;
			this.audio.hidden = false;
		}
	}

	setBusy(busy) {
		this.busy = busy;
		this.generateButton.disabled = busy || !this.canGenerate;
		this.spinner.classList.toggle('is-active', busy);
	}
}
