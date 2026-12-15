import { describe, it, expect, beforeEach, vi } from 'vitest';
import { AjaxClient } from '../../assets/js/admin/classes/AjaxClient.js';
import { MetaBox } from '../../assets/js/admin/classes/MetaBox.js';

const strings = { processing: 'Creating…', done: 'Ready.', failed: 'Failed:', network: 'Network.', timeout: 'Still working.' };

function box({ status = 'idle', disabled = false } = {}) {
	document.body.innerHTML = `
		<div class="bs-read-page-box" data-status="${status}" data-strings='${JSON.stringify(strings)}'>
			<input type="checkbox" class="bs-read-page-box__state">
			<button class="bs-read-page-box__generate" ${disabled ? 'disabled' : ''}></button>
			<span class="bs-read-page-box__spinner"></span>
			<p class="bs-read-page-box__message"></p>
			<audio class="bs-read-page-box__audio" hidden></audio>
			<textarea class="bs-read-page-box__text">Old text</textarea>
			<span class="bs-read-page-box__count" data-template="%s characters"></span>
			<button class="bs-read-page-box__scan"></button>
		</div>`;
	return document.querySelector('.bs-read-page-box');
}
const el = (name) => document.querySelector(`.bs-read-page-box__${name}`);
const noWait = { wait: () => Promise.resolve() };

describe('AjaxClient', () => {
	const reply = (json) => vi.fn().mockResolvedValue({ json: () => Promise.resolve(json) });

	it('posts the action, nonce and post id and returns the data', async () => {
		const fetchFn = reply({ success: true, data: { status: 'done' } });
		const client = new AjaxClient({ url: '/ajax', nonce: 'n1', postId: '7', fetchFn });
		await expect(client.send('bs_read_page_toggle', { state: '1' })).resolves.toEqual({ status: 'done' });
		const [url, options] = fetchFn.mock.calls[0];
		expect(url).toBe('/ajax');
		expect(options.method).toBe('POST');
		expect(options.body.toString()).toBe('action=bs_read_page_toggle&nonce=n1&post_id=7&state=1');
	});
	it('throws the server message on a refused request', async () => {
		const client = new AjaxClient({ url: '/ajax', nonce: 'n', postId: '7', fetchFn: reply({ success: false, data: { message: 'Not allowed' } }) });
		await expect(client.send('x')).rejects.toThrow('Not allowed');
	});
	it('throws on a malformed answer', async () => {
		const client = new AjaxClient({ url: '/ajax', nonce: 'n', postId: '7', fetchFn: reply(0) });
		await expect(client.send('x')).rejects.toThrow();
	});
});

describe('MetaBox', () => {
	let client;
	beforeEach(() => {
		client = { send: vi.fn() };
	});

	it('shows the scanned text with its length and refreshes it on "scan again"', async () => {
		const meta = new MetaBox(box(), client, noWait);
		meta.init();
		expect(el('count').textContent).toBe('8 characters');

		client.send.mockResolvedValue({ text: 'Title. New body.' });
		await meta.scan();

		expect(client.send).toHaveBeenCalledWith('bs_read_page_text');
		expect(el('text').value).toBe('Title. New body.');
		expect(el('count').textContent).toBe('16 characters');
	});

	it('saves the switch', async () => {
		const meta = new MetaBox(box(), client, noWait);
		client.send.mockResolvedValue({});
		el('state').checked = true;
		await meta.toggle();
		expect(client.send).toHaveBeenCalledWith('bs_read_page_toggle', { state: '1' });
		expect(el('state').checked).toBe(true);
	});
	it('puts the switch back when saving fails', async () => {
		const meta = new MetaBox(box(), client, noWait);
		client.send.mockRejectedValue(new Error('Not allowed'));
		el('state').checked = true;
		await meta.toggle();
		expect(el('state').checked).toBe(false);
		expect(el('message').textContent).toBe('Not allowed');
	});
	it('sends the reading instructions of this page with the create request', async () => {
		const root = box();
		root.insertAdjacentHTML('beforeend', '<textarea class="bs-read-page-box__instructions">Read slowly</textarea>');
		client.send.mockResolvedValueOnce({ status: 'done', audioUrl: '', error: '' });
		await new MetaBox(root, client, noWait).generate();
		expect(client.send).toHaveBeenCalledWith('bs_read_page_generate', { instructions: 'Read slowly' });
	});
	it('polls until the audio is ready, then shows it', async () => {
		const meta = new MetaBox(box(), client, noWait);
		client.send
			.mockResolvedValueOnce({ status: 'processing', audioUrl: '', error: '' })
			.mockResolvedValueOnce({ status: 'processing', audioUrl: '', error: '' })
			.mockResolvedValueOnce({ status: 'done', audioUrl: 'https://example.test/a.mp3', error: '' });
		await meta.generate();
		expect(client.send.mock.calls.map((call) => call[0])).toEqual(['bs_read_page_generate', 'bs_read_page_status', 'bs_read_page_status']);
		expect(el('message').textContent).toBe('Ready.');
		expect(el('audio').hidden).toBe(false);
		expect(el('audio').src).toBe('https://example.test/a.mp3');
		expect(el('generate').disabled).toBe(false);
		expect(el('spinner').classList.contains('is-active')).toBe(false);
	});
	it('shows why generation failed', async () => {
		const meta = new MetaBox(box(), client, noWait);
		client.send
			.mockResolvedValueOnce({ status: 'processing', audioUrl: '', error: '' })
			.mockResolvedValueOnce({ status: 'failed', audioUrl: '', error: 'OpenAI returned HTTP 401' });
		await meta.generate();
		expect(el('message').textContent).toBe('Failed: OpenAI returned HTTP 401');
		expect(el('audio').hidden).toBe(true);
	});
	it('shows the reason when the job cannot start', async () => {
		const meta = new MetaBox(box(), client, noWait);
		client.send.mockRejectedValue(new Error('Publish the page first'));
		await meta.generate();
		expect(client.send).toHaveBeenCalledTimes(1);
		expect(el('message').textContent).toBe('Publish the page first');
		expect(el('generate').disabled).toBe(false);
	});
	it('gives up after the poll limit', async () => {
		const meta = new MetaBox(box(), client, { ...noWait, maxPolls: 3 });
		client.send.mockResolvedValue({ status: 'processing', audioUrl: '', error: '' });
		await meta.generate();
		expect(client.send).toHaveBeenCalledTimes(4);
		expect(el('message').textContent).toBe('Still working.');
		expect(el('generate').disabled).toBe(false);
	});
	it('stops polling when the status request fails', async () => {
		const meta = new MetaBox(box(), client, noWait);
		client.send.mockResolvedValueOnce({ status: 'processing', audioUrl: '', error: '' }).mockRejectedValueOnce(new Error(''));
		await meta.generate();
		expect(client.send).toHaveBeenCalledTimes(2);
		expect(el('message').textContent).toBe('Network.');
	});
	it('resumes watching a job that was running at page load', async () => {
		const meta = new MetaBox(box({ status: 'processing' }), client, noWait);
		client.send.mockResolvedValueOnce({ status: 'done', audioUrl: 'https://example.test/b.mp3', error: '' });
		await meta.init();
		expect(client.send).toHaveBeenCalledWith('bs_read_page_status');
		expect(el('audio').hidden).toBe(false);
	});
	it('keeps the button disabled when there is no API key', async () => {
		const meta = new MetaBox(box({ disabled: true }), client, noWait);
		meta.setBusy(false);
		expect(el('generate').disabled).toBe(true);
	});
});
