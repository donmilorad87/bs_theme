import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { CopyButton } from '../../assets/js/admin/classes/CopyButton.js';

describe('CopyButton', () => {
	let button;
	beforeEach(() => {
		vi.useFakeTimers();
		document.body.innerHTML = '<button data-bs-abcx-copy="https://x.test/abcx/a/" data-copied="Copied" data-failed="Copy failed">Copy</button>';
		button = document.querySelector('button');
	});
	afterEach(() => vi.useRealTimers());

	it('copies the address, confirms, then restores its label', async () => {
		const writeText = vi.fn().mockResolvedValue();
		new CopyButton(button, { writeText, wait: 100 }).init();
		button.click();
		await vi.waitFor(() => expect(button.textContent).toBe('Copied'));
		expect(writeText).toHaveBeenCalledWith('https://x.test/abcx/a/');
		vi.advanceTimersByTime(100);
		expect(button.textContent).toBe('Copy');
	});

	it('says so when the browser refuses', async () => {
		vi.spyOn(console, 'error').mockImplementation(() => {});
		new CopyButton(button, { writeText: vi.fn().mockRejectedValue(new Error('denied')), wait: 100 }).init();
		button.click();
		await vi.waitFor(() => expect(button.textContent).toBe('Copy failed'));
	});
});
